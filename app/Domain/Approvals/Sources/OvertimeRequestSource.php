<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\HR\Approvals\HrWaiting;
use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Services\OvertimePageService;
use App\Domain\HR\Attendance\Services\OvertimeService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * APPR-1d: An overtime request waits for an approver who is neither the person nor the requester. Counted from {@see HrWaiting::overtime()}, the rule the
 * page's own count uses. No document number, so no expand.
 */
final class OvertimeRequestSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'hr_overtime';
    }

    public function label(): string
    {
        return 'Overtime requests';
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
        return [ClockPermissions::OVERTIME_APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.attendance.index';
    }

    public function routeParameters(): array
    {
        return ['tab' => 'overtime'];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return HrWaiting::overtime($actor)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = HrWaiting::overtime($actor)->min('created_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = array_filter(app(OvertimePageService::class)->overtimeTab($actor, [])['pending'], fn (array $r): bool => $r['canDecide']);

        return array_values(array_map(function (array $r): ApprovalRequest {
            $body = ['expected_lock_version' => $r['lockVersion']];
            $locked = $r['lockedMonth'] ?? null;

            return new ApprovalRequest('overtime-'.$r['publicId'], 'Overtime', 'HR', $r['person'], $r['requestedLabel'].', '.$r['dayLabel'], $r['branch'] ?: null, self::at($r['sentAt']),
                $r['requestedLabel'], array_values(array_filter([
                    ['Date', $r['dayLabel']], ['Day', $r['dayTypeLabel']], ['Reason', $r['reason']], $r['note'] ? ['Note', $r['note']] : null,
                ])), ['label' => 'Attendance', 'href' => $this->href()],
                self::send('Approve', route('hr.attendance.overtime.decide', [$r['publicId'], 'approve'], false), $body),
                self::send('Reject', route('hr.attendance.overtime.decide', [$r['publicId'], 'reject'], false), $body, [self::choice(OvertimeService::REJECT_REASONS)]),
                $locked === null ? [] : ["{$locked}'s payroll is locked, add it on an adjustment run"], $locked === null);
        }, $rows));
    }
}
