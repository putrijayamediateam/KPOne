<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Models\PrescribingPhrase;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
            ['id' => $food->id, 'kind' => 'instruction', 'en' => 'After food', 'ms' => 'Selepas makan'],
            ['id' => $night->id, 'kind' => 'frequency', 'en' => 'At night', 'ms' => 'Pada waktu malam'],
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
}
