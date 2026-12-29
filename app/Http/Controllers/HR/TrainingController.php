<?php

namespace App\Http\Controllers\HR;

use App\Domain\Audit\AuditRecorder;
use App\Domain\HR\Records\Services\DocumentService;
use App\Domain\HR\Training\TrainingPageService;
use App\Domain\HR\Training\TrainingService;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Training records (owner, 28 Dec 2026). Thin: every rule lives in TrainingService. */
class TrainingController extends Controller
{
    private const FIELDS = ['title', 'type', 'provider', 'held_on', 'hours', 'cost', 'hrd_claimable', 'workers', 'expected_lock_version', 'idempotency_key'];

    public function index(Request $request, TrainingPageService $pages): Response
    {
        return Inertia::render('HR/Training', ['training' => $pages->page($request->user(), $request->only(['tab', 'year']))]);
    }

    public function store(Request $request, TrainingService $trainings): RedirectResponse
    {
        return $this->run($request, 'Training added.', fn () => $trainings->save($request->user(), null, $request->only(self::FIELDS)));
    }

    public function update(Request $request, TrainingService $trainings, string $training): RedirectResponse
    {
        return $this->run($request, 'Training saved.', fn () => $trainings->save($request->user(), $training, $request->only(self::FIELDS)));
    }

    public function addPeople(Request $request, TrainingService $trainings, string $training): RedirectResponse
    {
        return $this->run($request, 'Participants added.', fn () => $trainings->addPeople($request->user(), $training, $request->only(self::FIELDS)));
    }

    public function removePerson(Request $request, TrainingService $trainings, string $training, string $participant): RedirectResponse
    {
        return $this->run($request, 'Participant removed.', fn () => $trainings->removePerson($request->user(), $training, $participant, $request->only(self::FIELDS)));
    }

    public function attendance(Request $request, TrainingService $trainings, string $training): RedirectResponse
    {
        return $this->run($request, 'Attendance saved.', fn () => $trainings->attendance($request->user(), $training, $request->only(['marks', ...self::FIELDS])));
    }

    public function certificate(Request $request, TrainingService $trainings, string $training, string $participant): RedirectResponse
    {
        return $this->run($request, 'Certificate saved in the staff file.', fn () => $trainings->certificate($request->user(), $training, $participant,
            DocumentService::prepare($request->file('file')), $request->only(self::FIELDS)));
    }

    public function cancel(Request $request, TrainingService $trainings, string $training): RedirectResponse
    {
        return $this->run($request, 'Training cancelled.', fn () => $trainings->cancel($request->user(), $training, $request->only(self::FIELDS)));
    }

    /** @param \Closure(): mixed $action */
    private function run(Request $request, string $message, \Closure $action): RedirectResponse
    {
        $back = route('hr.training.index');
        try {
            $action();
        } catch (ValidationException $e) {
            throw $e->redirectTo($back);
        } catch (AuthorizationException $e) {
            app(AuditRecorder::class)->record('authorization.denied', $request->user(), ['route' => $request->route()?->getName(), 'method' => $request->method()], $request->user());
            throw ValidationException::withMessages(['training' => $e->getMessage() !== '' ? $e->getMessage() : 'You may not do this.'])->redirectTo($back);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect($back);
    }
}
