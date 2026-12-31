<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\PrescribingPhrase;
use App\Domain\Clinical\Services\PrescribingPhraseSettingsService;
use App\Domain\Clinical\Services\TreatmentPlanService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** SUG-2: the clinic's approved prescribing phrases offered in the doctor's medicine pop-up. */
class ClinicPhrasesInTreatmentPlanTest extends ClinicalTestCase
{
    private function phrase(User $doctor, string $kind, string $en, string $ms, string $status = 'approved', bool $active = true): PrescribingPhrase
    {
        $phrase = new PrescribingPhrase;
        $phrase->forceFill(['organisation_id' => $doctor->organisation_id, 'kind' => $kind, 'label_en' => $en, 'label_ms' => $ms,
            'normalized_en' => mb_strtolower($en), 'is_active' => $active, 'source' => 'clinic', 'status' => $status, 'lock_version' => 1,
            'created_by_user_id' => $this->actor('director')->id,
            'approved_by_user_id' => $status === 'approved' ? $doctor->id : null, 'approved_at' => $status === 'approved' ? now()->utc() : null])->save();

        return $phrase;
    }

    private function url(Visit $visit, ?int $branch = null): string
    {
        return route('encounters.treatment-plan.phrases', ['visit' => $visit, 'expected_branch_id' => $branch ?? $visit->branch_id]);
    }

    public function test_only_active_and_approved_phrases_are_offered_and_nothing_is_written(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $encounter = $this->startEncounter($doctor, $visit, $queue);
        $food = $this->phrase($doctor, 'instruction', 'After food', 'Selepas makan');
        $this->phrase($doctor, 'instruction', 'Draft wording', 'Ayat draf', 'draft');
        $this->phrase($doctor, 'instruction', 'Archived wording', 'Ayat arkib', 'approved', false);
        $night = $this->phrase($doctor, 'frequency', 'At night', 'Pada waktu malam');
        $this->selectBranch($doctor);
        $version = $encounter->refresh()->lock_version;
        $audits = DB::table('audit_logs')->count();

        $this->getJson($this->url($visit))->assertOk()->assertExactJson(['data' => [
            ['id' => $food->id, 'kind' => 'instruction', 'en' => 'After food', 'ms' => 'Selepas makan', 'typed' => false],
            ['id' => $night->id, 'kind' => 'frequency', 'en' => 'At night', 'ms' => 'Pada waktu malam', 'typed' => false],
        ]]);

        $this->assertSame($version, $encounter->refresh()->lock_version);
        $this->assertSame($audits, DB::table('audit_logs')->count());
        $this->assertDatabaseCount('treatment_plan_medicine_orders', 0);
    }

