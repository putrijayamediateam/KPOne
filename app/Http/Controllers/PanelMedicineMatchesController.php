<?php

namespace App\Http\Controllers;

use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineList;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListsPage;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatchPage;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatchService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** PNL-MED-2: match a Panel's lines to our medicines, and look a medicine up across the Panels' lists in force. */
class PanelMedicineMatchesController extends Controller
{
    public function lines(Request $request, PanelMedicineList $list, PanelMedicineMatchPage $page, PanelMedicineListsPage $lists): Response
    {
        $actor = $this->actor($request);
        $tab = $request->query('tab');

        return Inertia::render('PanelMedicineLists/Match', $page->lines(
            $actor,
            $list,
            is_string($tab) && in_array($tab, PanelMedicineMatchPage::TABS, true) ? $tab : 'to_match',
            mb_substr(is_string($request->query('q')) ? $request->query('q') : '', 0, 80),
            max(1, min(10000, (int) $request->query('page', 1))),
        ) + ['behind' => Inertia::defer(fn () => $lists->behind($actor))]);
    }

    public function save(Request $request, PanelMedicineList $list, PanelMedicineMatchService $service): RedirectResponse
    {
        // Back to the same tab, search and page of this list's match page; never anywhere else.
        $back = route('panel-medicine-lists.match', $list);
        $previous = url()->previous();
        if (str_starts_with($previous, $back.'?') || $previous === $back) {
            $back = $previous;
        }
        try {
            $match = $service->save($this->actor($request), $list, $request->only(['expected_branch_id', 'key', 'kind', 'medicine', 'lock_version']));
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $match->kind === 'medicine' ? 'Matched.' : 'Marked as not a medicine.']);

        return redirect($back);
    }

    public function search(Request $request, PanelMedicineMatchService $service): JsonResponse
    {
        $query = $request->query('q');

        return response()->json(['data' => $service->search($this->actor($request), mb_substr(is_string($query) ? $query : '', 0, 80))]);
    }

    public function lookup(Request $request, PanelMedicineMatchPage $page): Response
    {
        $query = $request->query('q');

        return Inertia::render('PanelMedicineLists/Lookup', $page->lookup($this->actor($request), mb_substr(is_string($query) ? $query : '', 0, 80)));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
