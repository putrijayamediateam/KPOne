<?php

namespace App\Http\Controllers;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Approvals\ApprovalSources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** APPR-1: the requests waiting for this person, and the number for the account button and menus. Read only (each request is decided by its own module's route); the TV account gets 403. */
final class ApprovalsController extends Controller
{
    public function index(Request $request, ApprovalInbox $inbox, ApprovalSources $sources): Response
    {
        $user = $request->user();
        abort_if($user->hasRole(PermissionCatalogue::QUEUE_DISPLAY_ROLE), 403);
        abort_unless($user->hasAnyPermission($sources->approvalPermissions()), 403);

        return Inertia::render('Approvals/Index', [...$inbox->page($user), 'requests' => $inbox->requests($user)]);
    }

    public function count(Request $request, ApprovalInbox $inbox): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole(PermissionCatalogue::QUEUE_DISPLAY_ROLE), 403);

        return response()->json($inbox->summary($user));
    }
}
