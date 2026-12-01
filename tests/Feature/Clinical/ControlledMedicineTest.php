<?php

namespace Tests\Feature\Clinical;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Dispensary\Labels\DrugLabelLayout;
use App\Domain\Clinical\Dispensary\Labels\DrugLabelService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Clinical\Services\MedicineAdministrationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\OtcDispensaryFixtures;

/**
 * DSP-3 (owner decision 2026-11-05): catalogue editors (medicines.manage.organisation) mark a medicine
 * as controlled; the drug label prints "Ubat Terkawal / Controlled Medicine"; every change is audited.
 * Synthetic data only.
 */
class ControlledMedicineTest extends VisitTestCase
{
    use OtcDispensaryFixtures;

    public function test_only_existing_catalogue_editors_can_set_the_flag_and_no_permission_is_added(): void
    {
        $holders = collect(PermissionCatalogue::roles())->filter(fn (array $permissions): bool => in_array('medicines.manage.organisation', $permissions, true))->keys()->sort()->values()->all();
        $this->assertSame(['administrator', 'director'], $holders);
        $this->assertNotContains('medicines.controlled.manage.organisation', PermissionCatalogue::all());

        $f = $this->fixture();
        // Roles review (owner, 30 Nov 2026): the CA Supervisor is no longer a catalogue editor.
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'finance_officer', 'technical_admin'] as $role) {
            try {
                app(MedicineAdministrationService::class)->setControlled($this->actor($role), $f['medicine'], true, false);
                $this->fail($role.' must not set the controlled flag.');
            } catch (AuthorizationException) {
            }
        }
        $this->assertFalse($f['medicine']->refresh()->is_controlled);
        $this->assertSame(0, AuditLog::query()->where('event', 'medicine_catalogue.controlled_changed')->count());
    }

    public function test_an_administrator_marks_and_unmarks_and_each_change_is_audited_without_text(): void
    {
        $f = $this->fixture();
        $editor = $this->actor('administrator');
        $service = app(MedicineAdministrationService::class);

        $service->setControlled($editor, $f['medicine'], true, false);
        $this->assertTrue($f['medicine']->refresh()->is_controlled);
        $service->setControlled($editor, $f['medicine'], true, false);
        $this->assertSame(1, AuditLog::query()->where('event', 'medicine_catalogue.controlled_changed')->count(), 'repeating the same change is a no-op');
        $service->setControlled($editor, $f['medicine'], false, true);
        $this->assertFalse($f['medicine']->refresh()->is_controlled);

        $audits = AuditLog::query()->where('event', 'medicine_catalogue.controlled_changed')->orderBy('id')->get();
        $this->assertSame([true, false], $audits->map(fn (AuditLog $audit): bool => $audit->metadata['is_controlled'])->all());
        $this->assertSame(['medicine_public_id', 'changed_fields', 'is_controlled'], array_keys($audits[0]->metadata));
        $this->assertSame(['is_controlled'], $audits[0]->metadata['changed_fields']);
        $this->assertSame($editor->id, $audits[0]->actor_user_id);
        $this->assertStringNotContainsStringIgnoringCase('synthetic', json_encode($audits[0]->metadata, JSON_THROW_ON_ERROR));
    }

    public function test_a_change_made_meanwhile_is_refused_instead_of_reversed(): void
    {
        $f = $this->fixture();
        $editor = $this->actor('administrator');
        app(MedicineAdministrationService::class)->setControlled($editor, $f['medicine'], true, false);

        // A second editor still looking at the unmarked state asks to "unmark" something they saw as unmarked.
        $this->expectException(ValidationException::class);
        app(MedicineAdministrationService::class)->setControlled($this->actor('director'), $f['medicine'], false, false);
    }

    public function test_the_catalogue_route_sets_the_flag_and_the_list_shows_it(): void
    {
        $f = $this->fixture();
        $director = $this->actor('director');
        $this->actingAs($director);

        $this->post(route('medicines.controlled', $f['medicine']), ['is_controlled' => true, 'expected_is_controlled' => false])->assertRedirect(route('medicines.index'));
        $this->post(route('medicines.controlled', $f['medicine']), ['is_controlled' => false, 'expected_is_controlled' => false])
            ->assertRedirect(route('medicines.index'))->assertSessionHasErrors('is_controlled');
        $this->assertTrue($f['medicine']->refresh()->is_controlled);
        $this->get(route('medicines.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Medicine/Index')->where('medicines.data.0.isControlled', true)
            ->where('counts.controlled', 1)->where('counts.all', 1)->where('counts.active', 1)->where('counts.inactive', 0));
        // The strip counts the whole catalogue, whatever the search filters out.
        $this->get(route('medicines.index', ['search' => 'no such medicine']))->assertInertia(fn (Assert $page) => $page->has('medicines.data', 0)->where('counts.all', 1)->where('counts.controlled', 1));

        $this->actingAs($f['ca']);
        $this->post(route('medicines.controlled', $f['medicine']), ['is_controlled' => false, 'expected_is_controlled' => true])->assertForbidden();
        $this->assertTrue($f['medicine']->refresh()->is_controlled);
    }

    public function test_the_label_prints_the_marker_below_the_border_only_for_a_controlled_medicine(): void
    {
        // DSP-10 (owner decisions 2026-11-06, approved test change): the marker moves from a bold row under the medicine
        // name to its own line below the label border, in the owner's sample wording.
        $f = $this->fixture();
        $case = $this->open($f);
        app(DispensaryService::class)->addItem($f['ca'], $case, $this->addPayload($f, $case));
        $this->confirmAllergy($f, $case);
        $service = app(DrugLabelService::class);

        $plain = $service->preview($f['ca'], $case->refresh());
        $this->assertNull($plain['items'][0]['controlled']);
        $this->assertSame([], array_values(array_filter($plain['items'][0]['lines'], fn (string $line): bool => str_contains($line, 'Terkawal'))));

        app(MedicineAdministrationService::class)->setControlled($this->actor('administrator'), $f['medicine'], true, false);
        $this->selectBranch($f['ca'], $f['visit']->branch);
        $marked = $service->preview($f['ca'], $case->refresh());
        $this->assertSame('Ubat Terkawal/Controlled Medicine', DrugLabelLayout::CONTROLLED_MARKER);
        $this->assertSame(DrugLabelLayout::CONTROLLED_MARKER, $marked['items'][0]['controlled']);
        $this->assertSame($plain['items'][0]['lines'], $marked['items'][0]['lines'], 'the marker takes no row inside the border');
        $this->assertNotSame($plain['token'], $marked['token'], 'an open preview is retired when the flag changes');
        $this->assertSame(array_keys($plain['items'][0]), array_keys($marked['items'][0]), 'the label payload shape is unchanged');
    }
}
