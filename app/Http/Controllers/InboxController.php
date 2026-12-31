<?php

namespace App\Http\Controllers;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Inbox\InboxFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Inbox button's list (owner, 29 Dec 2026). Read only and only the signed-in person's own; the TV account gets 403. */
final class InboxController extends Controller
{
    public function __invoke(Request $request, InboxFeed $feed): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole(PermissionCatalogue::QUEUE_DISPLAY_ROLE), 403);

        return response()->json($feed->for($user));
    }
}
