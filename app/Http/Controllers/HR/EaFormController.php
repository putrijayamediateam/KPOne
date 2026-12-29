<?php

namespace App\Http\Controllers\HR;

use App\Domain\HR\Payroll\Services\EaFigures;
use App\Domain\HR\Payroll\Services\EaFormService;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** EA forms (owner, 28 Dec 2026). Thin: every rule lives in EaFormService. */
class EaFormController extends Controller
{
    public function index(Request $request, EaFormService $forms): Response
    {
        return Inertia::render('HR/EaForms', ['ea' => $forms->page($request->user(), $request->has('year') ? $request->integer('year') : null)]);
    }

    /** One issued form, your own or any for a payroll preparer. Opening it is recorded. */
    public function show(Request $request, EaFormService $forms, string $form): Response
    {
        return Inertia::render('HR/EaForm', ['form' => $forms->open($request->user(), $form)]);
    }

    public function step(Request $request, EaFormService $forms, int $year, string $worker, string $step): RedirectResponse
    {
        $input = $request->only([...EaFigures::KEYS, 'figures_hash', 'expected_lock_version', 'idempotency_key']);

        $user = $request->user();

        return $this->run($year, function () use ($forms, $user, $worker, $year, $step, $input): string {
            match ($step) {
                'amounts' => $forms->type($user, $worker, $year, $input),
                'check' => $forms->check($user, $worker, $year, $input),
                'issue' => $forms->issue($user, $worker, $year, $input),
                default => $forms->newVersion($user, $worker, $year, $input),
            };

            return ['amounts' => 'Saved. Check the form next.', 'check' => 'EA form checked.', 'issue' => 'EA form issued.'][$step] ?? 'New version started. The issued form stays as it is.';
        });
    }

    public function issueAll(Request $request, EaFormService $forms, int $year): RedirectResponse
    {
        return $this->run($year, function () use ($request, $forms, $year): string {
            $n = $forms->issueAll($request->user(), $year, $request->only(['expected_count', 'idempotency_key']));

            return $n === 1 ? '1 EA form issued.' : "{$n} EA forms issued.";
        });
    }

    /** @param \Closure(): string $action */
    private function run(int $year, \Closure $action): RedirectResponse
    {
        $back = route('hr.ea-forms.index', ['year' => $year]);
        try {
            $message = $action();
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        } catch (AuthorizationException $e) {
            throw ValidationException::withMessages(['ea' => $e->getMessage() !== '' ? $e->getMessage() : 'You may not do this.'])->redirectTo($back);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect($back);
    }
}
