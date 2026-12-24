<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\DispensaryPackDisplay;
use App\Domain\Clinical\Dispensary\Labels\DrugLabelService;
use App\Domain\Clinical\Dispensary\Models\DispensaryAllergyConfirmation;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Dispensary\Models\DispensaryItemBatchAllocation;
use App\Domain\Clinical\Dispensary\Models\DispensaryLabelPrint;
use App\Domain\Clinical\Dispensary\Models\DispensaryServiceLine;
use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\EncounterDiagnosis;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PatientAllergyRecord;
use App\Domain\Clinical\Models\TreatmentPlanMedicineOrder;
use App\Domain\Clinical\Models\TreatmentPlanServiceOrder;
use App\Domain\Clinical\Packages\CataloguePackage;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Models\MedicineCatalogueInventorySku;
use App\Domain\Organisation\Inventory\Services\InventoryAvailabilityService;
use App\Domain\Organisation\Inventory\Services\PackConversionReader;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Models\Patient;
use App\Domain\Patient\Models\PatientIdentifier;
use App\Domain\Patient\Services\PatientIdentityService;
use App\Domain\Patient\Services\VisitWhatsAppEligibility;
use App\Domain\Queue\Models\QueueCall;
use App\Domain\Queue\Models\QueueEntry;
use App\Domain\Queue\QueueNumberFormat;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineWarnings;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitReasonService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DispensaryDirectoryService
{
    public function __construct(private BranchAccessService $branches, private InventoryAvailabilityService $availability, private VisitReasonService $visitReasons, private DispensaryAllergyMatcher $allergyMatcher, private PackConversionReader $packConversions) {}

    /**
     * @param  array<string, mixed>  $criteria
     * @return array<string, mixed>
     */
    public function board(User $actor, array $criteria): array
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $this->canView($actor), 404);
        $query = $this->boardQuery($actor, $branch, $criteria)
            ->with(['visit.patient:id,organisation_id,patient_number,full_name,mobile_phone', 'visit.assignedDoctor:id,name', 'visit.reasonAssignments.reason:id,public_id,name', 'handoffs' => fn ($q) => $q->where('status', DispensaryHandoff::STATUS_OPEN)->withCount('items')]);
        $paginator = $query->latest('received_at')->paginate(25, page: (int) ($criteria['page'] ?? 1));

        // The board row shows the visit's queue number, as on every other tab.
        $numbers = app(DispensaryListService::class)->queueNumbers(array_values($paginator->getCollection()->map(fn (DispensaryCase $case): int => (int) $case->visit_id)->all()));

        return ['data' => $paginator->getCollection()->map(function (DispensaryCase $case) use ($actor, $branch, $numbers): array {
            $visit = $case->visit;
            $handoff = $case->handoffs->first();

            $receivedAt = CarbonImmutable::parse($case->received_at);

            return ['canWhatsapp' => VisitWhatsAppEligibility::allows($actor, $visit, $branch), 'visitNumber' => $visit->visit_number, 'patientNumber' => $visit->patient->patient_number, 'patientName' => $visit->patient->full_name, 'visitType' => $visit->visit_type, 'registeredAt' => $receivedAt->setTimezone($branch->timezone)->format('H:i'), 'visitReasonExcerpt' => ($summary = $this->visitReasons->summary($visit)) ? Str::limit($summary, 80) : null, 'doctorName' => $visit->assignedDoctor?->name, 'panelNote' => $visit->coverage_type === 'panel' ? $visit->coverage_panel_note : null, 'coverageLabel' => $visit->coverage_type === 'panel' ? $visit->coverage_panel_name_snapshot : 'Self-pay', 'priority' => $visit->priority, 'status' => $visit->status, 'queueNumber' => $numbers[(int) $visit->id] ?? null, 'queueStatus' => 'removed', 'durationMinutes' => max(0, (int) $receivedAt->diffInMinutes(now()->utc())), 'visitLockVersion' => $visit->lock_version, 'queueLockVersion' => null, 'dispensaryStatus' => $case->status, 'medicineCount' => (int) $handoff->getAttribute('items_count'), 'dispensaryUrl' => route('dispensary.show', $case), 'can' => ['viewPatient' => false, 'update' => false, 'cancel' => false, 'sendToWaiting' => false, 'call' => false, 'openConsultation' => false, 'openDispensary' => true]];
        })->values(), 'total' => $paginator->total(), 'currentPage' => $paginator->currentPage(), 'lastPage' => $paginator->lastPage()];
    }

    /** @param array<string, mixed> $criteria */
    public function boardCount(User $actor, Branch $branch, array $criteria): ?int
    {
        if (! $this->canView($actor)) {
            return null;
        }

        return $this->boardQuery($actor, $branch, $criteria)->count();
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @return Builder<DispensaryCase>
     */
    private function boardQuery(User $actor, Branch $branch, array $criteria): Builder
    {
        // The badge intentionally ignores dates and advanced filters, exactly like this list.
        $query = DispensaryCase::query()->where('dispensary_cases.organisation_id', $actor->organisation_id)->where('dispensary_cases.branch_id', $branch->id)->whereIn('dispensary_cases.status', [DispensaryCase::STATUS_PENDING, DispensaryCase::STATUS_DISPENSING, DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK]);
        $term = trim((string) ($criteria['patient_query'] ?? ''));
        if ($term !== '') {
            $query->whereHas('visit.patient', fn ($q) => preg_match('/\AKP-\d{8}\z/i', $term) === 1 ? $q->where('patient_number', Str::upper($term)) : $q->whereRaw("search_name LIKE ? ESCAPE '\\'", ['%'.$this->escapeLike(Str::lower($term)).'%']));
        }
        if (filled($criteria['doctor_id'] ?? null)) {
            $query->whereHas('visit', fn ($q) => $q->where('assigned_doctor_user_id', (int) $criteria['doctor_id']));
        }

        return $query;
    }

    /** @return array<string,mixed> */
    public function detail(User $actor, DispensaryCase $case): array
    {
        $branch = $this->viewableBranch($actor, $case);
        if ($case->status === DispensaryCase::STATUS_COMPLETED) {
            $case->load('visit.patient:id,patient_number,full_name');

            return [
                'status' => DispensaryCase::STATUS_COMPLETED,
                'patient' => ['patientNumber' => $case->visit->patient->patient_number, 'name' => $case->visit->patient->full_name],
                'visit' => ['visitNumber' => $case->visit->visit_number],
                'completedAt' => $case->completed_at === null ? null : CarbonImmutable::parse($case->completed_at)->setTimezone($branch->timezone)->format('j M Y, g:i A'),
            ];
        }
        $case->load(['visit.patient:id,patient_number,full_name', 'visit.assignedDoctor:id,name', 'encounter', 'treatmentPlan', 'handoffs' => fn ($q) => $q->where('status', DispensaryHandoff::STATUS_OPEN)->with(['items.allocations.batch:id,public_id,batch_number,expiry_date', 'items.exceptions'])]);
        $handoff = $case->handoffs->first();
        abort_unless($handoff !== null, 404);
        $profile = PatientAllergyProfile::query()->where('organisation_id', $actor->organisation_id)->where('patient_id', $case->visit->patient_id)->first();

        $firstItem = $handoff->items->first();
        $activeAllergies = $this->activeAllergyRecords($profile);
        $catalogue = MedicineCatalogueItem::query()->where('organisation_id', $actor->organisation_id)->whereIn('id', $handoff->items->pluck('medicine_catalogue_item_id')->unique())->get(['id', 'public_id', 'display_name', 'generic_name', 'allergy_groups', 'allergy_aliases'])->keyBy('id');

        $ownsDispensingCase = $case->status === DispensaryCase::STATUS_DISPENSING && $case->current_handler_user_id === $actor->id;
        $packs = DispensaryPackDisplay::forItems($handoff->items);

        // Clinic operation (20 Dec 2026, from the prototype): each line says whether its label was printed.
        $printed = DispensaryLabelPrint::query()->where('dispensary_case_id', $case->id)->pluck('dispensary_item_id')->flip()->all();

        return ['publicId' => $case->public_id, 'status' => $case->status, 'lockVersion' => $case->lock_version, 'receivedAt' => CarbonImmutable::parse($case->received_at)->setTimezone($branch->timezone)->toIso8601String(), 'patient' => ['patientNumber' => $case->visit->patient->patient_number, 'name' => $case->visit->patient->full_name], 'visit' => ['visitNumber' => $case->visit->visit_number], 'doctor' => $case->visit->assignedDoctor?->name, 'allergySafety' => ['allergies' => $profile ? $profile->allergyRecords()->where('status', 'active')->orderBy('id')->get(['allergen_text', 'reaction_text', 'severity'])->map(fn ($a): array => ['allergen' => $a->allergen_text, 'reaction' => $a->reaction_text, 'severity' => $a->severity])->values()->all() : [], 'status' => $profile ? $profile->status : PatientAllergyProfile::STATUS_UNKNOWN, 'profileVersion' => $profile?->lock_version, 'reviewedAt' => $profile?->reviewed_at?->setTimezone($branch->timezone)->toIso8601String(), 'isCurrent' => $profile !== null && $firstItem !== null && $profile->lock_version === $firstItem->allergy_profile_version_validated], 'items' => $handoff->items->map(function (DispensaryItem $item) use ($actor, $case, $activeAllergies, $catalogue, $packs, $printed): array {
            $mapping = MedicineCatalogueInventorySku::query()->where('organisation_id', $actor->organisation_id)->where('medicine_catalogue_item_id', $item->medicine_catalogue_item_id)->where('is_active', true)->with('sku')->first();

            return ['publicId' => $item->public_id, 'lockVersion' => $item->lock_version, 'medicinePublicId' => $catalogue->get($item->medicine_catalogue_item_id)?->public_id, 'name' => $item->medicine_name_snapshot, 'code' => $item->medicine_code_snapshot, 'strength' => $item->strength_snapshot, 'dosageForm' => $item->dosage_form_snapshot, 'unit' => $item->unit_snapshot, 'quantityOrdered' => $item->quantity_ordered, 'quantityDispensed' => $item->quantity_dispensed, 'packsDispensed' => $packs[$item->id]['packs'] ?? null, 'packText' => $packs[$item->id]['text'] ?? null, 'packConversion' => $mapping ? $this->packConversion($actor, $mapping->inventory_sku_id) : null, 'status' => $item->status, 'reason' => $item->reason, 'dosage' => $item->effective('dosage'), 'frequency' => $item->effective('frequency'), 'duration' => $item->effective('duration'), 'route' => $item->effective('route'), 'instruction' => $item->effective('administration_instruction'), 'precaution' => $item->effective('precaution'), 'source' => $item->source, 'changeState' => $item->change_state, 'original' => ['quantity' => $item->quantity_ordered, 'dosage' => $item->dosage, 'frequency' => $item->frequency, 'duration' => $item->duration, 'route' => $item->route, 'instruction' => $item->administration_instruction, 'precaution' => $item->precaution], 'sku' => $mapping ? ['publicId' => $mapping->sku->public_id, 'unit' => $mapping->sku->dispensing_unit] : null, 'availability' => $mapping ? $this->availability->forSku($actor, $mapping->inventory_sku_id, $case->branch_id, dispensaryOnly: true) : [], 'allocations' => $item->allocations->map(fn (DispensaryItemBatchAllocation $a): array => $this->allocationProjection($a))->values()->all(), 'exception' => $item->exceptions->whereIn('status', ['awaiting_acknowledgement', 'acknowledged'])->last()?->only(['public_id', 'status', 'proposed_quantity_dispensed']), 'allergyMatches' => $matches = $this->allergyMatchesFor($activeAllergies, [$item->medicine_name_snapshot, ...($catalogue->get($item->medicine_catalogue_item_id)?->allergyMatchTerms() ?? [])]), 'allergyUnconfirmed' => $this->hasUnconfirmedMatch($item, $activeAllergies, $matches), 'labelPrinted' => isset($printed[$item->id])];
        })->values(), 'services' => DispensaryServiceLine::query()->where('dispensary_handoff_id', $handoff->id)->orderBy('id')->get()->map(fn (DispensaryServiceLine $line): array => ['publicId' => $line->public_id, 'lockVersion' => $line->lock_version, 'name' => $line->service_name_snapshot, 'code' => $line->service_code_snapshot, 'unit' => $line->unit_snapshot, 'quantityOrdered' => $line->quantity_ordered, 'quantityPerformed' => $line->quantity_performed, 'disposition' => $line->disposition, 'instruction' => $line->effectiveInstruction(), 'source' => $line->source, 'changeState' => $line->change_state, 'original' => ['quantity' => $line->doctor_quantity_performed, 'instruction' => $line->clinical_instruction]])->values(), 'caseType' => $case->case_type, 'otc' => $case->case_type === DispensaryCase::TYPE_OTC ? ['allergyStatement' => $handoff->otc_allergy_statement, 'allergyConfirmed' => $handoff->otc_allergy_confirmed_at !== null] : null, 'allergyQuestion' => ['statement' => $handoff->otc_allergy_statement, 'required' => $case->case_type === DispensaryCase::TYPE_OTC || app(DispensarySettingsService::class)->allergyQuestionRequired($branch)], 'can' => ['start' => $actor->can('dispensary.start.branch') && $case->status === DispensaryCase::STATUS_PENDING, 'update' => $actor->can('dispensary.update.branch') && $ownsDispensingCase, 'complete' => $actor->can('dispensary.complete.branch') && $ownsDispensingCase, 'addOtcAllergy' => $case->case_type === DispensaryCase::TYPE_OTC && $actor->can('allergies.record_otc.branch') && $ownsDispensingCase, 'return' => $actor->can('dispensary.return_to_doctor.branch') && $case->case_type !== DispensaryCase::TYPE_OTC && in_array($case->status, [DispensaryCase::STATUS_PENDING, DispensaryCase::STATUS_DISPENSING], true)], 'doctorCheck' => $this->doctorCheck($actor, $case, $branch), 'packages' => $this->packages($case, $handoff), 'bill' => $this->billPreview($actor, $case, $handoff)];
    }

    /**
     * DSP-23: what the case page needs for the doctor's check. `required` turns Complete into "Send to doctor for
     * check" (the server reads the switch again under lock); `canCheck` offers a CA Supervisor Verify and Send back.
     *
     * @return array<string, mixed>|null
     */
    private function doctorCheck(User $actor, DispensaryCase $case, Branch $branch): ?array
    {
        if ($case->case_type === DispensaryCase::TYPE_OTC) {
            return null;
        }
        $waiting = $case->status === DispensaryCase::STATUS_AWAITING_DOCTOR_CHECK;
        $directory = app(DispensaryDoctorCheckDirectory::class);
        $mayOverride = $actor->hasRole('ca_supervisor') && $actor->can('dispensary.doctor_check.override.branch');
        $prepared = $case->sent_for_check_by_user_id === $actor->id || $case->current_handler_user_id === $actor->id;

        return [
            // Owner, 23 Dec 2026: the doctor's check is removed; only cases already waiting still show it.
            'required' => $waiting,
            'waiting' => $waiting,
            'sentAt' => $waiting ? $directory->time($case->sent_for_check_at, $branch) : null,
            'sentBy' => $waiting ? User::query()->whereKey($case->sent_for_check_by_user_id)->value('name') : null,
            'sentBack' => $directory->latestSendBack($case, $branch),
            'supervisorCheck' => $directory->supervisorCheck($case, $branch),
            'canCheck' => $waiting && $mayOverride && ! $prepared,
            // Only someone who could otherwise check instead is told why they can't.
            'preparedByYou' => $waiting && $mayOverride && $prepared,
        ];
    }

    /** @return array<string, mixed> */
    public function labels(User $actor, DispensaryCase $case, ?string $itemPublicId = null): array
    {
        return app(DrugLabelService::class)->preview($actor, $case, $itemPublicId);
    }

    /**
     * DSP-2: the label preview with the screen-only batch notes beside it.
     *
     * @return array{labels: array<string, mixed>, batchNotes: list<array{name: string, previewUrl: string, note: string}>, reprints: list<string>}
     */
    public function labelsWithBatchNotes(User $actor, DispensaryCase $case, ?string $itemPublicId = null): array
    {
        return app(DrugLabelService::class)->previewWithBatchNotes($actor, $case, $itemPublicId);
    }

    /**
     * DSP-6: log a print after the fresh check; returns the preview URLs printed before.
     *
     * @return list<string>
     */
    public function recordLabelPrint(User $actor, DispensaryCase $case, ?string $itemPublicId, string $token, int $branchId): array
    {
        return app(DrugLabelService::class)->recordPrint($actor, $case, $itemPublicId, $token, $branchId);
    }

    /**
     * DSP-26: who may read the Dispensary pages. The CA's check (view permission and a dispensary role) or the
     * Resident Doctor's view-only permission. Used only by read paths (board, detail); every write path and the
     * print log keep authorizedBranch(), so a viewer can never reach one through this gate (Hakim).
     */
    public static function canView(User $actor): bool
    {
        return ($actor->can('dispensary.view.branch') && $actor->hasAnyRole(['ca', 'ca_supervisor', 'medical_assistant']))
            || $actor->can(DrugLabelService::VIEW_PERMISSION);
    }

    /**
     * CL3 (demo PharmacyCase): read-only facts for the open case page, under the same view check as detail(): the
     * patient's age in whole years on the branch's today (null when the date of birth is not recorded), how the visit
     * pays (Self-pay, or Panel with the visit's own Panel name snapshot, as the Registration board shows it), the
     * queue number, and the latest call of this visit to the dispensary on the TV (time, number and room; a call
     * record holds no patient data).
     *
     * @return array{ageYears: ?int, coverage: string, queueNumber: ?string, lastCall: array{at: string, number: string, room: ?string}|null}
     */
    public function caseFacts(User $actor, DispensaryCase $case, bool $forPayment = false): array
    {
        $branch = $this->viewableBranch($actor, $case, $forPayment);
        $visit = $case->visit()->firstOrFail();
        $today = CarbonImmutable::now($branch->timezone)->startOfDay();
        // Read directly: detail() loads the patient without the date of birth.
        $patient = Patient::query()->whereKey($visit->patient_id)->first(['id', 'date_of_birth', 'sex', 'mobile_phone']);
        $birth = $patient?->date_of_birth;
        $identifier = PatientIdentifier::query()->where('patient_id', $visit->patient_id)->orderBy('id')->first();
        $panel = $visit->coverage_panel_name_snapshot;
        $numbers = app(DispensaryListService::class)->queueNumbers([(int) $visit->id]);

        $entryId = QueueEntry::query()->where('visit_id', $visit->id)->value('id');
        $call = $entryId === null ? null : QueueCall::query()
            ->where('organisation_id', $case->organisation_id)->where('branch_id', $branch->id)
            ->where('queue_entry_id', $entryId)->where('service', QueueCall::SERVICE_DISPENSARY)
            ->orderByDesc('called_at')->orderByDesc('id')->first();

        return [
            // The date of birth is a calendar date: read it in the branch zone, so the birthday itself counts the full year.
            'ageYears' => $birth === null ? null : (int) CarbonImmutable::parse((string) $birth, $branch->timezone)->startOfDay()->diffInYears($today, true),
            'coverage' => $visit->coverage_type === 'panel' ? ($panel ? 'Panel · '.$panel : 'Panel') : 'Self-pay',
            'queueNumber' => $numbers[$visit->id] ?? null,
            // Clinic operation (owner, 20 Dec 2026, from the prototype): the patient panel. Identity and phone are masked
            // as on the patient directory; the diagnosis shows to the clinical roles and the dispensing staff only.
            'sex' => $patient?->sex,
            'identity' => $identifier ? app(PatientIdentityService::class)->maskIdentifier($identifier->identifier_type, $identifier->normalized_value) : null,
            'phone' => app(PatientIdentityService::class)->maskPhone($patient?->mobile_phone),
            'memberReference' => $visit->coverage_type === 'panel' ? $visit->coverage_member_reference : null,
            'visitReason' => $this->visitReasons->summary($visit),
            'diagnosis' => $this->diagnosisFor($actor, $case),
            // Owner decision (20 Dec 2026, card A): the dispensing staff see the doctor's clinical note too.
            'doctorNote' => $this->clinicalAllowed($actor, $case) ? ClinicalEncounter::query()->whereKey($case->clinical_encounter_id)->value('clinical_note') : null,
            'lastCall' => $call === null ? null : [
                'at' => CarbonImmutable::parse($call->called_at)->setTimezone($branch->timezone)->format('g:i A'),
                'number' => QueueNumberFormat::format((int) $call->queue_number, (string) $call->queue_series),
                'room' => $call->room_name,
            ],
        ];
    }

    /**
     * Clinic operation (owner, 20 Dec 2026, from the prototype): the patient panel of the "Dispense and pay" pop-up on
     * the Billing page, from the visit's latest dispensing case. Same view check and same facts as the case page, plus
     * the active allergies and the doctor. Null when the visit has no case or the viewer may not open dispensing.
     *
     * @return array<string, mixed>|null
     */
    public function billingFacts(User $actor, Visit $visit): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        // Billing page 3 (owner, 24 Dec 2026): whoever takes the payment (payments.add.branch, e.g. the Finance Officer)
        // sees the same patient panel; the diagnosis and doctor's note still follow clinicalAllowed().
        $payer = $actor->can('payments.add.branch');
        if ((! self::canView($actor) && ! $payer) || $branch === null || $visit->branch_id !== $branch->id) {
            return null;
        }
        $case = DispensaryCase::query()->where('organisation_id', $actor->organisation_id)->where('visit_id', $visit->id)->latest('id')->first();
        if ($case === null) {
            return null;
        }
        $profile = PatientAllergyProfile::query()->where('organisation_id', $actor->organisation_id)->where('patient_id', $visit->patient_id)->first();

        return $this->caseFacts($actor, $case, $payer) + [
            'allergies' => $this->activeAllergyRecords($profile)->map(fn ($a): string => (string) $a->allergen_text)->values()->all(),
            'allergyStatus' => $profile->status ?? PatientAllergyProfile::STATUS_UNKNOWN,
            'doctor' => $visit->assignedDoctor()->value('name'),
        ];
    }

    /**
     * Clinic operation (owner, 20 Dec 2026, from the prototype): the bill total and who pays each medicine. Amounts show
     * only to those who may see bill lines (never the doctor's item prices, PNL-26b); who pays shows to everyone.
     *
     * @return array<string, mixed>
     */
    private function billPreview(User $actor, DispensaryCase $case, DispensaryHandoff $handoff): array
    {
        $preview = app(DispensingBillPreview::class)->forHandoff($case, $handoff);
        $amounts = $actor->can('billing.view.branch') || $actor->can('billing.lines.view.branch');
        $ids = DispensaryItem::query()->whereIn('id', array_keys($preview['items']))->pluck('public_id', 'id');
        $items = [];
        foreach ($preview['items'] as $id => $line) {
            $items[(string) $ids[$id]] = [...$line, 'amountSen' => $amounts ? $line['amountSen'] : null];
        }

        return ['showAmounts' => $amounts, 'totalSen' => $amounts ? $preview['totalSen'] : null, 'panelSen' => $amounts ? $preview['panelSen'] : null,
            'patientSen' => $amounts ? $preview['patientSen'] : null, 'overLimitSen' => $amounts ? $preview['overLimitSen'] : null,
            'limitSen' => $amounts ? $preview['limitSen'] : null, 'partial' => $preview['partial'], 'panelName' => $preview['panelName'], 'items' => $items];
    }

    /** Owner decision (20 Dec 2026, card A): whoever may open the case sees its diagnosis and clinical note. */
    private function clinicalAllowed(User $actor, DispensaryCase $case): bool
    {
        return $case->clinical_encounter_id !== null && ($actor->can('dispensary.view.branch') || $actor->can('encounters.view.own') || $actor->can('consultations.view_readonly.organisation'));
    }

    /** The doctor's diagnoses for the case's consultation, primary first; null on an OTC case or without the right to see them. */
    private function diagnosisFor(User $actor, DispensaryCase $case): ?string
    {
        if (! $this->clinicalAllowed($actor, $case)) {
            return null;
        }
        $texts = EncounterDiagnosis::query()->where('clinical_encounter_id', $case->clinical_encounter_id)->where('organisation_id', $case->organisation_id)
            ->orderByDesc('is_primary')->orderBy('position')->pluck('diagnosis_text');

        return $texts->isEmpty() ? null : $texts->implode(', ');
    }

    private function viewableBranch(User $actor, DispensaryCase $case, bool $forPayment = false): Branch
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && (self::canView($actor) || ($forPayment && $actor->can('payments.add.branch'))) && $case->organisation_id === $actor->organisation_id && $case->branch_id === $branch->id, 404);

        return $branch;
    }

    /**
     * PNL-MED-3: the case's medicines and the quantities being typed, against the visit Panel's medicine list.
     * Warns only. Amounts show to those who may see bill lines.
     *
     * @param  array<mixed>  $lines  validated by CheckPanelMedicinesRequest
     * @return list<array{key: string, rule: string, text: string}>
     */
    public function panelMedicineWarnings(User $actor, DispensaryCase $case, array $lines): array
    {
        $this->authorizedBranch($actor, $case);
        abort_unless($actor->can('dispensary.update.branch'), 403);

        return app(PanelMedicineWarnings::class)->check($case->visit, PanelMedicineWarnings::linesFrom((int) $actor->organisation_id, $lines),
            $actor->can('billing.view.branch') || $actor->can('billing.lines.view.branch'));
    }

    private function authorizedBranch(User $actor, DispensaryCase $case): Branch
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless($branch && $actor->can('dispensary.view.branch') && $actor->hasAnyRole(['ca', 'ca_supervisor', 'medical_assistant']) && $case->organisation_id === $actor->organisation_id && $case->branch_id === $branch->id, 404);

        return $branch;
    }

    /**
     * DSP-1: the patient's active allergy records, read only, for the possible-match warning.
     *
     * @return Collection<int, PatientAllergyRecord>
     */
    private function activeAllergyRecords(?PatientAllergyProfile $profile): Collection
    {
        if (! $profile) {
            return collect();
        }

        return PatientAllergyRecord::query()->where('patient_allergy_profile_id', $profile->id)->where('organisation_id', $profile->organisation_id)->where('status', PatientAllergyRecord::STATUS_ACTIVE)->orderBy('id')->get();
    }

    /**
     * DSP-1: matched records for one medicine, as the warning shows them. The domain service repeats
     * the same match under lock when the CA saves; this projection is only a usability aid.
     *
     * @param  Collection<int, PatientAllergyRecord>  $records
     * @param  array<int, string|null>  $medicineNames
     * @return list<array{publicId: string, allergen: string}>
     */
    private function allergyMatchesFor(Collection $records, array $medicineNames): array
    {
        return array_map(fn (PatientAllergyRecord $record): array => ['publicId' => $record->public_id, 'allergen' => $record->allergen_text], $this->allergyMatcher->matches($records, $medicineNames));
    }

    /**
     * DSP-5: a saved line that matches an allergy recorded after it was saved has no confirmation yet; the page
     * then lets the CA tick and save the line again, and Complete refuses until it is done.
     *
     * @param  Collection<int, PatientAllergyRecord>  $records
     * @param  list<array{publicId: string, allergen: string}>  $matches
     */
    private function hasUnconfirmedMatch(DispensaryItem $item, Collection $records, array $matches): bool
    {
        $ids = $records->whereIn('public_id', array_column($matches, 'publicId'))->pluck('id')->all();
        if ($ids === []) {
            return false;
        }

        return DispensaryAllergyConfirmation::query()->where('dispensary_item_id', $item->id)->whereIn('patient_allergy_record_id', $ids)->distinct()->count('patient_allergy_record_id') < count($ids);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * DS-01a: medicines the CA may add to this case: active catalogue items with a mapped SKU, with
     * the dispensary stock that could be allocated. Read only; the domain service re-checks on add.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchMedicines(User $actor, DispensaryCase $case, string $query): array
    {
        $this->authorizedBranch($actor, $case);
        abort_unless($actor->can('dispensary.update.branch'), 403);
        $term = '%'.$this->escapeLike(Str::lower(trim($query))).'%';
        $patientId = $case->visit()->value('patient_id');
        $activeAllergies = $this->activeAllergyRecords(PatientAllergyProfile::query()->where('organisation_id', $actor->organisation_id)->where('patient_id', $patientId)->first());

        $medicines = MedicineCatalogueItem::query()
            ->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->where(fn ($q) => $q->whereRaw("LOWER(display_name) LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("LOWER(code) LIKE ? ESCAPE '\\'", [$term]))
            ->orderBy('display_name')->orderBy('id')->limit(15)->get();

        return $this->medicineResults($actor, $case, $medicines, $activeAllergies);
    }

    /**
     * DSP-12 (B.E.R.N.I.S.S for the owner, 2026-11-06): the active catalogue medicines whose active stock mapping is the
     * scanned SKU, shaped exactly like a name search. Find only: nothing is added or saved; the CA still chooses the
     * batch and quantity and presses Add, and the domain service re-checks everything on add.
     *
     * @return array<int, array<string, mixed>>
     */
    public function medicinesForSku(User $actor, DispensaryCase $case, string $skuPublicId): array
    {
        $this->authorizedBranch($actor, $case);
        abort_unless($actor->can('dispensary.update.branch'), 403);
        $patientId = $case->visit()->value('patient_id');
        $activeAllergies = $this->activeAllergyRecords(PatientAllergyProfile::query()->where('organisation_id', $actor->organisation_id)->where('patient_id', $patientId)->first());
        $skuId = InventorySku::query()->where('organisation_id', $actor->organisation_id)->where('public_id', $skuPublicId)->value('id');
        if ($skuId === null) {
            return [];
        }
        $medicineIds = MedicineCatalogueInventorySku::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->where('inventory_sku_id', $skuId)->pluck('medicine_catalogue_item_id');
        $medicines = MedicineCatalogueItem::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->whereIn('id', $medicineIds)->orderBy('display_name')->orderBy('id')->limit(15)->get();

        return $this->medicineResults($actor, $case, $medicines, $activeAllergies, (int) $skuId);
    }

    /**
     * A scan passes its SKU so the result always carries the scanned stock mapping (Hakim, DSP-12).
     *
     * @param  Collection<int, MedicineCatalogueItem>  $medicines
     * @param  Collection<int, mixed>  $activeAllergies
     * @return array<int, array<string, mixed>>
     */
    private function medicineResults(User $actor, DispensaryCase $case, Collection $medicines, Collection $activeAllergies, ?int $skuId = null): array
    {
        return $medicines
            ->map(function (MedicineCatalogueItem $medicine) use ($actor, $case, $activeAllergies, $skuId): ?array {
                $mapping = MedicineCatalogueInventorySku::query()->where('organisation_id', $actor->organisation_id)->where('medicine_catalogue_item_id', $medicine->id)->where('is_active', true)
                    ->when($skuId !== null, fn ($q) => $q->where('inventory_sku_id', $skuId))->with('sku')->first();

                return $mapping ? [
                    'publicId' => $medicine->public_id, 'name' => $medicine->display_name, 'code' => $medicine->code, 'strength' => $medicine->strength_text,
                    'unit' => $medicine->order_unit, 'sku' => ['publicId' => $mapping->sku->public_id, 'unit' => $mapping->sku->dispensing_unit],
                    'packConversion' => $this->packConversion($actor, $mapping->inventory_sku_id),
                    'availability' => $this->availability->forSku($actor, $mapping->inventory_sku_id, $case->branch_id, dispensaryOnly: true),
                    'allergyMatches' => $this->allergyMatchesFor($activeAllergies, $medicine->allergyMatchTerms()),
                ] : null;
            })->filter()->values()->all();
    }

    /**
     * DSP-24: the SKU's current checked STK-52 pack conversion, which the quantity box offers as "Bottles". The save
     * sends back its public id and version, and the server refuses a save when either has changed.
     *
     * @return array{publicId: string, version: int, packUnit: string, basePerPack: int, baseUnit: string}|null
     */
    private function packConversion(User $actor, int $skuId): ?array
    {
        $conversion = $this->packConversions->checkedFor((int) $actor->organisation_id, $skuId);

        return $conversion === null ? null : ['publicId' => $conversion->publicId, 'version' => $conversion->version, 'packUnit' => $conversion->packUnit, 'basePerPack' => $conversion->basePerPack, 'baseUnit' => $conversion->baseUnit];
    }

    /**
     * DSP-20: the batch number and expiry let scan to check compare a GS1 box with the line's saved batches.
     *
     * @return array{locationPublicId: ?string, skuPublicId: ?string, batchPublicId: ?string, batchNumber: ?string, expiryDate: ?string, quantity: mixed}
     */
    private function allocationProjection(DispensaryItemBatchAllocation $allocation): array
    {
        $batch = $allocation->batch;

        return [
            'locationPublicId' => $allocation->location?->public_id,
            'skuPublicId' => $allocation->sku?->public_id,
            'batchPublicId' => $batch?->public_id,
            'batchNumber' => $batch?->batch_number,
            'expiryDate' => $batch?->expiry_date ? CarbonImmutable::parse($batch->expiry_date)->toDateString() : null,
            'quantity' => $allocation->quantity,
        ];
    }

    /**
     * DS-01a-services: services the CA may add to this case. Read only; the domain service re-checks on add.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchServices(User $actor, DispensaryCase $case, string $query): array
    {
        $this->authorizedBranch($actor, $case);
        abort_unless($actor->can('dispensary.update.branch'), 403);
        $term = '%'.$this->escapeLike(Str::lower(trim($query))).'%';

        return ClinicalServiceCatalogueItem::query()
            ->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->where(fn ($q) => $q->whereRaw("LOWER(display_name) LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("LOWER(code) LIKE ? ESCAPE '\\'", [$term]))
            ->orderBy('display_name')->orderBy('id')->limit(15)
            ->get(['public_id', 'code', 'display_name', 'order_unit'])
            ->map(fn (ClinicalServiceCatalogueItem $service): array => ['publicId' => $service->public_id, 'name' => $service->display_name, 'code' => $service->code, 'unit' => $service->order_unit])
            ->values()->all();
    }

    /**
     * PKG-4b (owner, 14 Dec 2026): the packages the doctor ordered on a Self-pay visit, with the quantity each line must
     * reach. A package is all or nothing on the bill, so the CA is told what giving less does.
     *
     * @return array<int, array{name: string, items: list<array{publicId: string, kind: string, name: string, quantity: string}>}>
     */
    private function packages(DispensaryCase $case, DispensaryHandoff $handoff): array
    {
        if ($case->visit->coverage_type !== 'self_pay') {
            return [];
        }
        $medicines = $handoff->items->whereNotNull('treatment_plan_medicine_order_id');
        $services = DispensaryServiceLine::query()->where('dispensary_handoff_id', $handoff->id)->whereNotNull('treatment_plan_service_order_id')->orderBy('id')->get();
        $medicineMarks = TreatmentPlanMedicineOrder::query()->whereIn('id', $medicines->pluck('treatment_plan_medicine_order_id'))->whereNotNull('catalogue_package_id')->pluck('catalogue_package_id', 'id');
        $serviceMarks = TreatmentPlanServiceOrder::query()->whereIn('id', $services->pluck('treatment_plan_service_order_id'))->whereNotNull('catalogue_package_id')->pluck('catalogue_package_id', 'id');
        $packages = CataloguePackage::query()->where('organisation_id', $case->organisation_id)->where('is_active', true)
            ->whereIn('id', $medicineMarks->merge($serviceMarks)->unique()->values())->with('items')->orderBy('id')->get();

        return $packages->map(fn (CataloguePackage $package): array => ['name' => $package->display_name, 'items' => [
            ...$medicines->filter(fn (DispensaryItem $item): bool => $medicineMarks->get($item->treatment_plan_medicine_order_id) === $package->id)
                ->map(fn (DispensaryItem $item): array => ['publicId' => $item->public_id, 'kind' => 'medicine', 'name' => $item->medicine_name_snapshot,
                    'quantity' => (string) $package->items->firstWhere('medicine_catalogue_item_id', $item->medicine_catalogue_item_id)?->quantity])->values()->all(),
            ...$services->filter(fn (DispensaryServiceLine $line): bool => $serviceMarks->get($line->treatment_plan_service_order_id) === $package->id)
                ->map(fn (DispensaryServiceLine $line): array => ['publicId' => $line->public_id, 'kind' => 'service', 'name' => $line->service_name_snapshot,
                    'quantity' => (string) $package->items->firstWhere('clinical_service_catalogue_item_id', $line->clinical_service_catalogue_item_id)?->quantity])->values()->all(),
        ]])->values()->all();
    }
}
