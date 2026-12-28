<?php

namespace App\Http\Controllers;

use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineFormats;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineList;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListsPage;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineMatchPage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** PNL-MED-1: Panel medicine lists. A Panel Officer prepares a Panel's monthly list; a Finance Officer or Director decides. */
class PanelMedicineListsController extends Controller
{
    public function index(Request $request, PanelMedicineListsPage $page, PanelMedicineMatchPage $matches): Response
    {
        $actor = $this->actor($request);
        $query = $request->query('q');

        return Inertia::render('PanelMedicineLists/Index', $page->index($actor, mb_substr(is_string($query) ? $query : '', 0, 80)) + [
            'unmatched' => Inertia::defer(fn () => $matches->unmatched($actor)),
        ]);
    }

    public function show(Request $request, PanelMedicineList $list, PanelMedicineListsPage $page): Response
    {
        $actor = $this->actor($request);

        // Page 9 (owner, 28 Dec 2026): a list opens as a pop-up over the lists (deferred).
        return Inertia::render('PanelMedicineLists/Show', $page->show(
            $actor,
            $list,
            is_string($request->query('tab')) ? $request->query('tab') : 'added',
            is_string($request->query('sheet')) ? $request->query('sheet') : null,
            max(1, min(10000, (int) $request->query('page', 1))),
        ) + ['behind' => Inertia::defer(fn () => $page->behind($actor))]);
    }

    public function store(Request $request, PanelMedicineListService $service): RedirectResponse
    {
        try {
            $list = $service->create($this->actor($request), $request->only(['expected_branch_id', 'panel', 'month', 'idempotency_key']));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('panel-medicine-lists.index'));
        }

        return to_route('panel-medicine-lists.show', $list);
    }

    public function upload(Request $request, PanelMedicineList $list, PanelMedicineListService $service): RedirectResponse
    {
        return $this->run($list, fn () => $service->upload($this->actor($request), $list, $request->only(['expected_branch_id', 'lock_version', 'sheet']), $request->file('file')), 'Sheet uploaded.');
    }

    public function submit(Request $request, PanelMedicineList $list, PanelMedicineListService $service): RedirectResponse
    {
        return $this->run($list, fn () => $service->submit($this->actor($request), $list, $request->only(['expected_branch_id', 'lock_version'])), 'List sent. Someone else must approve it.');
    }

    public function withdraw(Request $request, PanelMedicineList $list, PanelMedicineListService $service): RedirectResponse
    {
        return $this->run($list, fn () => $service->withdraw($this->actor($request), $list, $request->only(['expected_branch_id', 'lock_version'])), 'List taken back to draft.');
    }

    public function discard(Request $request, PanelMedicineList $list, PanelMedicineListService $service): RedirectResponse
    {
        return $this->run($list, fn () => $service->discard($this->actor($request), $list, $request->only(['expected_branch_id', 'lock_version'])), 'Draft discarded.');
    }

    public function approve(Request $request, PanelMedicineList $list, PanelMedicineListService $service): RedirectResponse
    {
        return $this->run($list, fn () => $service->approve($this->actor($request), $list, $request->only(['expected_branch_id', 'lock_version', 'effective_from'])), 'List approved.');
    }

    public function reject(Request $request, PanelMedicineList $list, PanelMedicineListService $service): RedirectResponse
    {
        return $this->run($list, fn () => $service->reject($this->actor($request), $list, $request->only(['expected_branch_id', 'lock_version', 'note'])), 'List rejected.');
    }

    /** A blank CSV with the template's heading row. */
    public function template(string $sheet): StreamedResponse
    {
        abort_unless(PanelMedicineFormats::exists($sheet), 404);

        return response()->streamDownload(function () use ($sheet): void {
            echo "\xEF\xBB\xBF".PanelMedicineFormats::headingRow($sheet)."\r\n";
        }, 'panel-medicine-'.str_replace('_', '-', $sheet).'-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param callable(): mixed $action */
    private function run(PanelMedicineList $list, callable $action, string $message): RedirectResponse
    {
        $back = route('panel-medicine-lists.show', $list);
        try {
            $action();
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect($back);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
