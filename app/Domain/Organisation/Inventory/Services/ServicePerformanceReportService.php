<?php

declare(strict_types=1);

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 21 Dec 2026 (card A, prototype "Service performance"): consultations and other services sold in a period, from
 * finalised invoices (each branch cut in its own time zone), before invoice-level adjustments, as the medicine sales
 * report counts medicines. Read only: one audit row each time it is opened. Same permission as medicine sales.
 */
final class ServicePerformanceReportService
{
    /**
     * @param  array{branch?: mixed, from: string, to: string}  $query
     * @return array<string, mixed>
     */
    public function report(User $actor, Branch $active, array $query): array
    {
        abort_unless($actor->can(MedicineSalesReportService::PERMISSION), 403);
        $organisationId = (int) $actor->organisation_id;
        $branches = Branch::query()->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'timezone']);
        $scope = (string) ($query['branch'] ?? $active->id);
        if ($scope !== 'all' && ! $branches->contains('id', (int) $scope)) {
            throw ValidationException::withMessages(['branch' => 'Choose a branch, or All branches.']);
        }
        $inScope = $scope === 'all'
            ? Branch::query()->where('organisation_id', $organisationId)->get(['id', 'name', 'timezone'])
            : $branches->where('id', (int) $scope)->values();

        $rows = $inScope->isEmpty() ? collect() : DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->where('l.organisation_id', $organisationId)->where('i.organisation_id', $organisationId)
            ->whereIn('l.line_type', ['service', 'consultation'])->where('i.status', 'finalized')
            ->where(function ($q) use ($inScope, $query): void {
                foreach ($inScope as $branch) {
                    $zone = (string) ($branch->timezone ?: config('app.timezone'));
                    $q->orWhere(fn ($b) => $b->where('i.branch_id', $branch->id)
                        ->where('i.finalized_at', '>=', CarbonImmutable::parse($query['from'], $zone)->utc()->toDateTimeString())
                        ->where('i.finalized_at', '<', CarbonImmutable::parse($query['to'], $zone)->addDay()->utc()->toDateTimeString()));
                }
            })
            ->groupBy('l.code_snapshot')
            ->selectRaw('l.code_snapshot as code, max(l.display_name) as service, sum(l.quantity)::text as times, sum(coalesce(l.package_share_sen, l.line_total_sen))::bigint as sales_sen')
            // shortcut: the 200 best-selling services only; page it if a clinic ever sells more kinds than that.
            ->orderByDesc('sales_sen')->orderBy('l.code_snapshot')->limit(200)->get();

        abort_if(app(AuditRecorder::class)->record('inventory.service_performance.viewed', null, [
            'from' => $query['from'], 'to' => $query['to'], 'scope' => $scope === 'all' ? 'all' : 'branch', 'branch_id' => $scope === 'all' ? null : (int) $scope,
        ], $actor, $active) === null, 503, 'The page could not be recorded, so it was not shown.');

        return [
            'filters' => ['branch' => $scope === 'all' ? 'all' : (string) (int) $scope],
            'branches' => $branches->map(fn (Branch $b): array => ['id' => (string) $b->id, 'name' => (string) $b->name])->values()->all(),
            'scopeLabel' => $scope === 'all' ? 'All branches' : (string) $inScope->first()?->name,
            'rows' => $rows->map(fn (\stdClass $r): array => ['code' => (string) $r->code, 'service' => (string) $r->service, 'times' => (string) $r->times, 'salesSen' => (int) $r->sales_sen])->all(),
        ];
    }
}
