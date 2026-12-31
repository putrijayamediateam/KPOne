<?php

namespace App\Http\Middleware;

use App\Domain\Approvals\ApprovalInbox;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Approvals page, design A (owner, 31 Dec 2026): a decision sent from the Approvals page goes to its own module's route, which
 * checks everything as usual, and then comes back to the Approvals page instead of that module's page. The header only says
 * "come back"; the address is fixed here.
 */
final class ReturnToApprovals
{
    public const HEADER = 'X-Return-To';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->isMethodSafe() || $request->header(self::HEADER) !== 'approvals' || $request->user() === null) {
            return $response;
        }
        ApprovalInbox::forget($request->user());

        return $response instanceof RedirectResponse ? $response->setTargetUrl(route('approvals.index')) : $response;
    }
}
