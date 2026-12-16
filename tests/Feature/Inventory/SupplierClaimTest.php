<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierClaimService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/**
 * STK-74 (owner, 16 Dec 2026, "Finance, open to settled"): the Finance Officer opens a supplier claim from a bill and
 * follows it from Open to Closed. KPOne sends nothing. Synthetic data only.
 */
final class SupplierClaimTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CLOCK rule: travel before any fixture is built, to 10:00 in Kuala Lumpur.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', $this->branch->timezone));
    }

    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function staff(string $role): User
    {
        return $this->as((new VerifiedReceivingFixture($this->branch))->actor($role));
    }

    /** A matched bill: 2 at RM 1.25 (RM 2.50). */
    private function bill(): string
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();

        return app(SupplierInvoiceService::class)->record($this->staff('account_assistant'), ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)),
            'invoice_date' => CarbonImmutable::now($this->branch->timezone)->subDays(2)->toDateString(),
            'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '2.50']]]);
    }

    private function lineId(string $invoice): int
    {
        return (int) DB::table('inventory_supplier_invoice_lines as l')->join('inventory_supplier_invoices as i', 'i.id', '=', 'l.supplier_invoice_id')->where('i.public_id', $invoice)->value('l.id');
    }

    private function open(User $actor, string $invoice, array $extra = []): string
    {
        return app(SupplierClaimService::class)->open($this->as($actor), $invoice, ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'reason' => 'short_delivery', 'note' => 'DO-88231 one box short', 'claimed' => '1.25', 'lines' => [['line_id' => $this->lineId($invoice), 'quantity' => '1', 'amount' => '1.25']], ...$extra]);
    }

    private function step(User $actor, string $claim, string $step, array $extra = []): void
    {
        app(SupplierClaimService::class)->step($this->as($actor), $claim, $step, ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'lock_version' => (int) DB::table('inventory_supplier_claims')->where('public_id', $claim)->value('lock_version'), ...$extra]);
    }

    /** @return array<string, mixed> */
    private function props(User $actor, array $query = []): array
    {
        return $this->actingAs($this->as($actor))->get(route('inventory.supplier-invoices', $query))->assertOk()->viewData('page')['props']['invoices'];
    }

    public function test_finance_opens_a_claim_and_follows_it_to_closed(): void
    {
        $id = $this->bill();
        $finance = $this->staff('finance_officer');

        // Finance only: the Account Assistant, the Director and a CA Supervisor are refused, in the service and the route.
        foreach (['account_assistant', 'director', 'ca_supervisor'] as $role) {
            $this->assertThrows(fn () => $this->open($this->staff($role), $id), AuthorizationException::class);
            $this->actingAs($this->staff($role))->post(route('inventory.supplier-invoices.claims.store', $id), ['expected_branch_id' => $this->branch->id,
                'idempotency_key' => (string) Str::uuid(), 'reason' => 'damaged'])->assertForbidden();
        }
        // A reason, lines and an amount within the bill; Other needs a note.
        $this->assertThrows(fn () => $this->open($finance, $id, ['reason' => 'other', 'note' => ' ']), ValidationException::class, 'note');
        $this->assertThrows(fn () => $this->open($finance, $id, ['claimed' => '9.00']), ValidationException::class, 'more than the bill');
        $this->assertThrows(fn () => $this->open($finance, $id, ['lines' => [['line_id' => $this->lineId($id), 'quantity' => '3']]]), ValidationException::class, 'more than was billed');
        $this->assertThrows(fn () => $this->open($finance, $id, ['lines' => [['line_id' => $this->lineId($id)]]]), ValidationException::class, 'quantity or an amount');
        $this->assertThrows(fn () => $this->open($finance, $id, ['claimed' => '1.2.5']), ValidationException::class, 'ringgit');

        // With the hold ticked, the bill is held in the same step; the same press again opens and holds nothing twice.
        $key = (string) Str::uuid();
        $claim = $this->open($finance, $id, ['idempotency_key' => $key, 'hold' => true]);
        $this->assertSame($claim, $this->open($finance, $id, ['idempotency_key' => $key, 'hold' => true]));
        $this->assertThrows(fn () => $this->open($finance, $id, ['idempotency_key' => $key, 'reason' => 'damaged']), ValidationException::class, 'already used');
        $this->assertThrows(fn () => $this->open($finance, $id), ValidationException::class, 'already has an open claim');
        $this->assertSame(1, DB::table('inventory_supplier_claims')->count());
        $this->assertSame('short_delivery', DB::table('inventory_supplier_invoice_holds')->sole()->reason);
        $record = DB::table('inventory_supplier_claims')->sole();
        $this->assertSame(['open', 125, 'DO-88231 one box short'], [$record->status, (int) $record->claimed_sen, Crypt::decryptString((string) $record->note)]);
        $this->assertSame(['1.000', 125], [(string) DB::table('inventory_supplier_claim_lines')->sole()->quantity, (int) DB::table('inventory_supplier_claim_lines')->sole()->amount_sen]);
        $audit = DB::table('audit_logs')->where('event', 'inventory.supplier_claim.opened')->sole();
        $meta = json_decode((string) $audit->metadata, true);
        $this->assertSame(['short_delivery', 125, true], [$meta['reason'], $meta['claimed_sen'], $meta['held']]);
        $this->assertStringNotContainsString('DO-88231', (string) $audit->metadata);

        // Invalid jumps are refused; a credit note needs its number and amount; a stale version is refused.
        $this->assertThrows(fn () => $this->step($finance, $claim, 'credit_note', ['credit_note_reference' => 'CN-1', 'credit_note_amount' => '1.25']), ValidationException::class, 'does not follow');
        $this->assertThrows(fn () => $this->step($finance, $claim, 'sent', ['sent_on' => CarbonImmutable::now($this->branch->timezone)->addDay()->toDateString()]), ValidationException::class, 'between');
        $this->assertThrows(fn () => $this->step($finance, $claim, 'sent', ['sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString(), 'lock_version' => 5]), ValidationException::class, 'changed');
        $sentKey = (string) Str::uuid();
        $this->step($finance, $claim, 'sent', ['idempotency_key' => $sentKey, 'sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]);
        $this->step($finance, $claim, 'sent', ['idempotency_key' => $sentKey, 'sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString(), 'lock_version' => 1]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.supplier_claim.sent')->count());
        $this->assertThrows(fn () => $this->step($finance, $claim, 'credit_note', ['credit_note_amount' => '1.25']), ValidationException::class, 'credit note number');
        $this->assertThrows(fn () => $this->step($finance, $claim, 'close', ['closed_reason' => 'nope']), ValidationException::class, 'reason');
        $this->step($finance, $claim, 'credit_note', ['credit_note_reference' => 'CN-7781', 'credit_note_amount' => '1.25']);
        $this->assertSame(125, json_decode((string) DB::table('audit_logs')->where('event', 'inventory.supplier_claim.credit_note_received')->sole()->metadata, true)['credit_note_sen']);
        $this->assertThrows(fn () => $this->step($finance, $claim, 'sent', ['sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]), ValidationException::class, 'does not follow');
        $this->step($finance, $claim, 'close');
        $this->assertSame(['closed', null, 'CN-7781', 125], array_values((array) DB::table('inventory_supplier_claims')->select('status', 'closed_reason', 'credit_note_reference', 'credit_note_sen')->sole()));
        $this->assertThrows(fn () => $this->step($finance, $claim, 'close', ['closed_reason' => 'supplier_refused']), ValidationException::class, 'does not follow');

        // A new claim on the same bill once the first is closed; the hold is already on, so it is not held again.
        $second = $this->open($finance, $id, ['reason' => 'over_charged', 'note' => null, 'claimed' => '0.50']);
        $this->assertThrows(fn () => $this->step($finance, $second, 'close'), ValidationException::class, 'reason');
        $this->step($finance, $second, 'close', ['closed_reason' => 'supplier_refused']);
        $this->assertSame('supplier_refused', DB::table('inventory_supplier_claims')->where('public_id', $second)->value('closed_reason'));
    }

    public function test_the_page_shows_claims_with_amounts_only_to_cost_holders_and_details_only_to_bill_workers(): void
    {
        $id = $this->bill();
        $finance = $this->staff('finance_officer');
        $claim = $this->open($finance, $id);
        $this->step($finance, $claim, 'sent', ['sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]);
        $this->step($finance, $claim, 'credit_note', ['credit_note_reference' => 'CN-7781', 'credit_note_amount' => '1.25']);

        $props = $this->props($finance, ['claims' => '1']);
        $this->assertSame([true, true, 1], [$props['canClaim'], $props['claimsOnly'], $props['claimCount']]);
        $row = $props['invoices']['rows'][0];
        $this->assertSame($id, $row['publicId']);
        $this->assertSame(['credit_note_received', 125, 125, 'CN-7781', 'DO-88231 one box short', 125], [$row['claims'][0]['status'], $row['claims'][0]['claimedSen'],
            $row['claims'][0]['creditNoteSen'], $row['claims'][0]['creditNoteReference'], $row['claims'][0]['note'], $row['claims'][0]['lines'][0]['amountSen']]);
        $this->assertIsInt($row['lines'][0]['lineId']);

        // Every bill viewer holds cost today, so a test-only recorder without cost: details yes, amounts no, no claim controls.
        $recorder = $this->staff('ca_supervisor');
        $recorder->givePermissionTo(SupplierInvoiceService::RECORD);
        $page = $this->props($recorder, ['tab' => 'matched']);
        $this->assertSame([false, false], [$page['showAmounts'], $page['canClaim']]);
        $assistant = collect($page['invoices']['rows'])->firstWhere('publicId', $id)['claims'][0];
        $this->assertArrayNotHasKey('claimedSen', $assistant);
        $this->assertArrayNotHasKey('creditNoteSen', $assistant);
        $this->assertArrayNotHasKey('amountSen', $assistant['lines'][0]);
        $this->assertSame(['CN-7781', '1.000'], [$assistant['creditNoteReference'], $assistant['lines'][0]['quantity']]);
        // The Director sees amounts read only, without the note or the credit note number.
        $director = $this->props($this->staff('director'), ['tab' => 'matched']);
        $claimRow = collect($director['invoices']['rows'])->firstWhere('publicId', $id)['claims'][0];
        $this->assertSame([false, 125, null, null], [$director['canClaim'], $claimRow['claimedSen'], $claimRow['note'], $claimRow['creditNoteReference']]);
    }

    public function test_another_branch_is_refused(): void
    {
        $id = $this->bill();
        $finance = $this->staff('finance_officer');
        $claim = $this->open($finance, $id);
        $other = new Branch;
        $other->forceFill(['organisation_id' => $this->branch->organisation_id, 'code' => 'SYN-STK74', 'name' => 'Synthetic claim branch', 'timezone' => 'Asia/Kuala_Lumpur', 'is_active' => true])->save();
        // The expected branch must be the active one.
        $this->assertThrows(fn () => app(SupplierClaimService::class)->step($this->as($finance), $claim, 'sent', ['expected_branch_id' => $other->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]), ValidationException::class, 'active branch');
        // A Finance Officer working at another branch does not find this branch's bill or claim.
        $elsewhere = (new VerifiedReceivingFixture($other))->actor('finance_officer');
        app(BranchAccessService::class)->select($elsewhere, $other);
        $this->assertThrows(fn () => app(SupplierClaimService::class)->open($elsewhere, $id, ['expected_branch_id' => $other->id, 'idempotency_key' => (string) Str::uuid(),
            'reason' => 'damaged', 'claimed' => '1.00', 'lines' => [['line_id' => $this->lineId($id), 'amount' => '1.00']]]), HttpException::class);
        $this->assertThrows(fn () => app(SupplierClaimService::class)->step($elsewhere, $claim, 'sent', ['expected_branch_id' => $other->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'sent_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]), HttpException::class);
    }

    public function test_postgresql_keeps_each_status_and_its_fields_consistent(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL rules.');
        }
        $id = $this->bill();
        $claim = $this->open($this->staff('finance_officer'), $id);
        $attempt = function (array $change, string $message): void {
            DB::beginTransaction();
            try {
                DB::table('inventory_supplier_claims')->update($change);
                $this->fail('PostgreSQL accepted: '.json_encode($change));
            } catch (QueryException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            } finally {
                DB::rollBack();
            }
        };
        $attempt(['status' => 'sent'], 'supplier_claims_shape');
        $attempt(['status' => 'credit_note_received', 'sent_on' => '2026-12-16'], 'supplier_claims_shape');
        $attempt(['credit_note_reference' => 'CN-1'], 'supplier_claims_shape');
        $attempt(['status' => 'closed'], 'supplier_claims_shape');
        $attempt(['status' => 'closed', 'closed_reason' => 'supplier_refused', 'credit_note_reference' => 'CN-1', 'credit_note_sen' => 10], 'supplier_claims_shape');
        $attempt(['reason' => 'other', 'note' => null], 'supplier_claims_shape');
        $attempt(['status' => 'pending'], 'supplier_claims_shape');
        DB::beginTransaction();
        try {
            DB::table('inventory_supplier_claim_lines')->update(['quantity' => null, 'amount_sen' => null]);
            $this->fail('PostgreSQL accepted an empty claim line.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('supplier_claim_lines_shape', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        $this->assertSame('open', DB::table('inventory_supplier_claims')->where('public_id', $claim)->value('status'));
    }
}
