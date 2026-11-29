<?php

namespace App\Http\Controllers;

use App\Domain\Patient\Services\RegistrationSettingsService;
use App\Domain\Visit\Assignment\AutoAssignSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class RegistrationSettingsController extends Controller
{
    public function index(Request $request, RegistrationSettingsService $settings, AutoAssignSettingService $autoAssign): Response
    {
        return Inertia::render('RegistrationSettings/Index', [...$settings->index($request->user()), 'autoAssign' => $autoAssign->panel($request->user()), 'canCheckoutSettings' => $request->user()->can('panels.manage.organisation')]);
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
