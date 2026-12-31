<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\PatientMergeRequest;
use App\Domain\Patient\Services\PatientMergeDirectoryService;
use App\Domain\Patient\Services\PatientMergeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** A proposed patient merge or unmerge waits for a second person (never the proposer). No document number, so no expand. */
final class PatientMergeSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'patient_merge';
    }

    public function label(): string
    {
        return 'Patient merges to decide';
    }

    public function area(): string
    {
        return 'Patients and clinical';
    }

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function permissions(): array
    {
        return [PatientMergeService::APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'patient-merges.index';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    /** The page's own `canDecide`: proposed, and not proposed by this person. */
    /** @return Builder<PatientMergeRequest> */
    public static function waitingFor(User $actor): Builder
    {
        return PatientMergeRequest::query()->where('organisation_id', $actor->organisation_id)
            ->where('status', PatientMergeRequest::STATUS_PROPOSED)->where('proposed_by_user_id', '<>', $actor->id);
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return self::waitingFor($actor)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = self::waitingFor($actor)->min('proposed_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }

        return array_values(array_map(function (array $r) use ($branch): ApprovalRequest {
            $undo = $r['kind'] === PatientMergeRequest::KIND_UNMERGE;
            $body = ['expected_branch_id' => $branch->id, 'lock_version' => $r['lockVersion']];

            return new ApprovalRequest('merge-'.$r['publicId'], 'Patient merge', $this->area(), (string) $r['keptName'], $undo ? 'Separate two records' : 'Two records into one', null, self::at($r['proposedAt']),
                $undo ? 'Separate two records' : 'Two records into one',
                [['Keep', $r['keptPatientNumber'].', '.$r['keptName']], [$undo ? 'Separate' : 'Merge', $r['mergedPatientNumber'].', '.$r['mergedName']], ['Reason', (string) $r['reason']], ['Asked by', $r['proposedBy'] ?? 'Staff member']],
                ['label' => 'Patient merges', 'href' => $this->href()],
                self::send('Approve', route('patient-merges.approve', $r['publicId'], false), $body, [], null),
                self::send('Reject', route('patient-merges.reject', $r['publicId'], false), $body, [], null));
        }, array_filter(app(PatientMergeDirectoryService::class)->inbox($actor)['open'], fn (array $r): bool => $r['canDecide'])));
    }
}
