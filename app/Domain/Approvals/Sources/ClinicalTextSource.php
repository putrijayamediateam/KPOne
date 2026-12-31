<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Clinical\Models\PrescribingPhrase;
use App\Domain\Clinical\Suggestions\SuggestionPermissions;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A diagnosis or phrase offered on the Consultation page waits for a doctor who did not write it. */
final class ClinicalTextSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'clinical_text';
    }

    public function label(): string
    {
        return 'Clinical suggestions to approve';
    }

    public function area(): string
    {
        return 'Patients and clinical';
    }

    public function permissions(): array
    {
        return [SuggestionPermissions::APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'suggestion-review.index';
    }

    protected function since(): string
    {
        return 'd.since';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        $part = fn (string $table): Builder => DB::table($table)->where('organisation_id', $actor->organisation_id)->where('status', 'draft')->where('is_active', true)
            ->whereRaw('coalesce(created_by_user_id, 0) <> ? and coalesce(edited_by_user_id, 0) <> ?', [$actor->id, $actor->id])
            ->selectRaw('id, lock_version, edited_by_user_id is not null as changed, coalesce(edited_by_user_id, created_by_user_id) as by_user_id, coalesce(edited_at, created_at) as since');

        return DB::query()->fromSub($part('diagnosis_presets')->selectRaw("'diagnosis' as kind, name as label, icd10_code as extra")->unionAll($part('prescribing_phrases')->where('source', '<>', PrescribingPhrase::SOURCE_DOCTOR)->selectRaw('kind, label_en as label, label_ms as extra')), 'd');
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->orderBy('d.since')->orderBy('d.id')->get();
        $name = self::people($actor, $rows->pluck('by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name): ApprovalRequest {
            $diagnosis = $r->kind === 'diagnosis';
            $kind = $diagnosis ? 'Diagnosis' : (PrescribingPhrase::KINDS[$r->kind] ?? 'Phrase');
            $url = $diagnosis ? route('suggestion-review.decide', $r->id, false) : route('suggestion-review.decide-phrase', $r->id, false);

            return new ApprovalRequest(($diagnosis ? 'diagnosis-' : 'phrase-').$r->id, 'Clinical text', $this->area(), (string) $r->label, ($r->changed ? 'Changed ' : 'New ').lcfirst($kind), null, self::at($r->since), (string) $r->label,
                array_values(array_filter([['Used for', $kind], ['Text', (string) $r->label], $r->extra ? [$diagnosis ? 'ICD-10 code' : 'Malay', (string) $r->extra] : null, [$r->changed ? 'Changed by' : 'Prepared by', $name($r->by_user_id)]])),
                ['label' => 'Clinical suggestions', 'href' => $this->href()],
                self::send('Approve', $url, ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->lock_version, 'decision' => 'approve'], [], 'idempotency_key', 'patch'), null);
        })->all());
    }
}
