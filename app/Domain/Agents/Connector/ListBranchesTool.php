<?php

namespace App\Domain\Agents\Connector;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\AgentPermissions;
use App\Domain\Agents\Tools\OwnBranchesTool;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;

/**
 * `connector.list_branches`: the active branches the signed-in person works at today (code and label only). It takes no
 * branch and lists only the requester's own branches, so it is an OwnBranchesTool (INS-BM-6): a branch-only person
 * may call it with no branch.
 */
final class ListBranchesTool implements OwnBranchesTool
{
    public function __construct(private BranchAccessService $branches) {}

    public function code(): string
    {
        return 'connector.list_branches';
    }

    public function requiredPermission(): string
    {
        return AgentPermissions::CONNECTOR_USE;
    }

    public function inputSchema(): array
    {
        return [];
    }

    public function run(User $requester, ?Branch $branch, array $input): array
    {
        $rows = $this->branches->availableBranches($requester)
            ->filter(fn (Branch $candidate): bool => $this->branches->hasEffectiveAssignment($requester, $candidate))
            ->sortBy('code')
            ->map(fn (Branch $candidate): array => ['code' => $candidate->code, 'label' => mb_substr(preg_replace('/[[:cntrl:]]+/u', ' ', (string) $candidate->name) ?? '', 0, 80), 'timezone' => $candidate->timezone])
            ->values()
            ->all();

        return [
            'branches' => $rows,
            'definitions' => 'Active branches the signed-in person has an effective assignment at. Ask other tools about a branch by its code.',
        ];
    }
}
