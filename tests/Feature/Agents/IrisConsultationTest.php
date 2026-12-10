<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Chat\ChatModel;
use App\Domain\Agents\Chat\ChatProviderFailed;
use App\Domain\Agents\Consultation\ConsultationHelper;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Clinical\ClinicalTestCase;
use Tests\Support\FakeChatModel;

/**
 * Iris slice 2, the consultation helper (docs/agents/AI-CONSULTATION-DESIGN.md, owner approval 8 Dec 2026). Synthetic data only.
 */
class IrisConsultationTest extends ClinicalTestCase
{
    private const NOTE = 'Ali bin Ahmad, IC 900101-14-5678, phone 012-345 6789, email ali@example.test. Fever for 3 days, sore throat, no cough. Seen by Dr Hakimi.';

    private FakeChatModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        config(['agents.chat_enabled' => true]);
    }

    private function bindModel(array $script): FakeChatModel
    {
        $this->model = new FakeChatModel($script);
        $this->app->instance(ChatModel::class, $this->model);

        return $this->model;
    }

    /** @return array{0: User, 1: Visit} */
    private function fixture(): array
    {
        $doctor = $this->doctor();
        $doctor->forceFill(['name' => 'Dr Hakimi Synthetic'])->save();
        [$doctor, , $visit, $queue] = $this->servingFixture($doctor);
        $this->startEncounter($doctor, $visit, $queue);
        $visit->patient->forceFill(['full_name' => 'Ali bin Ahmad Synthetic', 'sex' => 'male', 'date_of_birth' => now()->subYears(30)->toDateString()])->save();
        foreach (['Paracetamol 500mg Tablet' => 'paracetamol', 'Amoxicillin 250mg Capsule' => 'amoxicillin'] as $name => $generic) {
            (new MedicineCatalogueItem)->forceFill([
                'public_id' => (string) Str::uuid(), 'organisation_id' => $doctor->organisation_id, 'code' => 'SYN-'.Str::upper(Str::random(6)),
                'display_name' => $name, 'generic_name' => $generic, 'strength_text' => null, 'dosage_form' => null, 'order_unit' => 'tablet',
                'authorisation_class' => MedicineCatalogueItem::AUTHORISATION_DOCTOR_REQUIRED, 'is_active' => true,
                'default_frequency' => 'TDS', 'created_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id,
            ])->save();
        }
        $profile = PatientAllergyProfile::factory()->create(['patient_id' => $visit->patient_id, 'status' => PatientAllergyProfile::STATUS_HAS_ALLERGIES, 'reviewed_at' => now()->utc(), 'reviewed_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id]);
        PatientAllergyRecord::factory()->create(['patient_allergy_profile_id' => $profile->id, 'allergen_text' => 'Amoxicillin rash', 'recorded_by_user_id' => $doctor->id]);
        $this->selectBranch($doctor, $visit->branch);

        return [$doctor, $visit->refresh()];
    }

    private function ask(Visit $visit, string $note = self::NOTE, string $key = 'iris-key-0001')
    {
        return $this->postJson(route('encounters.iris-suggestions', $visit), ['expected_branch_id' => $visit->branch_id, 'note' => $note, 'key' => $key]);
    }

    /** @return array<string, mixed> row counts and lock versions of the clinical tables */
    private function clinicalState(Visit $visit): array
    {
        $tables = ['clinical_encounters', 'encounter_diagnoses', 'encounter_vital_observations', 'treatment_plans', 'treatment_plan_medicine_orders', 'patient_allergy_records', 'patient_allergy_profiles'];

        return [
            ...array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables)),
            'encounter' => DB::table('clinical_encounters')->where('visit_id', $visit->id)->first(['clinical_note', 'lock_version']),
            'visit' => DB::table('visits')->where('id', $visit->id)->value('lock_version'),
        ];
    }

    public function test_the_note_is_masked_and_only_catalogue_medicines_come_back_with_allergies_marked(): void
    {
        [, $visit] = $this->fixture();
        $before = $this->clinicalState($visit);
        $this->bindModel([FakeChatModel::text('Here you go: {"diagnoses": ["Acute pharyngitis", "Viral fever", "acute pharyngitis", "<b>Tonsillitis</b>", "Fourth one"], "medicines": ["Paracetamol", "Amoxicillin", "Unobtainium 5mg"], "missing": ["blood_pressure", "made_up"]}')]);

        $response = $this->ask($visit)->assertOk();

        $this->assertSame(['Acute pharyngitis', 'Viral fever', 'Tonsillitis'], $response->json('data.diagnoses'));
        $this->assertSame(['Amoxicillin 250mg Capsule', 'Paracetamol 500mg Tablet'], collect($response->json('data.medicines'))->pluck('item.displayName')->sort()->values()->all());
        $byName = collect($response->json('data.medicines'))->keyBy('item.displayName');
        $this->assertNull($byName['Paracetamol 500mg Tablet']['allergen']);
        $this->assertSame('Amoxicillin rash', $byName['Amoxicillin 250mg Capsule']['allergen']);
        $this->assertSame('TDS', $byName['Paracetamol 500mg Tablet']['item']['defaultFrequency'], 'the catalogue default, never a dose from Iris');
        $this->assertSame(['No blood pressure in the note'], $response->json('data.missing'));

        $call = $this->model->calls[0];
        $this->assertSame([], $call['tools']);
        $sent = $call['turns'][0]['content'];
        foreach (['Ali', 'Ahmad', 'Hakimi', '900101', '5678', '012-345', 'example.test', $visit->visit_number, $visit->patient->patient_number] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $sent);
        }
        foreach (['[name]', '[number]', '[email]', 'adult, male', 'Amoxicillin rash', 'sore throat'] as $kept) {
            $this->assertStringContainsString($kept, $sent);
        }

        $audit = AuditLog::query()->where('event', 'ai_chat.consultation_suggestions')->sole();
        $this->assertSame('ok', $audit->metadata['outcome']);
        $this->assertSame([3, 2, 1, 1, 1], [$audit->metadata['diagnoses'], $audit->metadata['medicines'], $audit->metadata['medicines_not_in_catalogue'], $audit->metadata['allergy_flagged'], $audit->metadata['missing']]);
        $stored = json_encode($audit->metadata);
        foreach (['pharyngitis', 'Paracetamol', 'Fever', 'throat', 'Ali'] as $text) {
            $this->assertStringNotContainsStringIgnoringCase($text, $stored);
        }
        $this->assertEquals($before, $this->clinicalState($visit), 'Iris never changes clinical records');
    }

    public function test_the_page_offers_ask_iris_only_to_the_attending_doctor_while_iris_is_on(): void
    {
        [$doctor, $visit] = $this->fixture();
        $this->get(route('encounters.show', $visit))->assertInertia(fn (Assert $page) => $page->where('clinical.encounter.canAskIris', true));

        config(['agents.chat_enabled' => false]);
        $this->get(route('encounters.show', $visit))->assertInertia(fn (Assert $page) => $page->where('clinical.encounter.canAskIris', false));
        $this->bindModel([]);
        $this->ask($visit)->assertNotFound()->assertJsonPath('code', 'off');
        $this->assertSame([], $this->model->calls);

        config(['agents.chat_enabled' => true]);
        $doctor->revokePermissionTo('ai_chat.use.own');
        $doctor->roles()->sole()->revokePermissionTo('ai_chat.use.own');
        $this->ask($visit)->assertForbidden();
        $this->assertSame([], $this->model->calls);
    }

    public function test_another_doctor_and_the_director_are_refused_and_nothing_is_sent(): void
    {
        [, $visit] = $this->fixture();
        $this->bindModel([]);
        $other = $this->doctor();
        $this->selectBranch($other, $visit->branch);
        $this->assertContains($this->ask($visit)->status(), [403, 404]);
        $director = $this->actor('director');
        $this->selectBranch($director, $visit->branch);
        $this->assertContains($this->ask($visit)->status(), [403, 404]);
        $this->assertSame([], $this->model->calls);
    }

    public function test_a_broken_answer_and_an_unreachable_model_change_nothing_and_say_so(): void
    {
        [, $visit] = $this->fixture();
        $before = $this->clinicalState($visit);
        $this->bindModel([FakeChatModel::text('Probably a sore throat.'), new ChatProviderFailed('Connection refused', true)]);

        $this->ask($visit)->assertStatus(502)->assertJsonPath('message', 'Iris could not read this note. Nothing was changed.');
        $this->ask($visit, key: 'iris-key-0002')->assertStatus(503)->assertJsonPath('message', 'Iris is not available right now. Nothing was changed.');

        $this->assertSame(['unreadable', 'unavailable'], AuditLog::query()->where('event', 'ai_chat.consultation_suggestions')->orderBy('id')->get()->map(fn (AuditLog $row) => $row->metadata['outcome'])->all());
        $this->assertEquals($before, $this->clinicalState($visit));
    }

    public function test_a_reading_already_in_the_vitals_boxes_is_never_reported_missing(): void
    {
        [$doctor, $visit] = $this->fixture();
        $encounter = DB::table('clinical_encounters')->where('visit_id', $visit->id)->first();
        DB::table('encounter_vital_observations')->insert([
            'organisation_id' => $encounter->organisation_id, 'branch_id' => $encounter->branch_id, 'clinical_encounter_id' => $encounter->id,
            'systolic_bp' => 121, 'diastolic_bp' => 79, 'recorded_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->bindModel([FakeChatModel::text('{"diagnoses": [], "medicines": [], "missing": ["blood_pressure", "weight"]}')]);

        $this->ask($visit)->assertOk()->assertJsonPath('data.missing', ['No weight in the note']);
        $this->assertStringContainsString('blood pressure 121/79 mmHg', $this->model->calls[0]['turns'][0]['content']);
    }

    public function test_masking_removes_every_name_word_and_number_but_keeps_name_links_and_clinical_words(): void
    {
        $masked = ConsultationHelper::mask('Siti Aminah binti Yusof, 0123456789, KPP-000001: siti has fever. Dr. Lim reviewed.', ['Siti Aminah binti Yusof', 'Dr. Lim Wei'], ['KPP-000001']);

        $this->assertSame('[name] [name] binti [name], [number], [number]: [name] has fever. Dr. [name] reviewed.', $masked);
        $this->assertNull(ConsultationHelper::parse('no json here'));
        $this->assertNull(ConsultationHelper::parse('{"diagnoses": "flu"}'));
        $this->assertSame(['diagnoses' => ['Flu'], 'medicines' => [], 'missing' => []], ConsultationHelper::parse('{"diagnoses": ["Flu"]}'));
    }
}
