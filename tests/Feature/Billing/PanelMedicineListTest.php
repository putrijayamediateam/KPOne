<?php

namespace Tests\Feature\Billing;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineList;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListsPage;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineRule;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Clinical\ClinicalTestCase;

/**
 * PNL-MED-1 (owner, 15 Dec 2026): each Panel's monthly medicine list, uploaded as CSV by the Panel Officer and approved
 * by a Finance Officer or the Director who did not prepare it. Synthetic medicines and amounts only.
 */
class PanelMedicineListTest extends ClinicalTestCase
{
    private User $officer;

    private User $finance;

    private Panel $panel;

    private PanelMedicineListService $service;

    private const LIMITS = "Code,Product name,Generic name,Unit,Max cost per unit (RM),Qty limit ordinary chronic,Qty limit ordinary non-chronic,Qty limit VIP chronic,Qty limit VIP non-chronic,Supplement,Status\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->officer = $this->actor('panel_officer');
        $this->finance = $this->actor('finance_officer');
        foreach ([$this->officer, $this->finance] as $user) {
            $this->selectBranch($user);
        }
        $this->panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'SYN-MED', 'name' => 'Synthetic Panel']);
        $this->service = app(PanelMedicineListService::class);
    }

    private function start(string $month = '2026-11'): PanelMedicineList
    {
        return $this->service->create($this->officer, [
            'expected_branch_id' => $this->branch->id, 'panel' => $this->panel->id, 'month' => $month, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function upload(PanelMedicineList $list, string $csv, string $sheet = 'pmcare_limits', ?User $by = null): PanelMedicineList
    {
        return $this->service->upload($by ?? $this->officer, $list, [
            'expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, 'sheet' => $sheet,
        ], UploadedFile::fake()->createWithContent('limits.csv', $csv));
    }

    /** @param array<string, mixed> $extra */
    private function step(string $action, PanelMedicineList $list, User $by, array $extra = []): PanelMedicineList
    {
        return $this->service->{$action}($by, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, ...$extra]);
    }

    private function approved(string $csv, string $month = '2026-11', string $from = '2026-11-01'): PanelMedicineList
    {
        $list = $this->start($month);
        $this->upload($list, $csv);
        $this->step('submit', $list, $this->officer);

        return $this->step('approve', $list, $this->finance, ['effective_from' => $from]);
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

    public function test_officer_prepares_and_someone_else_approves_with_limits_read_exactly(): void
    {
        $list = $this->start();
        $this->upload($list, self::LIMITS."SYN-001,Synthetic Paracetamol 500mg,Paracetamol,TAB,RM 0.15,90,20,270,60,No,Active\nSYN-002,Synthetic Vitamin C,Ascorbic acid,TAB,\"1,234.50\",-,,,,Yes,\n");
        $rule = PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->where('panel_code', 'SYN-001')->firstOrFail();
        $this->assertSame(15, $rule->price_limit_sen);
        $this->assertSame('20.000', $rule->qty_ordinary_non_chronic);
        $this->assertSame(['Status' => 'Active'], $rule->details);
        $supplement = PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->where('panel_code', 'SYN-002')->firstOrFail();
        $this->assertSame(123450, $supplement->price_limit_sen);
        $this->assertNull($supplement->qty_ordinary_chronic);
        $this->assertTrue($supplement->is_supplement);

        $this->step('submit', $list, $this->officer);
        // The Panel Officer cannot approve at all; someone holding both permissions still cannot approve a list they prepared.
        try {
            $this->step('approve', $list, $this->officer, ['effective_from' => '2026-11-01']);
            $this->fail('The Panel Officer approved a list.');
        } catch (AuthorizationException) {
        }
        $this->officer->givePermissionTo(PanelMedicineListService::APPROVE);
        $this->assertStringContainsString('You prepared this list', $this->refusal(fn () => $this->step('approve', $list, $this->officer->fresh(), ['effective_from' => '2026-11-01'])));
        $list = $this->step('approve', $list, $this->finance, ['effective_from' => '2026-11-01']);
        $this->assertSame('approved', $list->status);
        $this->assertSame('2026-11-01', $list->effective_from?->toDateString());

        $events = AuditLog::query()->where('subject_type', $list->getMorphClass())->where('subject_id', $list->id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['panel_medicine_list.created', 'panel_medicine_list.sheet_uploaded', 'panel_medicine_list.submitted', 'panel_medicine_list.approved'], $events);
        $metadata = json_encode(AuditLog::query()->where('subject_id', $list->id)->where('subject_type', $list->getMorphClass())->pluck('metadata')->all());
        $this->assertStringNotContainsString('Paracetamol', (string) $metadata);
        $this->assertStringNotContainsString('SYN-001', (string) $metadata);
    }

    public function test_a_wrong_or_broken_file_is_refused_with_the_line(): void
    {
        $list = $this->start();
        $this->assertStringContainsString('not in the PMCare · Medicine limits template', $this->refusal(fn () => $this->upload($list, "Kod MCD,Nama produk\nX,Y\n")));
        $this->assertStringContainsString('needs these columns: Product name', $this->refusal(fn () => $this->upload($list, "Code,Unit\nX,TAB\n")));
        $this->assertStringContainsString('Line 2, Max cost per unit (RM): "abc" is not an amount', $this->refusal(fn () => $this->upload($list, self::LIMITS."SYN-1,A,,,abc,,,,,,\n")));
        $this->assertStringContainsString('Line 3, Product name: it is empty.', $this->refusal(fn () => $this->upload($list, self::LIMITS."SYN-1,A,,,,,,,,,\nSYN-2,,,,,,,,,,\n")));
        $this->assertStringContainsString('Lines 2 and 3 are the same line (Code)', $this->refusal(fn () => $this->upload($list, self::LIMITS."SYN-1,A,,,,,,,,,\nsyn-1,B,,,,,,,,,\n")));
        $this->assertStringContainsString('write Yes or No', $this->refusal(fn () => $this->upload($list, self::LIMITS."SYN-1,A,,,,,,,,Ya,\n")));
        $this->assertSame(0, PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->count());
        $this->assertSame(1, $list->fresh()->lock_version);
    }

    public function test_what_changed_is_compared_with_the_list_in_force(): void
    {
        $this->approved(self::LIMITS."SYN-001,Synthetic Paracetamol,,TAB,0.15,90,20,,,No,\nSYN-002,Synthetic Cough Syrup,,BTL,8.00,,1,,,No,\nSYN-003,Synthetic Old Cream,,TUBE,5.00,,1,,,No,\n");
        $next = $this->start('2026-12');
        $this->upload($next, self::LIMITS."SYN-001,Synthetic Paracetamol,,TAB,0.18,90,20,,,No,\nSYN-002,Synthetic Cough Syrup,,BTL,8.00,,1,,,No,\nSYN-004,Synthetic New Gel,,TUBE,6.00,,1,,,No,\n");

        $page = app(PanelMedicineListsPage::class)->show($this->officer, $next->fresh(), 'changed', null, 1);
        $this->assertSame(['added' => 1, 'changed' => 1, 'removed' => 1], array_intersect_key($page['summary'][0], ['added' => 0, 'changed' => 0, 'removed' => 0]));
        $this->assertSame('November 2026', $page['base']['month']);
        $this->assertSame([['label' => 'Price limit', 'before' => 'RM 0.15', 'after' => 'RM 0.18']], $page['changes'][0]['fields']);
        $this->assertFalse($page['can']['decide']);
        $removed = app(PanelMedicineListsPage::class)->show($this->officer, $next->fresh(), 'removed', null, 1);
        $this->assertSame('Synthetic Old Cream', $removed['changes'][0]['name']);

        // A later list applies after the one in force.
        $this->step('submit', $next, $this->officer);
        $this->assertStringContainsString('Choose a later date', $this->refusal(fn () => $this->step('approve', $next, $this->finance, ['effective_from' => '2026-11-01'])));
        $this->assertSame('approved', $this->step('approve', $next, $this->finance, ['effective_from' => '2026-12-01'])->status);
    }

    public function test_the_same_file_again_changes_nothing_and_a_new_file_replaces_the_sheet(): void
    {
        $list = $this->start();
        $csv = self::LIMITS."SYN-001,Synthetic Paracetamol,,TAB,0.15,,,,,No,\n";
        $this->upload($list, $csv);
        $version = $list->fresh()->lock_version;
        $this->upload($list, $csv);
        $this->assertSame($version, $list->fresh()->lock_version);
        $this->upload($list, self::LIMITS."SYN-009,Synthetic Ibuprofen,,TAB,0.30,,,,,No,\n");
        $this->assertSame(['SYN-009'], PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->pluck('panel_code')->all());
        $this->assertSame(1, $list->sheets()->count());
    }

    public function test_one_open_list_per_panel_and_the_other_steps(): void
    {
        $list = $this->start();
        $this->assertStringContainsString('already has a list in progress', $this->refusal(fn () => $this->start('2026-12')));
        $this->assertStringContainsString('Upload at least one sheet', $this->refusal(fn () => $this->step('submit', $list, $this->officer)));
        $this->upload($list, self::LIMITS."SYN-001,Synthetic Paracetamol,,TAB,0.15,,,,,No,\n");
        $this->step('submit', $list, $this->officer);
        $this->assertStringContainsString('3 to 500 characters', $this->refusal(fn () => $this->step('reject', $list, $this->finance, ['note' => ''])));
        $this->assertSame('draft', $this->step('withdraw', $list, $this->officer)->status);
        $this->assertSame('discarded', $this->step('discard', $list, $this->officer)->status);
        // A stale page is refused.
        $this->assertStringContainsString('This list has changed', $this->refusal(fn () => $this->service->submit($this->officer, $list, ['expected_branch_id' => $this->branch->id, 'lock_version' => 1])));

        $second = $this->start('2026-12');
        $this->upload($second, self::LIMITS."SYN-001,Synthetic Paracetamol,,TAB,0.15,,,,,No,\n");
        $this->step('submit', $second, $this->officer);
        $rejected = $this->step('reject', $second, $this->finance, ['note' => 'Wrong month on the sheet']);
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Wrong month on the sheet', $rejected->fresh()->decision_note);
    }

    public function test_an_approved_list_is_fixed_in_the_database(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL guards only.');
        }
        $list = $this->approved(self::LIMITS."SYN-001,Synthetic Paracetamol,,TAB,0.15,,,,,No,\n");
        foreach ([
            fn () => DB::table('panel_medicine_rules')->where('panel_medicine_list_id', $list->id)->update(['price_limit_sen' => 1]),
            fn () => DB::table('panel_medicine_rules')->where('panel_medicine_list_id', $list->id)->delete(),
            fn () => DB::table('panel_medicine_lists')->where('id', $list->id)->update(['lock_version' => $list->lock_version + 1, 'status' => 'draft']),
            fn () => DB::table('panel_medicine_lists')->where('id', $list->id)->delete(),
        ] as $write) {
            try {
                DB::transaction($write);
                $this->fail('The database allowed a change to an approved list.');
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode(), $e->getMessage());
            }
        }
    }

    public function test_the_permissions_are_held_by_exactly_the_approved_roles(): void
    {
        $holders = fn (string $permission): array => array_keys(array_filter(PermissionCatalogue::roles(), fn (array $permissions): bool => in_array($permission, $permissions, true)));
        $this->assertEqualsCanonicalizing(['panel_officer'], $holders(PanelMedicineListService::PROPOSE));
        $this->assertEqualsCanonicalizing(['finance_officer', 'director'], $holders(PanelMedicineListService::APPROVE));
    }

    public function test_pages_follow_the_panel_price_permissions(): void
    {
        $this->actingAs($this->officer)->get('/panel-medicine-lists')->assertOk()
            ->assertInertia(fn ($page) => $page->component('PanelMedicineLists/Index')->where('can.propose', true)->has('sheets', 9));
        $template = $this->actingAs($this->officer)->get('/panel-medicine-lists/templates/aia_max_qty')->assertOk()->streamedContent();
        $this->assertSame("\xEF\xBB\xBFDiagnosis,Diagnosis code,Medicine,Medicine code,Unit,Strength,Max unit price (RM),Max qty,Max per claim (RM)\r\n", $template);
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->actingAs($ca)->get('/panel-medicine-lists')->assertForbidden();

        $list = $this->start();
        $this->actingAs($this->officer)->post("/panel-medicine-lists/{$list->public_id}/sheets", [
            'expected_branch_id' => $this->branch->id, 'lock_version' => 1, 'sheet' => 'pmcare_supplements',
            'file' => UploadedFile::fake()->createWithContent('supplements.csv', "Code,Product name,Generic name\nSYN-1,Synthetic Fish Oil,\n"),
        ])->assertRedirect("/panel-medicine-lists/{$list->public_id}");
        $this->actingAs($this->finance)->get("/panel-medicine-lists/{$list->public_id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('PanelMedicineLists/Show')->where('summary.0.added', 1)->where('can.decide', false));
    }
}