    public function test_only_the_attending_doctor_in_the_active_branch_can_read_them(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->phrase($doctor, 'instruction', 'After food', 'Selepas makan');

        foreach (['director', 'administrator', 'ca', 'technical_admin'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->getJson($this->url($visit))->assertForbidden();
        }

        $this->selectBranch($this->doctor());
        $this->assertContains($this->getJson($this->url($visit))->status(), [403, 404]);
        $this->selectBranch($doctor);
        $this->getJson($this->url($visit, 999))->assertUnprocessable()->assertJsonValidationErrors('expected_branch_id');
        $this->getJson($this->url($visit))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_what_a_doctor_types_is_offered_to_every_doctor_at_once_and_can_be_deleted(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $approved = $this->phrase($doctor, 'instruction', 'After food', 'Selepas makan');
        $this->selectBranch($doctor);
        $body = ['expected_branch_id' => $visit->branch_id, 'phrases' => [
            ['kind' => 'dosage', 'text' => ' 1.5  tablet '], ['kind' => 'route', 'text' => 'Under the tongue'], ['kind' => 'instruction', 'text' => 'selepas makan'],
        ]];
        $url = route('encounters.treatment-plan.phrases.remember', $visit);

        $this->plan($doctor, $visit);
        $this->postJson($url, $body)->assertOk()->assertJsonCount(3, 'data');
        $this->postJson($url, $body)->assertOk()->assertJsonCount(3, 'data');
        $typed = PrescribingPhrase::query()->where('kind', 'dosage')->sole();
        $this->assertSame(['1.5 tablet', '1.5 tablet', 'doctor', 'draft', $doctor->id], [$typed->label_en, $typed->label_ms, $typed->source, $typed->status, $typed->created_by_user_id]);
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'prescribing_phrase.added_by_doctor')->count());
        $this->assertStringNotContainsString('tablet', (string) DB::table('audit_logs')->where('event', 'prescribing_phrase.added_by_doctor')->get()->toJson());

        foreach ([['kind' => 'precaution', 'text' => 'x'], ['kind' => 'dosage', 'text' => str_repeat('a', 61)], ['kind' => 'dosage', 'text' => "a\u{200B}b"]] as $bad) {
            $this->postJson($url, [...$body, 'phrases' => [$bad]])->assertUnprocessable();
        }

        // Another doctor sees it in their own consultation, and nobody is asked to review it.
        [$other, , $otherVisit, $otherQueue] = $this->servingFixture();
        $this->startEncounter($other, $otherVisit, $otherQueue);
        $this->selectBranch($other);
        $this->getJson($this->url($otherVisit))->assertOk()->assertJsonFragment(['id' => $typed->id, 'kind' => 'dosage', 'en' => '1.5 tablet', 'ms' => '1.5 tablet', 'typed' => true]);
        $this->assertSame(0, app(PrescribingPhraseSettingsService::class)->reviewDrafts($other)['total']);

        // Any doctor may delete typed words; the clinic's own approved phrase only in Settings. Typing it again does not bring it back.
        $this->plan($other, $otherVisit);
        $delete = fn (int $id) => $this->patchJson(route('encounters.treatment-plan.phrases.archive', [$otherVisit, $id]), ['expected_branch_id' => $otherVisit->branch_id]);
        $delete($approved->id)->assertNotFound();
        $delete($typed->id)->assertOk()->assertJsonMissing(['id' => $typed->id]);
        $delete($typed->id)->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'prescribing_phrase.archived')->count());
        $this->selectBranch($doctor);
        $this->postJson($url, $body)->assertOk()->assertJsonMissing(['id' => $typed->id]);

        foreach (['director', 'administrator', 'ca'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->postJson($url, $body)->assertForbidden();
        }
    }

    public function test_a_typed_phrase_changed_in_settings_waits_for_a_doctor_like_any_clinic_phrase(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $this->plan($doctor, $visit);
        $this->selectBranch($doctor);
        $this->postJson(route('encounters.treatment-plan.phrases.remember', $visit), ['expected_branch_id' => $visit->branch_id, 'phrases' => [['kind' => 'route', 'text' => 'Rectal']]])->assertOk();
        $phrase = PrescribingPhrase::query()->sole();
        $settings = app(PrescribingPhraseSettingsService::class);
        $this->selectBranch($admin = $this->actor('administrator'));
        $this->get(route('prescribing-phrases.index', ['kind' => 'route']))->assertOk()->assertInertia(fn ($page) => $page->where('phrases.0.status', 'doctor')->etc());
        $settings->update($admin, $phrase->id, ['expected_branch_id' => $visit->branch_id, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, 'label_en' => 'Rectal', 'label_ms' => 'Melalui dubur'], true);

        $this->selectBranch($doctor);
        $this->getJson($this->url($visit))->assertOk()->assertExactJson(['data' => []]);
        $this->assertSame(1, $settings->reviewDrafts($doctor)['total']);
    }

    private function plan(User $doctor, Visit $visit): void
    {
        $service = new ClinicalServiceCatalogueItem;
        $service->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $doctor->organisation_id, 'code' => 'SYN-SVC-'.Str::upper(Str::random(8)),
            'display_name' => 'Synthetic clinical service', 'order_unit' => 'service', 'is_active' => true, 'created_by_user_id' => $doctor->id, 'updated_by_user_id' => $doctor->id])->save();
        app(TreatmentPlanService::class)->save($doctor, $visit, ['expected_branch_id' => $visit->branch_id, 'lock_version' => null, 'medicines' => [],
            'services' => [['public_id' => null, 'catalogue_public_id' => $service->public_id, 'quantity_ordered' => '1', 'clinical_instruction' => null]]]);
    }
}
