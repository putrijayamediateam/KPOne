<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Visit\Billing\Services\PaymentReconciliationService;
use App\Domain\Visit\Billing\Services\TerminalReconciliationPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PaymentReconciliationController extends Controller
{
    public function index(Request $request, BranchAccessService $branches, TerminalReconciliationPage $page): Response
    {
        $actor = $request->user();
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);

        $dateValidator = Validator::make($request->query(), ['date' => ['nullable', 'date_format:Y-m-d']]);
        if ($dateValidator->fails()) {
            throw (new ValidationException($dateValidator))->redirectTo(route('payment-reconciliations.index'));
        }

        $queryDate = $request->query('date');
        $businessDate = is_string($queryDate) && $queryDate !== ''
            ? $queryDate
            : now()->setTimezone($branch->timezone)->toDateString();
        $localDate = CarbonImmutable::createFromFormat('!Y-m-d', $businessDate, $branch->timezone);
        if (! $localDate || $localDate->format('Y-m-d') !== $businessDate || $localDate->startOfDay()->greaterThan(now()->setTimezone($branch->timezone)->startOfDay())) {
            throw ValidationException::withMessages(['date' => 'Choose today or an earlier business date.'])
                ->redirectTo(route('payment-reconciliations.index'));
        }

        return Inertia::render('PaymentReconciliations/Index', $page->data($actor, $branch, $localDate));
    }

    public function store(Request $request, PaymentReconciliationService $service, BranchAccessService $branches): RedirectResponse
    {
        $branch = $branches->activeBranch($request->user());
        $timezone = $branch !== null ? $branch->timezone : (string) config('app.timezone');
        $date = is_string($request->input('business_date')) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $request->input('business_date')) === 1
            ? $request->input('business_date')
            : now()->setTimezone($timezone)->toDateString();
        $validator = Validator::make($request->all(), [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'payment_method_id' => ['required', 'integer', 'min:1'],
            'business_date' => ['required', 'date_format:Y-m-d'],
            'terminal_sales_count' => ['required', 'integer', 'min:0', 'max:1000000'],
            'terminal_sales_total' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/'],
            'terminal_refunds_count' => ['required', 'integer', 'min:0', 'max:1000000'],
            'terminal_refunds_total' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/'],
            'terminal_voids_count' => ['required', 'integer', 'min:0', 'max:1000000'],
            'terminal_voids_total' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/'],
            'terminal_batch_reference' => ['nullable', 'string', 'max:100'],
            'variance_reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($this->back($request, $date));
        }

        try {
            $service->reconcile($request->user(), $validator->validated());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->back($request, $date));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Terminal close recorded. Any correction must be recorded as a new revision.')]);

        return redirect($this->back($request, $date));
    }

    /** Billing page 4: a close recorded from End of day (the cash closing page) returns there, on the same day. */
    private function back(Request $request, string $date): string
    {
        return $request->input('return_to') === 'eod'
            ? route('cash-closings.index', ['date' => $date])
            : route('payment-reconciliations.index', ['date' => $date]);
    }
}
