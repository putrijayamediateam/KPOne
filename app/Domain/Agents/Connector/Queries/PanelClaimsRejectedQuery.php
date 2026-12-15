<?php

namespace App\Domain\Agents\Connector\Queries;

use App\Domain\Agents\Connector\ConnectorQuery;
use App\Domain\Agents\Connector\ConnectorReads;
use App\Domain\Organisation\Models\Branch;

/** `panel_claims_rejected`: Panel decisions in a period: accepted, partly accepted, rejected and the amount cut, per Panel. */
final class PanelClaimsRejectedQuery implements ConnectorQuery
{
    use ShapesAnswers;

    public function name(): string
    {
        return 'panel_claims_rejected';
    }

    public function sources(): array
    {
        return ['connector.panel_claims_rejected'];
    }

    public function rules(): array
    {
        return $this->rangeRules();
    }

    public function definitions(): string
    {
        return 'Panel decisions recorded on the branch-local dates (default: the last 31 days; at most 31 days): how many claims each Panel accepted in full, partly accepted or rejected, the amount claimed and accepted in sen, and cutSen, the amount the Panel did not accept. Panels that cut the most come first (first 25). Reasons are not available: decision notes are free text and are never shared.';
    }

    public function organisationWide(): bool
    {
        return false;
    }

    public function run(ConnectorReads $reads, ?Branch $branch, array $input): array
    {
        $entry = $reads->call('connector.panel_claims_rejected', $branch, array_intersect_key($input, ['from' => 1, 'to' => 1]));
        [$panels, $limits] = $this->cap(array_map(fn (array $panel): array => [...$panel, 'panel' => $this->label($panel['panel'] ?? '')], $entry['panels'] ?? []));
        $entry['panels'] = $panels;
        $entry['limits'] = ['panels' => $limits];

        return $entry;
    }
}
