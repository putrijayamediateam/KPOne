<?php

namespace Tests\Feature\Billing;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineList;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatch;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatchPage;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatchService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Clinical\ClinicalTestCase;

/**
 * PNL-MED-2 (owner, 15 Dec 2026): Panel lines matched once to our catalogue medicines (or marked not a medicine) and
 * remembered for later months, and the lookup across Panels. Synthetic medicines and amounts only.
 */
class PanelMedicineMatchTest extends ClinicalTestCase
{
    private User $officer;

    private User $finance;

    private Panel $panel;

    private MedicineCatalogueItem $paracetamol;

    private const LIMITS = "Code,Product name,Generic name,Unit,Max cost per unit (RM),Qty limit ordinary chronic,Qty limit ordinary non-chronic,Qty limit VIP chronic,Qty limit VIP non-chronic,Supplement,Status\n";

    private const ROWS = "SYN-001,Synthetic Paracetamol 500mg,Paracetamol,TAB,0.15,90,20,270,60,No,\nSYN-900,Synthetic Dressing Set,,SET,5.00,,2,,,No,\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->officer = $this->actor('panel_officer');
        $this->finance = $this->actor('finance_officer');
        foreach ([$this->officer, $this->finance] as $user) {
            $this->selectBranch($user);
        }
        $this->panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'SYN-MED', 'name' => 'Synthetic Panel']);
        $this->paracetamol = MedicineCatalogueItem::factory()->create([
            'organisation_id' => $this->organisation->id, 'display_name' => 'Synthetic Paracetamol Tablet', 'strength_text' => '500 mg',
            'created_by_user_id' => $this->finance->id, 'updated_by_user_id' => $this->finance->id, 'is_active' => true,
        ]);
    }

    private function approved(string $month, string $from): PanelMedicineList
    {
        $service = app(PanelMedicineListService::class);
        $list = $service->create($this->officer, ['expected_branch_id' => $this->branch->id, 'panel' => $this->panel->id, 'month' => $month, 'idempotency_key' => (string) Str::uuid()]);
        $service->upload($this->officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'sheet' => 'pmcare_limits'],
            UploadedFile::fake()->createWithContent('limits.csv', self::LIMITS.self::ROWS));
        $service->submit($this->officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version]);

        return $service->approve($this->finance, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'effective_from' => $from]);
    }

    /** @param array<string, mixed> $a */
    private function save(PanelMedicineList $list, array $a, ?User $by = null): PanelMedicineMatch
    {
        return app(PanelMedicineMatchService::class)->save($by ?? $this->officer, $list, ['expected_branch_id' => $this->branch->id, ...$a]);
    }

    public function test_officer_matches_once_and_next_month_is_already_matched(): void
    {
        $november = $this->approved('2026-11', '2026-11-01');
        $key = PanelMedicineMatch::keyFor('SYN-001', 'x', null);

        $page = $this->actingAs($this->officer)->get("/panel-medicine-lists/{$november->public_id}/match")->assertOk();
        $page->assertInertia(fn (AssertableInertia $p) => $p->component('PanelMedicineLists/Match')
            ->where('counts', ['to_match' => 2, 'matched' => 0, 'not_medicine' => 0])
            ->where('lines.0.key', $key)
            ->where('lines.0.suggestions.0.id', $this->paracetamol->public_id));

        $match = $this->save($november, ['key' => $key, 'kind' => 'medicine', 'medicine' => $this->paracetamol->public_id, 'lock_version' => 0]);
        $this->assertSame(1, $match->lock_version);
        // The same choice again changes nothing (a double click or a retry).
        $this->assertSame(1, $this->save($november, ['key' => $key, 'kind' => 'medicine', 'medicine' => $this->paracetamol->public_id, 'lock_version' => 0])->lock_version);
        $this->save($november, ['key' => PanelMedicineMatch::keyFor('SYN-900', 'x', null), 'kind' => 'not_medicine', 'lock_version' => 0]);

        $december = $this->approved('2026-12', '2026-12-01');
        $this->actingAs($this->officer)->get("/panel-medicine-lists/{$december->public_id}/match?tab=matched")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('counts', ['to_match' => 0, 'matched' => 1, 'not_medicine' => 1])
                ->where('lines.0.medicine.id', $this->paracetamol->public_id));

        // A stale version is refused; the right one changes the match and writes a values-free audit row.
        $this->assertStringContainsString('Reload', $this->refusal(fn () => $this->save($december, ['key' => $key, 'kind' => 'not_medicine', 'lock_version' => 0])));
        $this->save($december, ['key' => $key, 'kind' => 'not_medicine', 'lock_version' => 1]);
        $events = AuditLog::query()->where('subject_type', $match->getMorphClass())->where('subject_id', $match->id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['panel_medicine_match.saved', 'panel_medicine_match.changed'], $events);
        $metadata = (string) json_encode(AuditLog::query()->where('subject_type', $match->getMorphClass())->pluck('metadata')->all());
        $this->assertStringNotContainsString('Paracetamol', $metadata);
        $this->assertStringNotContainsString('SYN-001', $metadata);
    }

    public function test_refusals_permissions_and_the_database_guard(): void
    {
        $list = $this->approved('2026-11', '2026-11-01');
        $this->assertStringContainsString('not on this list', $this->refusal(fn () => $this->save($list, ['key' => 'code:nope', 'kind' => 'not_medicine', 'lock_version' => 0])));
        $this->assertStringContainsString('Choose one of our medicines', $this->refusal(fn () => $this->save($list, ['key' => 'code:syn-001', 'kind' => 'medicine', 'lock_version' => 0])));
        $other = MedicineCatalogueItem::factory()->create(['organisation_id' => $this->organisation->id, 'is_active' => false,
            'created_by_user_id' => $this->finance->id, 'updated_by_user_id' => $this->finance->id]);
        $this->assertStringContainsString('active medicine', $this->refusal(fn () => $this->save($list, ['key' => 'code:syn-001', 'kind' => 'medicine', 'medicine' => $other->public_id, 'lock_version' => 0])));

        // The Finance Officer may read the match page but not save a match; a CA sees neither page.
        $this->actingAs($this->finance)->get("/panel-medicine-lists/{$list->public_id}/match")->assertOk();
        $this->actingAs($this->finance)->post("/panel-medicine-lists/{$list->public_id}/matches", ['expected_branch_id' => $this->branch->id, 'key' => 'code:syn-001', 'kind' => 'not_medicine', 'lock_version' => 0])->assertForbidden();
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->actingAs($ca)->get("/panel-medicine-lists/{$list->public_id}/match")->assertForbidden();
        $this->actingAs($ca)->get('/panel-medicine-lists/medicines?q=para')->assertForbidden();

        $this->actingAs($this->officer)->getJson('/panel-medicine-lists/medicines?q=synthetic para')->assertOk()
            ->assertJsonPath('data.0.id', $this->paracetamol->public_id)->assertJsonCount(1, 'data');

        $match = $this->save($list, ['key' => 'code:syn-001', 'kind' => 'not_medicine', 'lock_version' => 0]);
        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach ([
                fn () => DB::table('panel_medicine_matches')->where('id', $match->id)->delete(),
                fn () => DB::table('panel_medicine_matches')->where('id', $match->id)->update(['match_key' => 'code:other', 'lock_version' => 2]),
                fn () => DB::table('panel_medicine_matches')->where('id', $match->id)->update(['kind' => 'medicine']),
            ] as $attempt) {
                try {
                    DB::transaction($attempt);
                    $this->fail('The database allowed a forbidden change to a match.');
                } catch (QueryException) {
                }
            }
        }
    }

    public function test_lookup_shows_each_panel_side_by_side_and_unmatched_lines(): void
    {
        $list = $this->approved('2026-11', '2026-11-01');
        $this->save($list, ['key' => 'code:syn-001', 'kind' => 'medicine', 'medicine' => $this->paracetamol->public_id, 'lock_version' => 0]);

        $this->actingAs($this->officer)->get('/panel-medicines?q=paracetamol')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('PanelMedicineLists/Lookup')
                ->where('medicines.0.id', $this->paracetamol->public_id)
                ->where('medicines.0.panels.0.panel', 'Synthetic Panel')
                ->where('medicines.0.panels.0.lines.0.code', 'SYN-001')
                ->where('medicines.0.panels.0.lines.0.limits', ['Price RM 0.15', 'Qty 20 (ordinary, non-chronic)'])
                ->where('unmatched', []));
        $this->actingAs($this->officer)->get('/panel-medicines?q=dressing')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('medicines', [])->where('unmatched.0.code', 'SYN-900'));

        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->actingAs($ca)->get('/panel-medicines')->assertForbidden();
    }

    public function test_the_lists_page_shows_the_lookup_and_the_lists_with_lines_to_match(): void
    {
        $november = $this->approved('2026-11', '2026-11-01');
        $december = $this->approved('2026-12', '2026-12-01');
        $this->save($december, ['key' => 'code:syn-001', 'kind' => 'medicine', 'medicine' => $this->paracetamol->public_id, 'lock_version' => 0]);
        CarbonImmutable::setTestNow('2026-12-15 12:00:00');

        // The replaced November list is not offered for matching; a match counts for every list of the Panel.
        $waiting = [['id' => $december->public_id, 'panel' => 'Synthetic Panel', 'month' => 'Dec 2026', 'count' => 1]];
        $this->assertSame($waiting, app(PanelMedicineMatchPage::class)->unmatched($this->officer));
        $this->actingAs($this->officer)->get('/panel-medicine-lists?q=paracetamol')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lists.0.id', $december->public_id)->where('lists.0.inForce', true)->where('lists.0.replaced', false)
                ->where('lists.1.id', $november->public_id)->where('lists.1.replaced', true)
                ->where('lookup.medicines.0.id', $this->paracetamol->public_id)->missing('unmatched')
                ->loadDeferredProps(fn (AssertableInertia $d) => $d->where('unmatched', $waiting)));
        foreach (['', '/match'] as $page) {
            $this->actingAs($this->finance)->get("/panel-medicine-lists/{$december->public_id}{$page}")->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->missing('behind')
                    ->loadDeferredProps(fn (AssertableInertia $d) => $d->has('behind.lists', 2)->where('behind.unmatched', $waiting)));
        }

        $this->expectException(HttpException::class);
        app(PanelMedicineMatchPage::class)->unmatched($this->actor('ca'));
    }

    private function refusal(callable $action): string
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return implode(' ', collect($e->errors())->flatten()->all());
        }
        $this->fail('Expected a refusal.');
    }
}
