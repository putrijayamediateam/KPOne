<?php

namespace App\Http\Controllers;

use App\Domain\Organisation\Services\PublicCheckInLinkDirectory;
use App\Domain\Patient\Services\RegistrationSettingsService;
use App\Domain\Visit\Assignment\AutoAssignSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class RegistrationSettingsController extends Controller
{
    public function index(Request $request, RegistrationSettingsService $settings, AutoAssignSettingService $autoAssign, PublicCheckInLinkDirectory $links): Response
    {
        $user = $request->user();

        return Inertia::render('RegistrationSettings/Index', [
            ...$settings->index($user),
            'autoAssign' => $autoAssign->panel($user),
            'canCheckoutSettings' => $user->can('panels.manage.organisation'),
            // The same permission as the Check-in QR links page.
            'checkIn' => $user->canAny(['public_checkin_links.manage.branch', 'public_checkin_links.manage.organisation']) ? $links->for($user) : null,
        ]);
    }

    public function store(Request $request, RegistrationSettingsService $settings): RedirectResponse
    {
        try {
            $settings->save($request->user(), $request->all());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('registration-settings.index'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registration settings saved.']);

        return to_route('registration-settings.index');
    }
}
