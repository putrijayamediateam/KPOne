<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\HR\Approvals\HrWaiting;
use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Services\AttendancePageService;
use App\Domain\HR\Attendance\Services\CorrectionService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * APPR-1d: An attendance correction waits for a reviewer who is neither the person nor the proposer. Counted from {@see HrWaiting::corrections()}, the rule the
 * page's own count uses. No document number, so no expand.
 */
final class AttendanceCorrectionSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'hr_attendance_correction';
    }

    public function label(): string
    {
        return 'Attendance corrections';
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
        return [ClockPermissions::REVIEW];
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
        return ['tab' => 'review', 'show' => 'decide'];
    }

    public function hasReferences(): bool
    {
        return false;
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return HrWaiting::corrections($actor)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = HrWaiting::corrections($actor)->min('created_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        return [];
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = array_filter(app(AttendancePageService::class)->page($actor, ['tab' => 'review', 'show' => 'decide'])['review']['pending'] ?? [], fn (array $r): bool => $r['canDecide']);

        return array_values(array_map(function (array $r): ApprovalRequest {
            [$recorded, $new] = array_pad(explode(' · New: ', $r['compare'], 2), 2, '');
            $body = ['expected_lock_version' => $r['lockVersion']];
            $locked = $r['lockedMonth'] ?? null;

            return new ApprovalRequest('attendance-'.$r['publicId'], 'Attendance', 'HR', $r['person'], $r['kindLabel'].', '.$r['dayLabel'], $r['branch'] ?: null, self::at($r['sentAt']),
                $new, array_values(array_filter([
                    ['Date', $r['dayLabel']], ['Correction', $r['kindLabel']], ['Recorded', ucfirst(str_replace('Recorded: ', '', $recorded))], ['New', $new], ['Reason', $r['reason']],
                    $r['note'] ? ['Note', $r['note']] : null, $r['onBehalf'] ? ['Entered by', $r['proposedBy']] : null,
                ])), ['label' => 'Attendance', 'href' => $this->href()],
                self::send('Approve', route('hr.attendance.corrections.decide', [$r['publicId'], 'approve'], false), $body),
                self::send('Reject', route('hr.attendance.corrections.decide', [$r['publicId'], 'reject'], false), $body, [self::choice(CorrectionService::REJECT_REASONS)]),
                $locked === null ? [] : ["{$locked}'s payroll is locked, add it on an adjustment run"], $locked === null);
        }, $rows));
    }
}
