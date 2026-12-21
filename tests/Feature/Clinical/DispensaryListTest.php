<?php

namespace Tests\Feature\Clinical;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Dispensary\Services\DispensaryHandoffService;
use App\Domain\Clinical\Dispensary\Services\DispensaryListService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\TreatmentPlan;
use App\Domain\Clinical\Models\TreatmentPlanMedicineOrder;
use App\Domain\Clinical\Services\TreatmentPlanService;
use App\Domain\Organisation\Inventory\Models\MedicineCatalogueInventorySku;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DoctorCheckFixtures;

/**
 * DSP-27 (owner, 25 Nov 2026, Clean Look gap list B1 and B2): the branch's Dispensary list in three status tabs with
 * counts, read only.
 */
class DispensaryListTest extends ClinicalTestCase
{
    use DoctorCheckFixtures;

    /** @param array<string, mixed> $f */
    private function sendCase(array $f): void
    {
        $this->switchOn($f['visit']->branch);
        $this->selectBranch($f['ca'], $f['visit']->branch);
        app(DispensaryService::class)->sendForDoctorCheck($f['ca'], $f['case']->refresh(), [
            'expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $f['case']->refresh()->lock_version, 'retry_key' => (string) Str::uuid(),
        ]);
    }

    /** @param array<string, mixed> $f */
    private function completeCase(array $f): void
    {
        $this->selectBranch($f['ca'], $f['visit']->branch);
        app(DispensaryService::class)->complete($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $f['case']->refresh()->lock_version]);
    }

    private function listAs(User $actor, array $query = [], ?Branch $branch = null): TestResponse
    {
        $this->selectBranch($actor, $branch ?? $this->branch);

        return $this->actingAs($actor)->get(route('dispensary.index', $query));
    }

    public function test_a_returned_and_resent_case_counts_and_links_from_its_latest_handoff(): void
    {
        // Hand-checked example. Attempt 1 gives medicine A (1 line). The CA returns the case; the doctor re-sends A, B and
        // C. Attempt 2 gives A and B and the CA removes C (not dispensed), so the list must show 2 medicines, and once the
        // case is completed its label link must open (attempt 1 is "returned" and would hide it).
        $f = $this->prepared();
        $this->selectBranch($f['ca'], $f['visit']->branch);
        app(DispensaryService::class)->returnToDoctor($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $f['case']->refresh()->lock_version]);

        $doctor = $f['doctor'];
        $extra = function (string $name, bool $stocked) use ($doctor, $f): MedicineCatalogueItem {
            $medicine = new MedicineCatalogueItem;
            $medicine->forceFill([
                'public_id' => (string) Str::uuid(), 'organisation_id' => $doctor->organisation_id, 'code' => 'SYN-MED-'.Str::upper(Str::random(8)),
                'display_name' => $name, 'strength_text' => 'Synthetic strength', 'dosage_form' => 'Synthetic form', 'order_unit' => 'unit',
                'authorisation_class' => MedicineCatalogueItem::AUTHORISATION_DOCTOR_REQUIRED, 'is_active' => true,
                'created_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id,
            ])->save();
            if ($stocked) {
                (new MedicineCatalogueInventorySku)->forceFill(['organisation_id' => $doctor->organisation_id, 'medicine_catalogue_item_id' => $medicine->id, 'inventory_sku_id' => $f['sku']->id, 'is_active' => true, 'approved_by_user_id' => $doctor->id, 'approved_at' => now()->utc()])->save();
            }

            return $medicine;
        };
        $b = $extra('Synthetic medicine B', true);
        $c = $extra('Synthetic medicine C', false);
        $line = fn (?string $orderId, ?MedicineCatalogueItem $m, int $quantity = 1): array => [
            'public_id' => $orderId, 'catalogue_public_id' => $m?->public_id, 'quantity_ordered' => $quantity, 'dosage' => 'Synthetic dosage', 'frequency' => 'Synthetic frequency',
            'duration' => null, 'route' => null, 'administration_instruction' => null, 'indication' => null, 'precaution' => null,
        ];
        $plan = TreatmentPlan::query()->whereKey($f['case']->refresh()->treatment_plan_id)->sole();
        $orderA = TreatmentPlanMedicineOrder::query()->where('treatment_plan_id', $plan->id)->where('status', TreatmentPlanMedicineOrder::STATUS_ACTIVE)->sole();
        $this->selectBranch($doctor, $f['visit']->branch);
        $plan = app(TreatmentPlanService::class)->save($doctor, $f['visit']->refresh(), ['expected_branch_id' => $f['visit']->branch_id, 'lock_version' => $plan->lock_version, 'services' => [], 'medicines' => [
            $line($orderA->public_id, null, 2), $line(null, $b), $line(null, $c),
        ]]);
        $case = app(DispensaryHandoffService::class)->send($doctor, $f['visit']->refresh(), ['expected_branch_id' => $f['visit']->branch_id, 'lock_version' => $plan->lock_version, 'service_deliveries' => []]);

        $this->selectBranch($f['ca'], $f['visit']->branch);
        $case = app(DispensaryService::class)->start($f['ca'], $case, ['expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $case->lock_version]);
        $items = $case->handoffs()->where('status', DispensaryHandoff::STATUS_OPEN)->sole()->items()->get()->keyBy('medicine_catalogue_item_id');
        foreach ([[$f['medicine']->id, '2.000'], [$b->id, '1.000']] as [$medicineId, $quantity]) {
            $case = $f['case']->refresh();
            app(DispensaryService::class)->updateItem($f['ca'], $case, $items[$medicineId]->refresh(), [
                'expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $case->lock_version, 'item_lock_version' => $items[$medicineId]->refresh()->lock_version,
                'status' => 'dispensed', 'quantity_dispensed' => $quantity, 'reason' => null,
                'allocations' => [['location_public_id' => $f['location']->public_id, 'sku_public_id' => $f['sku']->public_id, 'batch_public_id' => $f['batch']->public_id, 'quantity' => $quantity]],
            ]);
        }
        $case = $f['case']->refresh();
        app(DispensaryService::class)->removeItem($f['ca'], $case, $items[$c->id]->refresh(), [
            'expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $case->lock_version, 'item_lock_version' => $items[$c->id]->refresh()->lock_version,
        ]);
        $this->assertSame(DispensaryItem::STATUS_NOT_DISPENSED, $items[$c->id]->refresh()->status);
        $this->assertSame([1, 2], $f['case']->refresh()->handoffs()->pluck('attempt_number')->all());

        $this->listAs($f['ca'], [], $f['visit']->branch)->assertInertia(fn (Assert $page) => $page
            ->where('list.rows.0.publicId', $f['case']->public_id)
            ->where('list.rows.0.medicineCount', 2));

        $this->completeCase($f);
        $this->listAs($f['ca'], ['tab' => 'done'], $f['visit']->branch)->assertInertia(fn (Assert $page) => $page
            ->where('list.rows.0.publicId', $f['case']->public_id)
            ->where('list.rows.0.medicineCount', 2)
            ->where('list.rows.0.labelUrl', route('dispensary.labels', $f['case']))
            ->where('list.rows.0.labelAction', 'reprint'));
        // The link must open: the label page reads the latest (completed) handoff too, not the returned attempt 1.
        $this->actingAs($f['ca'])->get(route('dispensary.labels', $f['case']))->assertOk();
        $this->selectBranch($f['doctor'], $f['visit']->branch);
        $this->actingAs($f['doctor'])->get(route('dispensary.labels', $f['case']))->assertOk();
    }

    public function test_cl3_type_and_doctor_filters_narrow_the_rows_and_each_row_carries_its_details(): void
    {
        // Two prepared consultation cases at the branch, each with its own doctor (one line: 2 × unit, no known allergies).
        $first = $this->prepared();
        $second = $this->prepared();
        $this->assertNotSame($first['doctor']->id, $second['doctor']->id);
        $ca = $first['ca'];

        $this->listAs($ca)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 2)
            ->where('list.type', '')->where('list.doctor', '')
            ->where('list.doctors', collect([$first['doctor'], $second['doctor']])->sortBy('name')->values()
                ->map(fn ($d) => ['id' => (string) $d->id, 'name' => $d->name])->all())
            ->where('list.rows.0.details.allergyStatus', 'no_known_allergies')
            ->where('list.rows.0.details.allergies', [])
            ->where('list.rows.0.details.items', [['name' => 'Synthetic medicine Synthetic strength', 'quantity' => '2', 'unit' => 'unit']]));

        // Doctor: only the first doctor's case; the tab counts stay whole.
        $this->listAs($ca, ['doctor' => (string) $first['doctor']->id])->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 1)
            ->where('list.rows.0.publicId', $first['case']->public_id)
            ->where('list.doctor', (string) $first['doctor']->id)
            ->where('list.counts.prepare', 2));

        // A doctor who has no case on this tab (or at this branch) is ignored, not trusted.
        $elsewhere = $this->doctor();
        $this->listAs($ca, ['doctor' => (string) $elsewhere->id])->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 2)->where('list.doctor', ''));

        // A doctor id that is not a number, and a doctor whose only case is on another tab (Done), are ignored too.
        $this->listAs($ca, ['doctor' => 'abc'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2)->where('list.doctor', ''));
        $done = $this->prepared();
        $this->completeCase($done);
        $this->listAs($ca, ['doctor' => (string) $done['doctor']->id])->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 2)->where('list.doctor', '')
            ->where('list.doctors', fn ($doctors) => ! collect($doctors)->contains('id', (string) $done['doctor']->id)));

        // Type: both are consultation cases; Medicine only shows none, an unknown type is ignored.
        $this->listAs($ca, ['type' => 'consultation'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2)->where('list.type', 'consultation'));
        $this->listAs($ca, ['type' => 'otc'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 0)->where('list.counts.prepare', 2));
        $this->listAs($ca, ['type' => 'nonsense'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2)->where('list.type', ''));
    }

    public function test_cl3_row_details_show_the_patients_active_allergen_names(): void
    {
        $f = $this->prepared();
        $profile = PatientAllergyProfile::query()->where('patient_id', $f['visit']->patient_id)->sole();
        // Synthetic state (test only): an active and an entered-in-error allergy on the same profile; only the active
        // one is listed, as on the case page.
        DB::table('patient_allergy_profiles')->where('id', $profile->id)->update(['status' => PatientAllergyProfile::STATUS_HAS_ALLERGIES]);
        $base = ['organisation_id' => $f['visit']->organisation_id, 'patient_allergy_profile_id' => $profile->id, 'recorded_at' => now(), 'recorded_by_user_id' => $f['doctor']->id, 'updated_by_user_id' => $f['doctor']->id, 'created_at' => now(), 'updated_at' => now()];
        DB::table('patient_allergy_records')->insert([...$base, 'public_id' => (string) Str::uuid(), 'allergen_text' => 'Synthetic allergen A', 'status' => 'active']);
        DB::table('patient_allergy_records')->insert([...$base, 'public_id' => (string) Str::uuid(), 'allergen_text' => 'Synthetic allergen B', 'status' => 'entered_in_error', 'entered_in_error_at' => now(), 'entered_in_error_by_user_id' => $f['doctor']->id]);

        $this->listAs($f['ca'])->assertInertia(fn (Assert $page) => $page
            ->where('list.rows.0.details.allergyStatus', PatientAllergyProfile::STATUS_HAS_ALLERGIES)
            ->where('list.rows.0.details.allergies', ['Synthetic allergen A']));
    }

    public function test_cl3_item_quantities_drop_trailing_zeros_only(): void
    {
        // Hand-checked: exact decimal:3 quantities read as people write them; null stays null.
        $quantity = new \ReflectionMethod(DispensaryListService::class, 'quantity');
        $service = app(DispensaryListService::class);
        foreach (['2.000' => '2', '2.500' => '2.5', '0.250' => '0.25', '10.000' => '10', '120.000' => '120'] as $in => $out) {
            $this->assertSame($out, $quantity->invoke($service, $in), $in);
        }
        $this->assertNull($quantity->invoke($service, null));
    }

    public function test_each_case_sits_in_one_tab_with_the_counts(): void
    {
        $preparing = $this->prepared();
        $done = $this->prepared();
        $this->completeCase($done);
        $waiting = $this->prepared();
        $this->sendCase($waiting);

        $this->listAs($preparing['ca'])->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dispensary/Index')
            ->where('list.tab', 'prepare')
            ->where('list.counts', ['prepare' => 1, 'check' => 1, 'done' => 1])
            ->has('list.rows', 1)
            ->where('list.rows.0.publicId', $preparing['case']->public_id)
            ->where('list.rows.0.status', DispensaryCase::STATUS_DISPENSING)
            ->where('list.rows.0.queueNumber', fn ($n) => is_string($n) && str_starts_with($n, 'A-'))
            ->where('list.rows.0.medicineCount', 1)
            ->where('list.rows.0.labelUrl', null)
            ->where('list.rows.0.caseUrl', route('dispensary.show', $preparing['case'])));

        $this->listAs($preparing['ca'], ['tab' => 'check'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)
            ->where('list.rows.0.publicId', $waiting['case']->public_id));

        $this->listAs($preparing['ca'], ['tab' => 'done'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)
            ->where('list.rows.0.publicId', $done['case']->public_id)
            ->where('list.rows.0.waitingMinutes', null)
            ->where('list.rows.0.completedAt', fn ($t) => is_string($t) && $t !== '')
            ->where('list.rows.0.labelUrl', route('dispensary.labels', $done['case']))
            ->where('list.rows.0.labelAction', 'reprint'));

        // The label link opens for the CA (print) and for the doctor (view only).
        $this->listAs($preparing['ca'])->assertOk();
        $this->actingAs($preparing['ca'])->get(route('dispensary.labels', $done['case']))->assertOk();
        $this->selectBranch($preparing['doctor'], $this->branch);
        $this->actingAs($preparing['doctor'])->get(route('dispensary.labels', $done['case']))->assertOk();
    }

    public function test_a_page_past_the_end_falls_back_to_the_last_page(): void
    {
        $f = $this->prepared();

        $this->listAs($f['ca'], ['page' => 9])->assertInertia(fn (Assert $page) => $page->where('list.page', 1)->has('list.rows', 1));
    }

    public function test_done_today_counts_from_branch_local_midnight_only(): void
    {
        $done = $this->prepared();
        $this->completeCase($done);
        $yesterday = now($this->branch->timezone)->startOfDay()->subMinute()->utc();
        DB::table('dispensary_cases')->where('id', $done['case']->id)->update(['completed_at' => $yesterday]);

        $this->listAs($done['ca'], ['tab' => 'done'])->assertInertia(fn (Assert $page) => $page->where('list.counts.done', 0)->has('list.rows', 0));
    }

    public function test_a_search_on_done_finds_cases_from_the_last_90_days_to_record_a_return(): void
    {
        $done = $this->prepared();
        $this->completeCase($done);
        $number = $done['visit']->patient->patient_number;
        DB::table('dispensary_cases')->where('id', $done['case']->id)->update(['completed_at' => now()->subDays(30)]);

        $this->listAs($done['ca'], ['tab' => 'done', 'search' => $number])->assertInertia(fn (Assert $page) => $page->where('list.counts.done', 0)->has('list.rows', 1));
        DB::table('dispensary_cases')->where('id', $done['case']->id)->update(['completed_at' => now()->subDays(91)]);
        $this->listAs($done['ca'], ['tab' => 'done', 'search' => $number])->assertInertia(fn (Assert $page) => $page->has('list.rows', 0));
    }

    public function test_the_stock_adjustment_pop_up_finds_the_patients_case_to_record_a_return(): void
    {
        $done = $this->prepared();
        $this->completeCase($done);
        $number = $done['visit']->patient->patient_number;

        $json = $this->actingAs($done['ca'])->getJson(route('inventory.stock-adjustment', ['patient' => $number]))->assertOk()->json();
        $this->assertTrue($json['can']['recordReturn']);
        $this->assertSame([[$done['case']->public_id, route('dispensary.show', $done['case'])]], array_map(fn (array $c): array => [$c['publicId'], $c['caseUrl']], $json['cases']));
        $this->assertSame([], $this->actingAs($done['ca'])->getJson(route('inventory.stock-adjustment', ['patient' => 'zz-no-such']))->json('cases'));
    }

    public function test_search_finds_by_name_kp_number_and_visit_number(): void
    {
        $f = $this->prepared();
        $patient = $f['visit']->patient;

        foreach ([$patient->patient_number, Str::lower($f['visit']->visit_number), Str::substr($patient->full_name, 0, 6)] as $term) {
            $this->listAs($f['ca'], ['search' => $term])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.search', $term));
        }
        $this->listAs($f['ca'], ['search' => 'zz-no-such-patient'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 0)->where('list.counts.prepare', 1));
    }

    public function test_an_unknown_tab_falls_back_to_to_prepare(): void
    {
        $f = $this->prepared();

        $this->listAs($f['ca'], ['tab' => 'everything'])->assertInertia(fn (Assert $page) => $page->where('list.tab', 'prepare'));
    }

    public function test_the_doctor_sees_the_list_view_only_and_others_are_refused(): void
    {
        $done = $this->prepared();
        $this->completeCase($done);

        $this->listAs($done['doctor'], ['tab' => 'done'])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.canPrintLabels', false)
            ->where('list.rows.0.labelAction', 'view'));

        foreach (['finance_officer', 'panel_officer', 'technical_admin', 'administrator', 'queue_display'] as $role) {
            $this->listAs($this->actor($role))->assertForbidden();
        }
    }

    public function test_only_the_active_branch_is_listed(): void
    {
        $f = $this->prepared();
        $puchong = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', 'PUCHONG')->firstOrFail();
        $elsewhere = $this->actor('ca', $puchong);

        $this->listAs($elsewhere, [], $puchong)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.counts', ['prepare' => 0, 'check' => 0, 'done' => 0])
            ->has('list.rows', 0));
        $this->assertNotNull($f['case']);
    }

    public function test_opening_the_list_writes_nothing(): void
    {
        $f = $this->prepared();
        $before = [AuditLog::query()->count(), DB::table('dispensary_cases')->get()->toArray()];

        foreach (['prepare', 'check', 'done'] as $tab) {
            $this->listAs($f['ca'], ['tab' => $tab])->assertOk();
        }

        $this->assertEquals($before, [AuditLog::query()->count(), DB::table('dispensary_cases')->get()->toArray()]);
    }
}
