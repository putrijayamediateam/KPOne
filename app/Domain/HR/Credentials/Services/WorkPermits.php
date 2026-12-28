<?php

namespace App\Domain\HR\Credentials\Services;

use App\Domain\HR\Records\Models\Worker;
use Illuminate\Support\Facades\DB;

/**
 * HR-21 foreign worker permits (owner, 18 Nov 2026): the accepted records of work permit types that are expiring (inside
 * the type's clinic-set warning days) or expired, as the plain line the staff file shows and the count the HR dashboard
 * shows. The same status rule as the credential register (CredentialStatus). Read only; no reference leaves here. With
 * $permits false it lists every other credential the same way (the dashboard's Priority actions).
 */
final class WorkPermits
{
    /**
     * @return list<array{workerId: string, name: string, type: string, expired: bool, expiresOn: string, words: string, line: string}>
     */
    public static function due(int $organisationId, string $today, ?int $workerId = null, bool $permits = true): array
    {
        $rows = DB::table('hr_credential_records as r')
            ->join('hr_credential_types as t', 't.id', '=', 'r.type_id')
            ->join('hr_credential_type_versions as v', fn ($j) => $j->on('v.type_id', '=', 't.id')->on('v.version', '=', 't.current_version'))
            ->join('hr_workers as w', 'w.id', '=', 'r.worker_id')
            ->where('r.organisation_id', $organisationId)->where('r.status', 'accepted')
            ->where('t.work_permit', $permits)->where('t.is_active', true)
            ->when($workerId !== null, fn ($q) => $q->where('r.worker_id', $workerId))
            ->orderBy('r.expires_on')->orderBy('r.id')
            ->get(['r.worker_id', 'w.public_id as worker', 'v.name', 'v.warn_from_days', 'r.issued_on', 'r.expires_on']);
        // People who have left are not counted, as on the register: the latest employment period has ended before today.
        $left = DB::table('hr_employment_periods as p')->whereIn('p.worker_id', $rows->pluck('worker_id')->unique()->all())
            ->orderBy('p.worker_id')->orderByDesc('p.starts_on')->get(['p.worker_id', 'p.ends_on'])
            ->unique('worker_id')->filter(fn (object $p): bool => $p->ends_on !== null && (string) $p->ends_on < $today)
            ->pluck('worker_id')->map(fn ($id): int => (int) $id)->all();
        $names = Worker::query()->with('user')->whereIn('id', $rows->pluck('worker_id')->unique()->all())->get()->mapWithKeys(fn (Worker $w): array => [$w->id => $w->name()]);
        $due = [];
        foreach ($rows as $row) {
            if (in_array((int) $row->worker_id, $left, true)) {
                continue;
            }
            $status = CredentialStatus::of(false, true, (int) $row->warn_from_days, $row, $today);
            if (! in_array($status['code'], ['expiring', 'expired'], true)) {
                continue;
            }
            $expiresOn = (string) CredentialStatus::day($row->expires_on);
            $due[] = ['workerId' => (string) $row->worker, 'name' => (string) ($names[$row->worker_id] ?? 'Staff member'), 'type' => (string) $row->name, 'expired' => $status['code'] === 'expired',
                'expiresOn' => $expiresOn, 'words' => $status['words'], 'line' => CredentialsPageService::permitLine($expiresOn, $status)];
        }

        return $due;
    }
}
