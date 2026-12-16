<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\Sources\UnorderedItemSource;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Services\UnorderedItemService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/** STK-73 (owner, 16 Dec 2026, "Hold for review"): an item not on the purchase order. Synthetic data only. */
final class UnorderedItemTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CLOCK rule: travel before any fixture is built.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', $this->branch->timezone));
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $extra = $f['sku']->replicate(['public_id', 'sku_code']);
        $extra->forceFill(['public_id' => (string) Str::uuid(), 'sku_code' => 'SYN-EXTRA-'.Str::upper(Str::random(6))])->save();
        $f['extra'] = $extra;

        return $f;
    }

    private function as(User $actor, ?Branch $branch = null): User
    {
        app(BranchAccessService::class)->select($actor, $branch ?? $this->branch);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function recordInput(array $f, array $overrides = []): array
    {
        return ['expected_branch_id' => $this->branch->id, 'lock_version' => $f['order']->refresh()->lock_version, 'idempotency_key' => (string) Str::uuid(),
            'sku_public_id' => $f['extra']->public_id, 'quantity' => '3.000', 'batch_number' => 'SYN-EXTRA-LOT', 'expiry_date' => '2028-12-31',
            'delivery_reference' => 'SYN-DO-73', ...$overrides];
    }

    private function record(array $f, ?User $actor = null, array $overrides = []): string
    {
        return app(UnorderedItemService::class)->record($this->as($actor ?? $f['receiver']), $f['order'], $this->recordInput($f, $overrides));
    }

    /** @return array<string, mixed> */
    private function decideInput(string $publicId, string $decision, array $overrides = []): array
    {
        $item = DB::table('inventory_unordered_items')->where('public_id', $publicId)->sole();

        return ['expected_branch_id' => $this->branch->id, 'lock_version' => $item->lock_version, 'idempotency_key' => (string) Str::uuid(), 'decision' => $decision,
            'reason' => $decision === 'add' ? 'needed' : 'wrong_item', 'credit_note_reference' => $decision === 'return' ? 'SYN-CN-1' : null, ...$overrides];
    }

    private function onHand(array $f): string
    {
        return (string) DB::table('inventory_stock_balances')->where('inventory_location_id', $f['location']->id)->where('inventory_sku_id', $f['extra']->id)->sum('quantity');
    }

    private function holdActive(string $publicId): bool
    {
        $item = DB::table('inventory_unordered_items')->where('public_id', $publicId)->sole();

        return DB::table('inventory_batch_hold_states')->where('inventory_batch_id', $item->inventory_batch_id)->where('branch_id', $this->branch->id)->whereNotNull('active_action_id')->exists();
    }

    public function test_recording_puts_the_stock_on_hand_under_a_hold_and_audits_it(): void
    {
        $f = $this->fixture();
        $before = $f['order']->refresh()->lock_version;
        $id = $this->record($f);

        $this->assertSame(3.0, (float) $this->onHand($f));
        $this->assertTrue($this->holdActive($id));
        $item = DB::table('inventory_unordered_items')->where('public_id', $id)->sole();
        $this->assertSame('waiting', $item->status);
        $this->assertSame('adjustment_in', DB::table('stock_movements')->where('id', $item->in_movement_id)->value('movement_type'));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.unordered_item.recorded')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.batch_hold.place')->count());
        $this->assertSame($before, $f['order']->refresh()->lock_version, 'recording does not change the order');
    }

    public function test_an_item_already_on_the_order_is_refused(): void
    {
        $f = $this->fixture();
        $this->expectException(ValidationException::class);
        $this->record($f, null, ['sku_public_id' => $f['sku']->public_id]);
    }

    public function test_add_makes_the_stock_usable_and_puts_it_on_the_order(): void
    {
        $f = $this->fixture();
        $id = $this->record($f);
        $before = $f['order']->refresh()->lock_version;

        app(UnorderedItemService::class)->decide($this->as($f['finance']), $id, $this->decideInput($id, 'add'));

        $this->assertFalse($this->holdActive($id));
        $line = $f['order']->lines()->where('inventory_sku_id', $f['extra']->id)->sole();
        $this->assertSame(['3.000', '3.000'], [(string) $line->ordered_quantity, (string) $line->received_quantity]);
        $order = $f['order']->refresh();
        $this->assertSame([PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $before + 1], [$order->status, $order->lock_version]);
        $item = DB::table('inventory_unordered_items')->where('public_id', $id)->sole();
        $this->assertSame(['added', 'needed', $line->id, $f['finance']->id], [$item->status, $item->decision_reason, (int) $item->purchase_order_line_id, (int) $item->decided_by_user_id]);
        $this->assertSame(3.0, (float) $this->onHand($f));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.unordered_item.added')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.batch_hold.release')->count());
    }

    public function test_return_takes_the_stock_out_with_the_credit_note(): void
    {
        $f = $this->fixture();
        $id = $this->record($f);

        app(UnorderedItemService::class)->decide($this->as($f['director']), $id, $this->decideInput($id, 'return'));

        $this->assertSame(0.0, (float) $this->onHand($f));
        $item = DB::table('inventory_unordered_items')->where('public_id', $id)->sole();
        $this->assertSame(['returned', 'wrong_item', 'SYN-CN-1'], [$item->status, $item->decision_reason, $item->credit_note_reference]);
        $this->assertSame('adjustment_out', DB::table('stock_movements')->where('id', $item->out_movement_id)->value('movement_type'));
        $this->assertFalse($this->holdActive($id));
        $this->assertSame(0, $f['order']->lines()->where('inventory_sku_id', $f['extra']->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.unordered_item.returned')->count());
    }

    public function test_the_recorder_cannot_decide(): void
    {
        $f = $this->fixture();
        $f['finance']->givePermissionTo(UnorderedItemService::RECORD_PERMISSION);
        $id = $this->record($f, $f['finance']);

        $this->assertSame(0, app(UnorderedItemSource::class)->count($f['finance'], $this->branch), 'the inbox leaves out what you recorded');
        $this->assertSame(1, app(UnorderedItemSource::class)->count($f['director'], $this->branch));
        try {
            app(UnorderedItemService::class)->decide($this->as($f['finance']), $id, $this->decideInput($id, 'add'));
            $this->fail('The recorder decided their own item.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame('waiting', DB::table('inventory_unordered_items')->where('public_id', $id)->value('status'));
    }

    public function test_the_wrong_role_is_refused_by_the_routes(): void
    {
        $f = $this->fixture();
        $ca = $this->as($this->actor('ca'));
        $this->actingAs($ca)->post(route('inventory.purchase-orders.unordered-items.store', $f['order']), $this->recordInput($f))->assertForbidden();
        $id = $this->record($f);
        $this->actingAs($this->as($f['receiver']))->post(route('inventory.unordered-items.decide', $id), $this->decideInput($id, 'add'))->assertForbidden();
        $this->assertSame('waiting', DB::table('inventory_unordered_items')->where('public_id', $id)->value('status'));

        $this->actingAs($this->as($f['finance']))->post(route('inventory.unordered-items.decide', $id), [...$this->decideInput($id, 'add'), 'from' => 'receiving'])
            ->assertRedirect(route('inventory.receiving'));
        $this->assertSame('added', DB::table('inventory_unordered_items')->where('public_id', $id)->value('status'));
    }

    public function test_a_decider_at_another_branch_is_refused(): void
    {
        $f = $this->fixture();
        $id = $this->record($f);
        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->where('is_active', true)->firstOrFail();
        $director = $this->as($this->actor('director', $other), $other);

        try {
            app(UnorderedItemService::class)->decide($director, $id, $this->decideInput($id, 'add', ['expected_branch_id' => $other->id]));
            $this->fail('A decider at another branch decided the item.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        $this->expectException(ValidationException::class);
        app(UnorderedItemService::class)->decide($director, $id, $this->decideInput($id, 'add'));
    }

    public function test_a_replay_with_the_same_key_does_not_double(): void
    {
        $f = $this->fixture();
        $input = $this->recordInput($f);
        $first = app(UnorderedItemService::class)->record($this->as($f['receiver']), $f['order'], $input);
        $again = app(UnorderedItemService::class)->record($this->as($f['receiver']), $f['order'], $input);
        $this->assertSame($first, $again);
        $this->assertSame(3.0, (float) $this->onHand($f));
        $this->assertSame(1, DB::table('inventory_unordered_items')->count());

        $decision = $this->decideInput($first, 'return');
        app(UnorderedItemService::class)->decide($this->as($f['finance']), $first, $decision);
        app(UnorderedItemService::class)->decide($this->as($f['finance']), $first, $decision);
        $this->assertSame(0.0, (float) $this->onHand($f));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.unordered_item.returned')->count());

        $this->expectException(ValidationException::class);
        app(UnorderedItemService::class)->record($this->as($f['receiver']), $f['order'], [...$input, 'quantity' => '4.000']);
    }

    public function test_a_stale_lock_version_is_refused(): void
    {
        $f = $this->fixture();
        $id = $this->record($f);
        try {
            app(UnorderedItemService::class)->decide($this->as($f['finance']), $id, $this->decideInput($id, 'add', ['lock_version' => 9]));
            $this->fail('A stale item version was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lock_version', $exception->errors());
        }
        $this->expectException(ValidationException::class);
        $this->record($f, null, ['lock_version' => 99]);
    }

    public function test_the_receiving_page_shows_the_button_data_and_the_waiting_item(): void
    {
        $f = $this->fixture();
        $id = $this->record($f);

        $receiver = $this->actingAs($this->as($f['receiver']))->get(route('inventory.receiving'))->assertOk()->viewData('page')['props']['unorderedItems'];
        $this->assertTrue($receiver['canRecord']);
        $this->assertContains($f['order']->public_id, array_column($receiver['orders'], 'publicId'));
        $this->assertFalse($receiver['items'][0]['canDecide']);

        $finance = $this->actingAs($this->as($f['finance']))->get(route('inventory.receiving'))->assertOk()->viewData('page')['props']['unorderedItems'];
        $this->assertSame([$id, 'waiting', true], [$finance['items'][0]['publicId'], $finance['items'][0]['status'], $finance['items'][0]['canDecide']]);
        $this->assertSame([], $finance['orders'], 'a Finance Officer does not receive');
    }

    public function test_the_row_is_decided_once_in_postgres(): void
    {
        $f = $this->fixture();
        $id = $this->record($f);
        app(UnorderedItemService::class)->decide($this->as($f['finance']), $id, $this->decideInput($id, 'add'));

        $this->expectException(QueryException::class);
        DB::table('inventory_unordered_items')->where('public_id', $id)->update(['status' => 'returned']);
    }
}
