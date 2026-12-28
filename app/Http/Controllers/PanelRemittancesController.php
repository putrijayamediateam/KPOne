<?php

namespace App\Http\Controllers;

use App\Domain\Visit\Billing\Services\PanelRemittanceAdviceService;
use App\Domain\Visit\Billing\Services\PanelRemittanceService;
use App\Domain\Visit\Billing\Services\PanelStatementService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** PNL-3: record one Panel payment and split it across that Panel's accepted claims. */
class PanelRemittancesController extends Controller
{
    public function index(Request $request, PanelRemittanceService $remittances): Response
    {
        return Inertia::render('PanelRemittances/Index', $remittances->page(
            $this->actor($request),
            $request->only(['panel', 'statement', 'amount_col', 'claim_col', 'invoice_col', 'member_col', 'list', 'dates', 'from', 'to', 'q']),
            max(1, min(10000, (int) $request->query('page', 1))),
        ));
    }

    public function store(Request $request, PanelRemittanceService $remittances, PanelRemittanceAdviceService $advices): RedirectResponse
    {
        $actor = $this->actor($request);
        $panel = is_string($request->input('panel')) ? $request->input('panel') : null;
        $file = $request->file('advice');
        try {
            // The advice file is checked first, so a wrong file never leaves a payment recorded without it.
            if ($file instanceof UploadedFile) {
                $advices->check($file);
            }
            $remittance = $remittances->record($actor, $request->only(['expected_branch_id', 'idempotency_key', 'panel', 'amount_sen', 'received_date', 'reference', 'splits']));
            if ($file instanceof UploadedFile) {
                $advices->attach($actor, $remittance->public_id, $request->only(['expected_branch_id']), $file);
            }
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('panel-remittances.index', array_filter(['panel' => $panel])));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Panel payment recorded and split across the claims.']);

        return to_route('panel-remittances.index', array_filter(['panel' => $panel]));
    }

    /** Page 8: attach the Panel's remittance advice to a payment recorded without it. */
    public function storeAdvice(Request $request, string $remittance, PanelRemittanceAdviceService $advices): RedirectResponse
    {
        $file = $request->file('advice');
        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['advice' => 'Choose a file.'])->redirectTo(route('panel-remittances.index'));
        }
        try {
            $advices->attach($this->actor($request), $remittance, $request->only(['expected_branch_id']), $file);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('panel-remittances.index'));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Remittance advice attached.']);

        return to_route('panel-remittances.index');
    }

    public function advice(Request $request, string $remittance, PanelRemittanceAdviceService $advices): StreamedResponse
    {
        $advice = $advices->find($this->actor($request), $remittance);
        $disk = Storage::disk(PanelRemittanceAdviceService::DISK);
        abort_unless($disk->exists($advice->storage_path), 404);

        return $disk->response($advice->storage_path, null, [
            'Content-Type' => $advice->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => $request->boolean('download') ? 'attachment; filename="'.addcslashes($advice->original_name, '"\\').'"' : 'inline',
        ]);
    }

    public function download(Request $request, PanelRemittanceService $remittances): \Illuminate\Http\Response
    {
        $csv = $remittances->csv($this->actor($request), $request->only(['list', 'dates', 'from', 'to', 'q']));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="kpjaya-panel-payments.csv"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** PNL-7: upload a Panel statement (CSV) to get claim suggestions; nothing is recorded from it. */
    public function storeStatement(Request $request, PanelStatementService $statements): RedirectResponse
    {
        $actor = $this->actor($request);
        $panel = is_string($request->input('panel')) ? $request->input('panel') : null;
        try {
            $upload = $statements->upload($actor, $request->only(['expected_branch_id', 'panel']), $request->file('statement'));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('panel-remittances.index', array_filter(['panel' => $panel])));
        }

        return to_route('panel-remittances.index', array_filter(['panel' => $panel, 'statement' => $upload->public_id]));
    }

    public function destroyStatement(Request $request, string $statement, PanelStatementService $statements): RedirectResponse
    {
        $panel = is_string($request->input('panel')) ? $request->input('panel') : null;
        $statements->remove($this->actor($request), $statement, $request->only(['expected_branch_id']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Statement file deleted.']);

        return to_route('panel-remittances.index', array_filter(['panel' => $panel]));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
