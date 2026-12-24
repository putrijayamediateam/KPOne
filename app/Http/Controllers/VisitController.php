<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Documents\AttendanceService;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitAdministrationService;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Http\Requests\CancelVisitRequest;
use App\Http\Requests\UpdateVisitRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends Controller
{
    public function show(Request $request, Visit $visit, VisitDirectoryService $directory): Response
    {
        return Inertia::render('Registration/Show', [
            'visit' => $directory->detail($request->user(), $visit),
            'attendanceCopies' => $request->user()->can('attendance_documents.view.branch') && $request->user()->can('attendance_documents.print.branch') ? app(AttendanceService::class)->currentCopies($request->user(), $visit) : [],
            'board' => Inertia::defer(fn () => $directory->backdropBoard($request->user())),
        ]);
    }

    public function edit(Request $request, Visit $visit, VisitDirectoryService $directory): Response
    {
        return Inertia::render('Registration/Edit', [
            'visit' => $directory->detail($request->user(), $visit),
            'options' => $directory->editOptions($request->user(), $visit),
        ]);
    }

    public function update(UpdateVisitRequest $request, Visit $visit, VisitAdministrationService $administration): RedirectResponse
    {
        $data = $request->validated();
        unset($data['from'], $data['board_tab']);
        $administration->update($visit, $data, $request->user());
        $from = $request->input('from');
        if ($from === 'board' || $from === 'queue') {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved. Queue number kept. The change is in the visit log.']);
            $tab = $request->input('board_tab');

            return to_route($from === 'queue' ? 'queue.index' : 'registration.index', is_string($tab) && $tab !== '' ? ['tab' => $tab] : []);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Visit updated.')]);

        return to_route('visits.show', $visit);
    }

    /** Rebuild page 3: what the visit pop-up's ✎ boxes need to save one change through the same update. */
    public function quickEdit(Request $request, Visit $visit, VisitDirectoryService $directory): JsonResponse
    {
        return response()->json([
            'visit' => $directory->detail($request->user(), $visit),
            'options' => $directory->editOptions($request->user(), $visit),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function cancel(CancelVisitRequest $request, Visit $visit, VisitAdministrationService $administration): RedirectResponse
    {
        $administration->cancel($visit, $request->validated(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Visit cancelled.')]);

        return to_route('visits.show', $visit);
    }
}
