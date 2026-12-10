<?php

namespace App\Http\Controllers;

use App\Domain\Access\ClinicManagementNavigation;
use App\Domain\Access\WorkspaceLandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Page review (owner, 8 Dec 2026): the old Clinic Management copy is gone. /dashboard stays as an address (bookmarks and the
     * branch switch fall back to it) and sends someone with Clinic Management pages there, everyone else to their own home page.
     */
    public function __invoke(
        Request $request,
        ClinicManagementNavigation $management,
        WorkspaceLandingService $landing,
    ): RedirectResponse {
        $user = $request->user();

        return $management->hasDestinations($user)
            ? redirect()->route('clinic-management.index')
            : redirect($landing->path($user));
    }
}
