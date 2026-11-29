<?php

namespace App\Domain\Agents\Tools;

/**
 * A data source that takes no branch and returns only the requester's own branches (INS-BM-6). Today only
 * `connector.list_branches` is one. AgentToolGateway::call() lets a branch-only requester read such a tool with no
 * branch, because the tool itself is limited to the branches where that person has an assignment in effect today;
 * every other branchless read by a branch-only requester stays refused (INS-BM-2).
 */
interface OwnBranchesTool extends AgentTool {}
