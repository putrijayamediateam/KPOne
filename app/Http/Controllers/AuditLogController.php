<?php

namespace App\Http\Controllers;

use App\Domain\Access\BranchAccessService;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\ConsultationCheckout;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Clinical\Models\PatientProblemRecord;
use App\Domain\Clinical\Models\TreatmentPlan;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\PublicCheckInLink;
use App\Domain\Patient\Models\Patient;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\Services\CallNextService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    private const DISPLAY_TIMEZONE = 'Asia/Kuala_Lumpur';

    /** Events whose actor is masked on this page; an actor filter must never unmask them. */
    private const CLINICAL_SAFETY_EVENTS = [
        'allergy_profile.updated',
        'allergy_record.created',
        'allergy_record.updated',
        'allergy_record.entered_in_error',
        'encounter.allergy_reviewed',
        'problem.created',
        'problem.updated',
        'problem.resolved',
        'problem.entered_in_error',
        'treatment_plan.created',
        'treatment_plan.updated',
        'treatment_plan.sent_to_dispensary',
        'dispensary.started',
        'dispensary.updated',
        'dispensary.returned_to_doctor',
        'dispensary.partial_acknowledged',
        'dispensary.completed',
        'inventory.dispensed',
        'consultation.checked_out',
        'consultation.checkout_reopened',
    ];

    public function __invoke(Request $request, BranchAccessService $access): Response
    {
        $organisationId = $request->user()->organisation_id;
        $branchOptions = $access->availableBranches($request->user())->values();
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'event' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9_.]+$/'],
            'actor' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'branch' => ['nullable', 'integer', Rule::in($branchOptions->pluck('id')->all())],
        ]);

        $paginator = AuditLog::query()
            ->where('organisation_id', $request->user()->organisation_id)
            ->with(['actor:id,name', 'branch:id,code,name'])
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->where(
                'occurred_at', '>=', CarbonImmutable::parse($from, self::DISPLAY_TIMEZONE)->startOfDay()->utc(),
            ))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->where(
                'occurred_at', '<=', CarbonImmutable::parse($to, self::DISPLAY_TIMEZONE)->endOfDay()->utc(),
            ))
            ->when($filters['event'] ?? null, fn ($query, string $event) => $query->where(
                'event', 'like', addcslashes($event, '%_\\').'%',
            ))
            ->when($filters['branch'] ?? null, fn ($query, int $branch) => $query->where('branch_id', $branch))
            ->when($filters['actor'] ?? null, fn ($query, int $actor) => $query
                ->where('actor_user_id', $actor)
                ->where('event', 'not like', 'billing.%')
                ->whereNotIn('event', self::CLINICAL_SAFETY_EVENTS))
            ->latest('occurred_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();
        $logs = [
            'data' => $paginator->getCollection()->map(function (AuditLog $log): array {
                $isFinancialEvent = str_starts_with($log->event, 'billing.');
                $isClinicalSafetyEvent = $isFinancialEvent || in_array($log->event, self::CLINICAL_SAFETY_EVENTS, true);
                $isPatient = $log->subject_type === (new Patient)->getMorphClass();
                $isVisit = $log->subject_type === (new Visit)->getMorphClass();
                $isQueue = $log->subject_type === (new QueueEntry)->getMorphClass();
                $isEncounter = $log->subject_type === (new ClinicalEncounter)->getMorphClass();
                $isAllergyProfile = $log->subject_type === (new PatientAllergyProfile)->getMorphClass();
                $isAllergyRecord = $log->subject_type === (new PatientAllergyRecord)->getMorphClass();
                $isProblemRecord = $log->subject_type === (new PatientProblemRecord)->getMorphClass();
                $isTreatmentPlan = $log->subject_type === (new TreatmentPlan)->getMorphClass();
                $isDispensaryCase = $log->subject_type === (new DispensaryCase)->getMorphClass();
                $isStockMovement = $log->subject_type === (new StockMovement)->getMorphClass();
                $isCheckout = $log->subject_type === (new ConsultationCheckout)->getMorphClass();
                $isPublicCheckInLink = $log->subject_type === (new PublicCheckInLink)->getMorphClass();
                $isProtectedOperationalRecord = $isFinancialEvent || $isCheckout || $isPatient || $isVisit || $isQueue || $isEncounter
                    || $isAllergyProfile || $isAllergyRecord || $isProblemRecord || $isTreatmentPlan
                    || $isDispensaryCase || $isStockMovement;
                $isProtectedOperationalRecord = $isProtectedOperationalRecord || $isPublicCheckInLink;
                $subjectType = match (true) {
                    $isFinancialEvent => 'Financial record',
                    $isCheckout => 'Clinical checkout record',
                    $isPatient => 'Patient record',
                    $isVisit => 'Visit record',
                    $isQueue => 'Queue record',
                    $isEncounter => 'Clinical record',
                    $isAllergyProfile, $isAllergyRecord => 'Clinical allergy record',
                    $isProblemRecord => 'Clinical problem record',
                    $isTreatmentPlan => 'Treatment Plan record',
                    $isDispensaryCase => 'Dispensary record',
                    $isStockMovement => 'Inventory movement',
                    $isPublicCheckInLink => 'Public check-in link',
                    default => $log->subject_type ? class_basename($log->subject_type) : null,
                };

                return [
                    'id' => $log->id,
                    'event' => $log->event,
                    'actor' => $isClinicalSafetyEvent
                        ? ($isFinancialEvent ? 'Authorized user' : 'Clinical user')
                        : ($log->actor instanceof User ? $log->actor->name : 'System'),
                    'branch' => $log->branch?->code,
                    'subjectType' => $subjectType,
                    'subjectId' => $isProtectedOperationalRecord ? null : $log->subject_id,
                    'occurredAt' => $log->occurred_at->toIso8601String(),
                    'roleNames' => $isClinicalSafetyEvent ? [] : $log->roleNames(),
                    'detail' => $this->detail($log),
                ];
            })->values(),
            'total' => $paginator->total(),
            'prev_page_url' => $paginator->previousPageUrl(),
            'next_page_url' => $paginator->nextPageUrl(),
        ];

        return Inertia::render('AuditLogs/Index', [
            'logs' => $logs,
            'filters' => [
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
                'event' => $filters['event'] ?? null,
                'actor' => isset($filters['actor']) ? (int) $filters['actor'] : null,
                'branch' => isset($filters['branch']) ? (int) $filters['branch'] : null,
            ],
            'branchOptions' => $branchOptions->map(fn ($branch) => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ])->values(),
            // The names the log itself already shows, to pick a person instead of typing their number.
            'staffOptions' => User::query()->where('organisation_id', $organisationId)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
            'eventCodes' => Cache::remember("audit-log-events:{$organisationId}", now()->addMinutes(10), fn (): array => AuditLog::query()
                ->where('organisation_id', $organisationId)->distinct()->orderBy('event')->pluck('event')->all()),
        ]);
    }

    /** Q-4c: a short structural note for events that need one; never patient, clinical or financial content. */
    private function detail(AuditLog $log): ?string
    {
        $metadata = is_array($log->metadata) ? $log->metadata : [];
        if ($log->event !== 'queue.called' || ($metadata['via'] ?? null) !== 'call_next') {
            return null;
        }

        return match ($metadata['call_next_source'] ?? null) {
            CallNextService::SOURCE_HELD_CONSULTATION => 'Via Call next, from a held consultation',
            CallNextService::SOURCE_BOARD => 'Via Call next, from the Queue board',
            default => 'Via Call next',
        };
    }
}
