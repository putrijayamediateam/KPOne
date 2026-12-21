<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\Labels\DrugLabelService;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Models\OtcQueueEntry;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * DSP-27 (owner, 25 Nov 2026, Clean Look gap list B1 and B2): the branch's Dispensary list in three status tabs, with
 * counts: To prepare (pending and dispensing, consultation and medicine-only), Waiting for the doctor's check, and
 * Done today (completed since branch-local midnight). Read only: no lock, no write, no audit; the case page does the
 * work. The same read gate as the case page (DispensaryDirectoryService::canView), at the active branch only.
 */
final class DispensaryListService
{
    public const TAB_PREPARE = 'prepare';

    public const TAB_CHECK = 'check';

    public const TAB_DONE = 'done';

    public const TABS = [self::TAB_PREPARE, self::TAB_CHECK, self::TAB_DONE];

    public const PER_PAGE = 25;

    public function __construct(private BranchAccessService $branches) {}

    /** CL3 (demo Pharmacy): the Type filter. */
    public const TYPES = [DispensaryCase::TYPE_CONSULTATION, DispensaryCase::TYPE_OTC];

    /**
     * CL3 adds, read only and narrowing the rows like the search does (the tab counts stay whole): a Type filter
     * (consultation or OTC), a Doctor filter (the visit's assigned doctor, from the doctors on this tab's cases), and
     * each row's details: how the patient came, the allergy profile (status and active allergen names, as the case
     * page shows them) and the medicines given on the latest handoff with their quantity.
     *
     * @return array<string, mixed>
     */
    public function page(User $actor, string $tab, int $page, string $search, string $type = '', string $doctor = ''): array
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch !== null && DispensaryDirectoryService::canView($actor), 404);
        $tab = in_array($tab, self::TABS, true) ? $tab : self::TAB_PREPARE;
        $search = Str::limit(trim($search), 80, '');
        [$from, $to] = $this->today($branch);

        $counts = [];
        foreach (self::TABS as $name) {
            $counts[$name] = $this->tabQuery($actor, $branch, $name, $from, $to)->count();
        }

        $type = in_array($type, self::TYPES, true) ? $type : '';
        $doctorOptions = $this->doctorOptions($this->tabQuery($actor, $branch, $tab, $from, $to));
        $doctorId = ctype_digit($doctor) && array_key_exists((int) $doctor, $doctorOptions) ? (int) $doctor : null;

        // A search on Done reaches back 90 days so a medicine returned by a patient can be found and recorded on its case.
        // shortcut: fixed 90-day window, widen if returns come back later than that.
        $rowsFrom = $tab === self::TAB_DONE && $search !== '' ? $to->subDays(90) : $from;
        $query = $this->tabQuery($actor, $branch, $tab, $rowsFrom, $to);
        $this->search($query, $search);
        if ($type !== '') {
            $query->where('case_type', $type);
        }
        if ($doctorId !== null) {
            $query->whereHas('visit', fn ($q) => $q->where('assigned_doctor_user_id', $doctorId));
        }
        $query->with(['visit.patient:id,patient_number,full_name', 'visit.assignedDoctor:id,name', 'handoffs' => fn ($q) => $q->reorder('attempt_number', 'desc')->withCount(['items as given_count' => fn ($i) => $i->where('status', '!=', DispensaryItem::STATUS_NOT_DISPENSED)])
            ->with(['items' => fn ($i) => $i->where('status', '!=', DispensaryItem::STATUS_NOT_DISPENSED)->orderBy('id')->select(['id', 'dispensary_handoff_id', 'medicine_name_snapshot', 'strength_snapshot', 'unit_snapshot', 'quantity_ordered', 'quantity_dispensed', 'status'])])]);
        $tab === self::TAB_DONE ? $query->orderByDesc('completed_at')->orderByDesc('id') : $query->orderBy('received_at')->orderBy('id');
        // A refresh can move cases between tabs; a page past the end falls back to the last page.
        $lastPage = max(1, (int) ceil((clone $query)->count() / self::PER_PAGE));
        $paginator = $query->paginate(self::PER_PAGE, page: min(max(1, $page), $lastPage));

        $cases = $paginator->getCollection();
        $numbers = $this->queueNumbers(array_values($cases->map(fn (DispensaryCase $case): int => (int) $case->visit_id)->all()));
        $allergies = $this->allergies($actor, array_values($cases->map(fn (DispensaryCase $case): int => (int) $case->visit->patient_id)->unique()->all()));
        $mayPrint = $actor->can(DrugLabelService::PERMISSION);
        $mayPreview = $mayPrint || $actor->can(DrugLabelService::VIEW_PERMISSION);
        $now = now()->utc();

        return [
            'branchName' => $branch->name,
            'tab' => $tab,
            'search' => $search,
            'type' => $type,
            'doctor' => $doctorId === null ? '' : (string) $doctorId,
            'doctors' => array_map(fn (int $id, string $name): array => ['id' => (string) $id, 'name' => $name], array_keys($doctorOptions), array_values($doctorOptions)),
            'counts' => $counts,
            'canPrintLabels' => $mayPrint,
            'rows' => $cases->map(function (DispensaryCase $case) use ($numbers, $allergies, $branch, $mayPrint, $mayPreview, $now): array {
                // The latest handoff: the relation sorts attempts ascending, so the eager load uses reorder() above.
                $handoff = $case->handoffs->first();
                $received = CarbonImmutable::parse($case->received_at);
                $completed = $case->completed_at === null ? null : CarbonImmutable::parse($case->completed_at);
                $labels = $completed !== null && $handoff?->status === DispensaryHandoff::STATUS_COMPLETED && $mayPreview;

                return [
                    'publicId' => $case->public_id,
                    'queueNumber' => $numbers[$case->visit_id] ?? null,
                    'patientName' => $case->visit->patient->full_name,
                    'patientNumber' => $case->visit->patient->patient_number,
                    'visitNumber' => $case->visit->visit_number,
                    'caseType' => $case->case_type,
                    'status' => $case->status,
                    'doctorName' => $case->visit->assignedDoctor?->name,
                    'medicineCount' => (int) ($handoff?->getAttribute('given_count') ?? 0),
                    'receivedAt' => $received->setTimezone($branch->timezone)->format('g:i A'),
                    'waitingMinutes' => $completed === null ? max(0, (int) $received->diffInMinutes($now)) : null,
                    'completedAt' => $completed?->setTimezone($branch->timezone)->format('g:i A'),
                    'completedOn' => $completed?->setTimezone($branch->timezone)->format('j M Y'),
                    'caseUrl' => route('dispensary.show', $case),
                    // A finished case's labels: the CA reprints from the preview; the doctor's preview is view only.
                    'labelUrl' => $labels ? route('dispensary.labels', $case) : null,
                    'labelAction' => $labels ? ($mayPrint ? 'reprint' : 'view') : null,
                    'details' => [
                        'allergyStatus' => $allergies[$case->visit->patient_id]['status'] ?? PatientAllergyProfile::STATUS_UNKNOWN,
                        'allergies' => $allergies[$case->visit->patient_id]['names'] ?? [],
                        'items' => ($handoff->items ?? collect())->map(fn (DispensaryItem $item): array => [
                            'name' => trim($item->medicine_name_snapshot.' '.($item->strength_snapshot ?? '')),
                            'quantity' => $this->quantity($item->quantity_dispensed ?? $item->quantity_ordered),
                            'unit' => $item->unit_snapshot,
                        ])->values()->all(),
                    ],
                ];
            })->values()->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
        ];
    }

    /**
     * The doctors assigned to this tab's cases at the branch (id => name), for the Doctor filter.
     *
     * @param  Builder<DispensaryCase>  $tabQuery
     * @return array<int, string>
     */
    private function doctorOptions(Builder $tabQuery): array
    {
        $ids = Visit::query()->whereIn('id', (clone $tabQuery)->select('visit_id'))
            ->whereNotNull('assigned_doctor_user_id')->distinct()->pluck('assigned_doctor_user_id');

        return User::query()->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->map(fn ($name): string => (string) $name)->all();
    }

    /**
     * Each patient's allergy status and active allergen names, as the case page reads them (organisation scope).
     *
     * @param  list<int>  $patientIds
     * @return array<int, array{status: string, names: list<string>}>
     */
    private function allergies(User $actor, array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }
        $profiles = PatientAllergyProfile::query()->where('organisation_id', $actor->organisation_id)->whereIn('patient_id', $patientIds)->get(['id', 'patient_id', 'status']);
        $names = PatientAllergyRecord::query()->whereIn('patient_allergy_profile_id', $profiles->pluck('id'))->where('status', PatientAllergyRecord::STATUS_ACTIVE)->orderBy('id')
            ->get(['patient_allergy_profile_id', 'allergen_text'])->groupBy('patient_allergy_profile_id');
        $out = [];
        foreach ($profiles as $profile) {
            $list = [];
            foreach ($names->get($profile->id) ?? [] as $record) {
                $list[] = (string) $record->allergen_text;
            }
            $out[(int) $profile->patient_id] = ['status' => (string) $profile->status, 'names' => $list];
        }

        return $out;
    }

    /** "2.000" → "2", "2.500" → "2.5"; null stays null. */
    private function quantity(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return rtrim(rtrim((string) $value, '0'), '.');
    }

    /** @return Builder<DispensaryCase> */
    private function tabQuery(User $actor, Branch $branch, string $tab, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $query = DispensaryCase::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id);

        return match ($tab) {
            self::TAB_CHECK => $query->where('status', DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK),
            self::TAB_DONE => $query->where('status', DispensaryCase::STATUS_COMPLETED)->where('completed_at', '>=', $from)->where('completed_at', '<', $to),
            default => $query->whereIn('status', [DispensaryCase::STATUS_PENDING, DispensaryCase::STATUS_DISPENSING]),
        };
    }

    /**
     * Patient name, KP number or visit number; the same name match the Registration board uses.
     *
     * @param  Builder<DispensaryCase>  $query
     */
    private function search(Builder $query, string $term): void
    {
        if ($term === '') {
            return;
        }
        if (preg_match('/\AKP-\d{8}\z/i', $term) === 1) {
            $query->whereHas('visit.patient', fn ($q) => $q->where('patient_number', Str::upper($term)));

            return;
        }
        if (preg_match('/\AKPV-\d+\z/i', $term) === 1) {
            $query->whereHas('visit', fn ($q) => $q->where('visit_number', Str::upper($term)));

            return;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], Str::lower($term)).'%';
        $query->whereHas('visit.patient', fn ($q) => $q->whereRaw("search_name LIKE ? ESCAPE '\\'", [$like]));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} branch-local today, in UTC */
    private function today(Branch $branch): array
    {
        $start = CarbonImmutable::now($branch->timezone)->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }

    /**
     * The A-/B- number of each visit, from the same queue records the Registration board shows. Also used by the
     * "Waiting for doctor's check" list (CL3), so both pages show the same number.
     *
     * @param  list<int>  $visitIds
     * @return array<int, string>
     */
    public function queueNumbers(array $visitIds): array
    {
        if ($visitIds === []) {
            return [];
        }
        $out = [];
        foreach (QueueEntry::query()->whereIn('visit_id', $visitIds)->get(['visit_id', 'queue_number']) as $entry) {
            $out[(int) $entry->visit_id] = QueueNumberFormat::format((int) $entry->queue_number, QueueNumberFormat::CONSULTATION);
        }
        foreach (OtcQueueEntry::query()->whereIn('visit_id', $visitIds)->get(['visit_id', 'queue_number']) as $entry) {
            $out[(int) $entry->visit_id] = QueueNumberFormat::format((int) $entry->queue_number, QueueNumberFormat::OTC);
        }

        return $out;
    }
}
