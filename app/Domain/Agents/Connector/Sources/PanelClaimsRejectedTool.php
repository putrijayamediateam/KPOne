<?php

namespace App\Domain\Agents\Connector\Sources;

use App\Domain\Agents\Tools\AgentTool;
use App\Domain\Agents\Tools\ReadsBranches;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * `connector.panel_claims_rejected` (IRIS-PNL-1, owner 15 Dec 2026): Panel decisions recorded at a branch on branch-local dates
 * (default the last 31 days): how many claims were accepted, partly accepted or rejected, the amount claimed and accepted, and
 * the amount the Panels cut, per Panel. Totals only: the decision note is free text and is never read here.
 */
final class PanelClaimsRejectedTool implements AgentTool
{
    use ReadsBranches;

    public const MAX_DAYS = 31;

    public function code(): string
    {
        return 'connector.panel_claims_rejected';
    }

    public function requiredPermission(): string
    {
        return 'insights.view.organisation';
    }

    public function inputSchema(): array
    {
        return ['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d']];
    }

    public function run(User $requester, ?Branch $branch, array $input): array
    {
        assert($branch !== null);
        $to = $input['to'] ?? $this->localDate($branch, null);
        $from = $input['from'] ?? CarbonImmutable::parse($to)->subDays(self::MAX_DAYS - 1)->toDateString();
        if ($to < $from || CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Choose an end date not before the start date and at most '.self::MAX_DAYS.' days.']);
        }
        $rows = DB::table('panel_claim_events as e')
            ->join('panel_claims as c', 'c.id', '=', 'e.panel_claim_id')
            ->where('e.organisation_id', $requester->organisation_id)->where('e.branch_id', $branch->id)
            ->whereIn('e.event_type', ['decision_accepted', 'decision_partially_accepted', 'decision_rejected'])
            ->where('e.occurred_at', '>=', CarbonImmutable::parse($from, $branch->timezone)->startOfDay()->utc())
            ->where('e.occurred_at', '<', CarbonImmutable::parse($to, $branch->timezone)->addDay()->startOfDay()->utc())
            ->groupBy('c.panel_id', 'e.event_type')
            ->selectRaw('c.panel_id, MAX(c.panel_name_snapshot) as panel_label, e.event_type, COUNT(*) as total, SUM(c.claim_amount_sen) as claimed, SUM(e.amount_sen) as accepted')
            ->get();

        $byPanel = [];
        foreach ($rows as $row) {
            $kind = ['decision_accepted' => 'accepted', 'decision_partially_accepted' => 'partlyAccepted', 'decision_rejected' => 'rejected'][$row->event_type];
            $panel = $byPanel[$row->panel_id] ?? ['panel' => (string) $row->panel_label, 'decided' => 0, 'accepted' => 0, 'partlyAccepted' => 0, 'rejected' => 0, 'claimedSen' => 0, 'acceptedSen' => 0, 'cutSen' => 0];
            $panel['decided'] += (int) $row->total;
            $panel[$kind] += (int) $row->total;
            $panel['claimedSen'] += (int) $row->claimed;
            $panel['acceptedSen'] += (int) $row->accepted;
            $panel['cutSen'] = $panel['claimedSen'] - $panel['acceptedSen'];
            $byPanel[$row->panel_id] = $panel;
        }
        $panels = array_values($byPanel);
        // The Panel that cut the most first: the question is "which Panel cuts our claims most".
        usort($panels, fn (array $a, array $b): int => [$b['cutSen'], $a['panel']] <=> [$a['cutSen'], $b['panel']]);
        $sum = function (string $key) use ($panels): int {
            $total = 0;
            foreach ($panels as $panel) {
                $total += $panel[$key];
            }

            return $total;
        };

        return [
            'branch' => $branch->code,
            'from' => $from,
            'to' => $to,
            'decided' => $sum('decided'),
            'accepted' => $sum('accepted'),
            'partlyAccepted' => $sum('partlyAccepted'),
            'rejected' => $sum('rejected'),
            'claimedSen' => $sum('claimedSen'),
            'acceptedSen' => $sum('acceptedSen'),
            'cutSen' => $sum('cutSen'),
            'panels' => $panels,
        ];
    }
}
