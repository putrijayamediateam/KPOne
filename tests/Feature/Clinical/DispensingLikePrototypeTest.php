<?php

namespace Tests\Feature\Clinical;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Organisation\Models\BranchDispensarySetting;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Services\VisitDirectoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DoctorCheckFixtures;

/**
 * Clinic operation (owner, 20 Dec 2026): Dispensing like the prototype. The allergy question on consultation cases
 * (branch switch), the patient facts in the left panel, and who pays each medicine on a Panel visit. Synthetic data only.
 */
class DispensingLikePrototypeTest extends ClinicalTestCase
{
    use DoctorCheckFixtures;

    public function test_the_allergy_question_blocks_complete_only_when_the_branch_switch_is_on(): void
    {
        $f = $this->prepared();
        $branch = $f['visit']->branch;
        $service = app(DispensaryService::class);
        $row = new BranchDispensarySetting;
        $row->forceFill(['organisation_id' => $branch->organisation_id, 'branch_id' => $branch->id, 'doctor_check_required' => false, 'allergy_question_required' => true, 'lock_version' => 1])->save();

        try {
            $service->complete($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $branch->id, 'case_lock_version' => $f['case']->refresh()->lock_version]);
            $this->fail('Complete must ask for the allergy answer first.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('allergy_safety', $e->errors());
        }

        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.allergyQuestion.required', true)->where('dispensary.allergyQuestion.statement', null));

        $service->confirmOtcAllergy($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $branch->id, 'case_lock_version' => $f['case']->refresh()->lock_version, 'allergy_statement' => 'none']);
        $this->assertSame('none', $f['case']->handoffs()->where('status', DispensaryHandoff::STATUS_OPEN)->sole()->otc_allergy_statement);
        $service->complete($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $branch->id, 'case_lock_version' => $f['case']->refresh()->lock_version]);
        $this->assertSame('completed', $f['case']->refresh()->status);
    }

    public function test_without_a_settings_row_the_allergy_question_is_not_required(): void
    {
        $f = $this->prepared();
        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.allergyQuestion.required', false));
        app(DispensaryService::class)->complete($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $f['case']->refresh()->lock_version]);
        $this->assertSame('completed', $f['case']->refresh()->status);
    }

    public function test_the_ca_sees_masked_phone_the_doctors_note_and_the_bill_preview(): void
    {
        $f = $this->prepared();
        DB::table('patients')->where('id', $f['visit']->patient_id)->update(['mobile_phone' => '0123456789']);
        DB::table('clinical_encounters')->where('visit_id', $f['visit']->id)->update(['clinical_note' => 'Synthetic note for the CA']);

        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.facts.doctorNote', 'Synthetic note for the CA')
            ->where('dispensary.facts.phone', fn ($phone) => $phone !== null && ! str_contains((string) $phone, '0123456789'))
            ->has('dispensary.facts.diagnosis')
            ->has('dispensary.bill')
            ->where('dispensary.bill.panelName', null));
    }

    public function test_the_registration_board_dispensing_tab_shows_the_queue_number(): void
    {
        $f = $this->prepared();
        $this->selectBranch($f['ca'], $f['visit']->branch);
        $row = app(VisitDirectoryService::class)->search($f['ca'], ['board_status' => 'dispensary'])['data']->firstWhere('visitNumber', $f['visit']->visit_number);
        $this->assertNotNull($row);
        $this->assertMatchesRegularExpression('/\\AA-\\d+\\z/', (string) $row['queueNumber']);
    }

    public function test_the_billing_page_carries_the_dispense_and_pay_patient_panel(): void
    {
        $f = $this->prepared();
        DB::table('clinical_encounters')->where('visit_id', $f['visit']->id)->update(['clinical_note' => 'Synthetic note for the pay pop-up']);

        $this->actingAs($f['ca'])->get(route('billing.show', $f['visit']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('billing.payFacts.doctorNote', 'Synthetic note for the pay pop-up')
            ->where('billing.payFacts.queueNumber', fn ($n) => is_string($n) && str_starts_with($n, 'A-'))
            ->has('billing.payFacts.allergies')
            ->has('billing.payFacts.doctor'));

        $finance = $this->actor('finance_officer', $f['visit']->branch);
        $this->selectBranch($finance, $f['visit']->branch);
        // Owner (24 Dec 2026): the Finance Officer takes payments, so sees the patient panel too, but not the doctor's note.
        $this->actingAs($finance)->get(route('billing.show', $f['visit']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('billing.payFacts.allergies')
            ->where('billing.payFacts.doctorNote', null)
            ->where('billing.payFacts.diagnosis', null));
    }

    public function test_staff_change_who_pays_on_a_panel_visit_with_a_reason_and_it_is_logged(): void
    {
        $f = $this->prepared();
        $branch = $f['visit']->branch;
        $panel = Panel::factory()->create(['organisation_id' => $branch->organisation_id]);
        DB::table('visits')->where('id', $f['visit']->id)->update(['coverage_type' => 'panel', 'panel_id' => $panel->id, 'coverage_panel_name_snapshot' => $panel->name, 'coverage_member_reference' => 'SYNTH-REF']);
        $service = app(DispensaryService::class);
        $item = fn () => $f['case']->handoffs()->where('status', DispensaryHandoff::STATUS_OPEN)->sole()->items()->sole();
        $input = fn (array $extra) => ['expected_branch_id' => $branch->id, 'case_lock_version' => $f['case']->refresh()->lock_version, 'item_lock_version' => $item()->lock_version, ...$extra];

        // No approved Panel list: KPJaya says the Panel pays, so moving it to the patient needs a reason.
        try {
            $service->setPayer($f['ca'], $f['case']->refresh(), $item(), $input(['payer' => 'patient', 'reason' => '  ']));
            $this->fail('A reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        $service->setPayer($f['ca'], $f['case']->refresh(), $item(), $input(['payer' => 'patient', 'reason' => 'Panel said no']));
        $this->assertSame(['patient', 'Panel said no'], [$item()->payer, $item()->payer_reason]);
        $this->assertTrue(AuditLog::query()->where('event', 'dispensary.item_payer_changed')->exists());

        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.bill.panelName', $panel->name)
            ->where('dispensary.facts.memberReference', 'SYNTH-REF')
            ->where('dispensary.bill.items.'.$item()->public_id.'.payer', 'patient')
            ->where('dispensary.bill.items.'.$item()->public_id.'.systemPayer', 'panel'));

        // Back to KPJaya's answer: nothing is stored.
        $service->setPayer($f['ca'], $f['case']->refresh(), $item(), $input(['payer' => 'panel']));
        $this->assertSame([null, null], [$item()->payer, $item()->payer_reason]);
    }

    public function test_the_pay_pop_up_shows_who_pays_each_line_of_a_panel_visit(): void
    {
        // Clinic operation rebuild (owner, 22 Dec 2026, page 11): the prototype's who-pays chips on the pay pop-up.
        $f = $this->prepared();
        $branch = $f['visit']->branch;
        $panel = Panel::factory()->create(['organisation_id' => $branch->organisation_id]);
        DB::table('visits')->where('id', $f['visit']->id)->update(['coverage_type' => 'panel', 'panel_id' => $panel->id, 'coverage_panel_name_snapshot' => $panel->name, 'coverage_member_reference' => 'SYNTH-REF']);
        $service = app(DispensaryService::class);
        $item = $f['case']->handoffs()->where('status', DispensaryHandoff::STATUS_OPEN)->sole()->items()->sole();
        $service->setPayer($f['ca'], $f['case']->refresh(), $item, ['expected_branch_id' => $branch->id, 'case_lock_version' => $f['case']->refresh()->lock_version, 'item_lock_version' => $item->lock_version, 'payer' => 'patient', 'reason' => 'Panel said no']);
        $service->complete($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $branch->id, 'case_lock_version' => $f['case']->refresh()->lock_version]);

        // No prices in this fixture, so no bill lines: the split itself is checked (lines read it per dispensary item).
        $this->actingAs($f['ca'])->get(route('billing.show', $f['visit']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('billing.payerSplit.overLimitSen', 0)
            ->where('billing.payerSplit.limitSen', null));

        // A Self-pay visit has no split.
        $self = $this->prepared();
        app(DispensaryService::class)->complete($self['ca'], $self['case']->refresh(), ['expected_branch_id' => $self['visit']->branch_id, 'case_lock_version' => $self['case']->refresh()->lock_version]);
        $this->actingAs($self['ca'])->get(route('billing.show', $self['visit']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('billing.payerSplit', null));
    }

    public function test_who_pays_does_not_change_on_a_self_pay_visit(): void
    {
        $f = $this->prepared();
        $item = $f['case']->handoffs()->where('status', DispensaryHandoff::STATUS_OPEN)->sole()->items()->sole();
        $this->expectException(ValidationException::class);
        app(DispensaryService::class)->setPayer($f['ca'], $f['case']->refresh(), $item, ['expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $f['case']->lock_version, 'item_lock_version' => $item->lock_version, 'payer' => 'patient', 'reason' => 'Brand']);
    }
}
