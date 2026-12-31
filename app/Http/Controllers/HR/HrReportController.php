<?php

namespace App\Http\Controllers\HR;

use App\Domain\HR\Reports\HrReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff reports. Thin and read-only: the rules live in app/Domain/HR/Reports. */
final class HrReportController extends Controller
{
    public function index(Request $request, HrReportService $reports): Response
    {
        return $this->orReset($request->query('report'), fn (): Response => Inertia::render('HR/Reports', ['hrReport' => $reports->page($request->user(), $request->only(['report', 'from', 'to']))]));
    }

    public function download(Request $request, HrReportService $reports, string $report): StreamedResponse
    {
        $file = $this->orReset($report, fn (): array => $reports->download($request->user(), $report, $request->only(['from', 'to', 'month'])));

        return response()->streamDownload(static function () use ($file): void {
            echo $file['csv'];
        }, $file['name'], ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * A refused period opens the same report on this month, never the bad address again.
     *
     * @template T
     *
     * @param  \Closure(): T  $run
     * @return T
     */
    private function orReset(mixed $report, \Closure $run): mixed
    {
        try {
            return $run();
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('hr.reports.index', is_string($report) ? ['report' => $report] : []));
        }
    }
}
