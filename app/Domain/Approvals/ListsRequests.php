<?php

namespace App\Domain\Approvals;

use App\Domain\Organisation\Models\Branch;
use App\Models\User;

/**
 * Approvals page, design A (owner, 31 Dec 2026): an approval source that lists each request with its name and details, so it can
 * be decided from the Approvals page. Every request here is one the person may decide now, and it is decided by the owning
 * module's own route, which checks everything again.
 */
interface ListsRequests extends ApprovalSource
{
    /** @return list<ApprovalRequest> */
    public function requests(User $actor, ?Branch $branch): array;
}
