<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Clinical\Models\PrescribingPhrase;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * SUG-3 (owner, 31 Dec 2026): wording a doctor types in "Others" on a medicine order is kept for every doctor at once,
 * without a review, the way a new Visit reason is. Any doctor may delete such a wording from the list (it is archived, never erased); the clinic's own
 * approved phrases are changed only in Settings. Orders keep their own text either way.
 */
final class DoctorPhraseService
{
    /** Precaution has no "Others", so it is not remembered. */
    public const KINDS = ['dosage', 'frequency', 'duration', 'instruction', 'route'];

    public function __construct(private CurrentClinicalCareService $currentCare, private AuditRecorder $audit) {}

    /** @param array{expected_branch_id: int|string, phrases: list<array{kind: string, text: string}>} $data */
    public function remember(User $actor, Visit $visit, array $data): void
    {
        $branch = $this->currentCare->activeBranch($actor, $visit, $data);
        DB::transaction(function () use ($actor, $visit, $branch, $data): void {
            $actor = $this->doctor($actor, $visit, $branch);
            // One order for every writer, so two doctors saving the same words cannot deadlock.
            foreach (collect($data['phrases'])->sortBy(fn (array $row): string => $row['kind'].Str::lower($row['text'])) as $row) {
                $text = Str::squish($row['text']);
                $normalized = Str::lower($text);
                $known = PrescribingPhrase::query()->where('organisation_id', $actor->organisation_id)->where('kind', $row['kind'])
                    ->where(fn ($q) => $q->where('normalized_en', $normalized)->orWhereRaw('LOWER(label_ms) = ?', [$normalized]))->exists();
                // A deleted wording stays deleted (Settings can restore it); a race with the same words adds one row.
                if ($text === '' || $known || PrescribingPhrase::query()->insertOrIgnore([
                    'organisation_id' => $actor->organisation_id, 'kind' => $row['kind'], 'label_en' => $text, 'label_ms' => $text, 'normalized_en' => $normalized,
                    'is_active' => true, 'source' => PrescribingPhrase::SOURCE_DOCTOR, 'status' => 'draft', 'lock_version' => 1,
                    'created_by_user_id' => $actor->id, 'created_at' => now()->utc(), 'updated_at' => now()->utc(),
                ]) === 0) {
                    continue;
                }
                $phrase = PrescribingPhrase::query()->where('organisation_id', $actor->organisation_id)->where('kind', $row['kind'])->where('normalized_en', $normalized)->sole();
                $this->audit->record('prescribing_phrase.added_by_doctor', $phrase, ['lock_version' => 1, 'kind' => $phrase->kind], $actor, $branch);
            }
        }, 3);
    }

    /** @param array{expected_branch_id: int|string} $data */
    public function archive(User $actor, Visit $visit, int $id, array $data): void
    {
        $branch = $this->currentCare->activeBranch($actor, $visit, $data);
        DB::transaction(function () use ($actor, $visit, $branch, $id): void {
            $actor = $this->doctor($actor, $visit, $branch);
            $phrase = PrescribingPhrase::query()->whereKey($id)->where('organisation_id', $actor->organisation_id)
                ->where('source', PrescribingPhrase::SOURCE_DOCTOR)->lockForUpdate()->firstOrFail();
            if (! $phrase->is_active) {
                return;
            }
            $phrase->forceFill(['is_active' => false, 'lock_version' => $phrase->lock_version + 1])->save();
            $this->audit->record('prescribing_phrase.archived', $phrase, ['lock_version' => $phrase->lock_version, 'kind' => $phrase->kind], $actor, $branch);
        }, 3);
    }

    /** The attending doctor of this open consultation, with the right to write its Treatment Plan. */
    private function doctor(User $actor, Visit $visit, Branch $branch): User
    {
        $care = $this->currentCare->lock($actor, $visit, $branch, 'treatment_plans.view.own');
        Gate::forUser($care->actor)->authorize('updateTreatmentPlan', $care->encounter);

        return $care->actor;
    }
}
