<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\HR\Approvals\HrWaiting;
use App\Domain\HR\Leave\LeavePermissions;
use App\Domain\HR\Leave\Services\LeavePageService;
use App\Domain\HR\Leave\Services\LeaveRequestService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * APPR-1d: A leave request waits for an approver who is not the applicant. Counted from {@see HrWaiting::leave()}, the rule the
 * page's own count uses. No document number, so no expand.
 */
final class LeaveRequestSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'hr_leave';
    }

    public function label(): string
    {
        return 'Leave requests';
    }

    public function area(): string
    {
        return 'HR';
    }

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function permissions(): array
    {
        return [LeavePermissions::APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.leave.index';
    }

    public function routeParameters(): array
    {
        return ['tab' => 'approvals'];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return HrWaiting::leave($actor)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = HrWaiting::leave($actor)->min('created_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = app(LeavePageService::class)->page($actor, ['tab' => 'approvals'])['approvals']['pending'] ?? [];

        return array_values(array_map(function (array $r): ApprovalRequest {
            $day = collect((array) $r['rosterOn'])->where('rostered', '>', 0)->sortBy('rostered')->first();
            $locked = $r['lockedMonth'];
            $body = ['expected_lock_version' => $r['lockVersion']];
            $checks = array_values(array_map(fn (string $w): string => Str::before($w, '. '), $r['warnings']));
            if ($locked !== null) {
                $checks[] = "{$locked}'s payroll is locked, add it on an adjustment run";
            }

            return new ApprovalRequest('leave-'.$r['publicId'], 'Leave', 'HR', $r['person'], $r['type'].', '.$r['dates'], $r['rosterBranch'] ?: null, self::at($r['sentAt']),
                $r['dates'], array_values(array_filter([
                    ['Leave', $r['type']], ['Days', $r['days']],
                    $r['leftAfter'] === null ? null : ['Left after this', $r['leftAfter']],
                    ['Reason', $r['reason'] ?: 'None given'],
                    $r['evidenceReference'] ? ['Evidence reference', $r['evidenceReference']] : null,
                    $day === null ? null : ['Others on shift', "{$day['rostered']} on {$day['label']}".($day['onLeave'] > 0 ? ", {$day['onLeave']} on leave" : '')],
                ])), ['label' => 'Leave', 'href' => $this->href()],
                self::send('Approve', route('hr.leave.requests.approve', $r['publicId'], false), $body, $r['evidenceNeeded']
                    ? [['name' => 'evidence_seen', 'label' => 'Evidence seen', 'type' => 'check', 'required' => true]] : []),
                self::send('Reject', route('hr.leave.requests.reject', $r['publicId'], false), $body, [self::choice(LeaveRequestService::REJECT_REASONS)]),
                $checks, ! $r['evidenceNeeded'] && $locked === null);
        }, $rows));
    }
}
