<?php

namespace App\Domain\Visit\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Clinical\Dispensary\DispensaryPackDisplay;
use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Dispensary\Models\DispensaryServiceLine;
use App\Domain\Clinical\Documents\MedicalCertificateDirectory;
use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\EncounterDiagnosis;
use App\Domain\Clinical\Models\ServiceDelivery;
use App\Domain\Clinical\Models\TreatmentPlan;
use App\Domain\Clinical\Models\TreatmentPlanMedicineOrder;
use App\Domain\Clinical\Models\TreatmentPlanServiceOrder;
use App\Domain\Patient\Services\ForeignPatientRule;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\InvoiceLine;
use App\Domain\Visit\Billing\Models\Payment;
use App\Domain\Visit\Billing\Models\PaymentAllocation;
use App\Domain\Visit\Billing\Review\BillingReviewService;
use App\Domain\Visit\Billing\Services\FinancialLedger;
use App\Domain\Visit\Billing\Services\InvoiceActivityService;
use App\Domain\Visit\Billing\Services\InvoiceAdjustmentService;
use App\Domain\Visit\Billing\Services\InvoiceBillToService;
use App\Domain\Visit\Billing\Services\InvoiceNoteService;
use App\Domain\Visit\Billing\Services\OutstandingBillService;
use App\Domain\Visit\Billing\Services\PanelClaimLink;
use App\Domain\Visit\Billing\Services\PanelInvoicePrinting;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * VH-01: read-only history of a completed visit, for every role that can see Registration and
 * Consultation (permission visits.history.view.branch). It reads existing records only and
 * changes nothing. Clinical content is shown to these roles by explicit owner decision
 * (2026-10-08); financial content is shown only to actors who already hold a billing view
 * permission, and invoice lines only to those who may see them on the billing page.
 */
class VisitHistoryService
{
    public function __construct(
        private BranchAccessService $branches,
        private VisitReasonService $reasons,
        private FinancialLedger $ledger,
    ) {}

    /** True when a Registration row should offer the history page. */
    public function available(User $actor, Visit $visit): bool
    {
        return $visit->status === Visit::STATUS_COMPLETED && $actor->can('visits.history.view.branch');
    }

    /**
     * INV-01: a separate financial projection. Never return the clinical-history payload
     * to the Invoice page; the existing history endpoint retains its authorised content.
     *
     * @return array<string, mixed>
     */
    public function invoiceDetail(User $actor, Visit $visit): array
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless(
            $branch !== null
                && $actor->can('visits.history.view.branch')
                && $visit->organisation_id === $actor->organisation_id
                && $visit->branch_id === $branch->id
                && $visit->status === Visit::STATUS_COMPLETED,
            404,
        );
        $visit->load('patient:id,organisation_id,patient_number,full_name,date_of_birth,sex');
        $canFinance = $actor->can('billing.view.branch') || $actor->can('billing.summary.branch');
        $canLines = $actor->can('billing.view.branch') || $actor->can('billing.lines.view.branch');
        $invoice = $canFinance ? Invoice::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('visit_id', $visit->id)
            ->where('status', '!=', 'draft')
            ->orderByDesc('id')->first() : null;

        return [
            'patient' => [
                'name' => $visit->patient->full_name,
                'patientNumber' => $visit->patient->patient_number,
                'age' => $this->age($visit->patient->date_of_birth, $branch->timezone),
                'sex' => $visit->patient->sex,
                'profileUrl' => $actor->can('patients.view.organisation')
                    ? '/patients/'.rawurlencode($visit->patient->patient_number) : null,
                // BIL-29: yes or no only; no identifier value or country. No SST is charged on it yet.
                'foreign' => app(ForeignPatientRule::class)->isForeign((int) $visit->organisation_id, (int) $visit->patient_id),
            ],
            'visit' => [
                'visitNumber' => $visit->visit_number,
                'branch' => $branch->name,
                'coverage' => $visit->coverage_type === 'panel' ? $visit->coverage_panel_name_snapshot : 'Self-pay',
                'registeredAt' => $visit->registered_at->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                'completedAt' => $visit->completed_at?->setTimezone($branch->timezone)->format('j M Y, g:i A'),
            ],
            'billTo' => app(InvoiceBillToService::class)->link($actor, $visit, $invoice),
            'notes' => app(InvoiceNoteService::class)->link($actor, $visit, $invoice),
            'financial' => $invoice ? $this->financial($actor, $visit, $invoice, $canLines, $branch->timezone) : null,
            'outstanding' => $canFinance ? app(OutstandingBillService::class)->summary($actor, $visit) : null,
            'canSeeFinancial' => $canFinance,
            'canSeeLines' => $canFinance && $canLines,
            'links' => [
                'back' => route('registration.index'),
                'consultation' => route('visits.history', $visit),
                'billing' => $actor->can('billing.view.branch') ? route('billing.show', $visit) : null,
                // BIL-37: the Resident Doctor's read-only bill of their own patient (the page itself shows no money).
                'billView' => $this->billView($actor, $visit, 'invoices'),
                'payments' => $canFinance ? route('billing.payments', $visit) : null,
                'activity' => app(InvoiceActivityService::class)->link($visit, $branch->id),
                // BIL-35: straight to the Panel claim, or Create claim, for Panel Claims users only.
                'panelClaim' => app(PanelClaimLink::class)->for($actor, $visit, $invoice, 'invoice'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function detail(User $actor, Visit $visit, ?Visit $consultationReturnVisit = null): array
    {
        $branch = $this->branches->activeBranch($actor);
        abort_unless(
            $branch !== null
                && $actor->can('visits.history.view.branch')
                && $visit->organisation_id === $actor->organisation_id
                && $visit->branch_id === $branch->id
                && $visit->status === Visit::STATUS_COMPLETED,
            404,
        );

        $visit->load([
            'patient:id,organisation_id,patient_number,full_name,date_of_birth,sex',
            'assignedDoctor:id,name',
        ]);
        $timezone = $branch->timezone;
        $encounter = ClinicalEncounter::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('visit_id', $visit->id)
            ->with(['attendingClinician:id,name', 'vitalObservation', 'diagnoses'])
            ->first();
        $plan = $encounter ? TreatmentPlan::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->where('clinical_encounter_id', $encounter->id)
            ->with(['medicineOrders', 'serviceOrders'])
            ->first() : null;

        $handoff = $this->completedHandoff($visit);

        $canFinance = $actor->can('billing.view.branch') || $actor->can('billing.summary.branch');
        $canLines = $actor->can('billing.view.branch') || $actor->can('billing.lines.view.branch');
        $invoice = $canFinance ? Invoice::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('visit_id', $visit->id)
            ->where('status', '!=', 'draft')
            ->orderByDesc('id')->first() : null;

        return [
            'patient' => [
                'name' => $visit->patient->full_name,
                'patientNumber' => $visit->patient->patient_number,
                'age' => $this->age($visit->patient->date_of_birth, $branch->timezone),
                'sex' => $visit->patient->sex,
                'profileUrl' => $actor->can('patients.view.organisation')
                    ? '/patients/'.rawurlencode($visit->patient->patient_number) : null,
            ],
            'visit' => [
                'visitNumber' => $visit->visit_number,
                'type' => $visit->visit_type,
                'branch' => $branch->name,
                'doctor' => $visit->assignedDoctor?->name,
                'coverage' => $visit->coverage_type === 'panel' ? $visit->coverage_panel_name_snapshot : 'Self-pay',
                'reason' => $this->reasons->summary($visit),
                'registeredAt' => $visit->registered_at->setTimezone($timezone)->format('j M Y, g:i A'),
                'completedAt' => $visit->completed_at?->setTimezone($timezone)->format('j M Y, g:i A'),
                'timeline' => $this->timeline($visit, $encounter, $timezone),
            ],
            'consultation' => $encounter ? $this->consultation($encounter, $timezone) : null,
            'medicalCertificate' => $this->medicalCertificate($actor, $visit, $encounter),
            'medicines' => $this->medicines($plan, $handoff),
            'services' => $this->services($plan, $handoff, $timezone),
            'financial' => $invoice ? $this->financial($actor, $visit, $invoice, $canLines, $timezone) : null,
            'canSeeFinancial' => $canFinance,
            'links' => [
                'back' => $consultationReturnVisit
                    ? route('encounters.show', $consultationReturnVisit)
                    : route('registration.index'),
                'backLabel' => $consultationReturnVisit ? 'Consultation' : 'Registration',
                'billing' => $actor->can('billing.view.branch') ? route('billing.show', $visit) : null,
                'billView' => $this->billView($actor, $visit, 'history'),
                'consultation' => $actor->can('encounters.history.view.organisation') && $encounter !== null
                    ? route('encounters.history.show', $visit) : null,
            ],
        ];
    }

    /**
     * Page review 25 (owner, 8 Dec 2026): time in clinic. "Seen" is when the consultation started; nothing records
     * when it ended, so the second part runs from seen to completed (consultation, dispensing and payment together).
     *
     * @return array{registered: string, seen: ?string, completed: ?string, waitedMinutes: ?int, seenToDoneMinutes: ?int, totalMinutes: ?int}
     */
    private function timeline(Visit $visit, ?ClinicalEncounter $encounter, string $timezone): array
    {
        $minutes = fn (?CarbonInterface $from, ?CarbonInterface $to): ?int => $from && $to
            ? intdiv((int) max(0, $from->diffInSeconds($to, false)), 60) : null;
        $seen = $encounter?->started_at;
        $waited = $minutes($visit->registered_at, $seen);
        $total = $minutes($visit->registered_at, $visit->completed_at);
        // Whole minutes each, so the two parts are counted to add up to the total shown above them.
        $seenToDone = $waited !== null && $total !== null ? max(0, $total - $waited) : $minutes($seen, $visit->completed_at);

        return [
            'registered' => $visit->registered_at->setTimezone($timezone)->format('g:i A'),
            'seen' => $seen?->setTimezone($timezone)->format('g:i A'),
            'completed' => $visit->completed_at?->setTimezone($timezone)->format('g:i A'),
            'waitedMinutes' => $waited,
            'seenToDoneMinutes' => $seenToDone,
            'totalMinutes' => $total,
        ];
    }

    /**
     * Page review 25 (owner, 8 Dec 2026): the visit's newest MC with its days and dates. Those live only in the
     * encrypted copy, so it is opened through MedicalCertificateDirectory, which applies the MC permission and
     * branch checks and writes a "medical_certificate.viewed" audit record on every open (the owner's choice).
     *
     * @return array<string, mixed>|null
     */
    private function medicalCertificate(User $actor, Visit $visit, ?ClinicalEncounter $encounter): ?array
    {
        $mayView = $encounter !== null && ($actor->can('medical_certificates.view.branch')
            || ($actor->can('medical_certificates.view.own') && $encounter->attending_clinician_user_id === $actor->id));
        $id = $mayView ? DB::table('medical_certificates')
            ->where('organisation_id', $actor->organisation_id)
            ->where('visit_id', $visit->id)
            ->max('id') : null;
        if ($id === null) {
            return null;
        }

        ['snapshot' => $snapshot, 'status' => $status] = app(MedicalCertificateDirectory::class)->snapshot($actor, $visit, (int) $id);
        $fields = $snapshot['fields'];
        $date = fn (string $value): string => CarbonImmutable::createFromFormat('!d/m/Y', $value)->toDateString();

        return [
            'number' => $fields['mc_number'],
            'status' => strtolower($status),
            'days' => (int) $fields['days_number'],
            'startDate' => $date($fields['start_date']),
            'endDate' => $date($fields['end_date']),
            'printUrl' => $status !== 'VOID' && $actor->can('medical_certificates.print.branch')
                ? route('medical-certificates.show', [$visit, (int) $id]).'?print=1' : null,
            'listUrl' => route('medical-certificates.index', $visit),
        ];
    }

    /** @return array<string, mixed> */
    private function consultation(ClinicalEncounter $encounter, string $timezone): array
    {
        $vitals = $encounter->vitalObservation;
        $weight = $vitals?->weight_kg !== null ? (float) $vitals->weight_kg : null;
        $height = $vitals?->height_cm !== null ? (float) $vitals->height_cm : null;

        return [
            'status' => $encounter->status,
            'startedAt' => $encounter->started_at->setTimezone($timezone)->format('j M Y, g:i A'),
            'doctor' => $encounter->attendingClinician->name,
            'note' => $encounter->clinical_note,
            'vitals' => [
                'systolicBp' => $vitals?->systolic_bp,
                'diastolicBp' => $vitals?->diastolic_bp,
                'pulseBpm' => $vitals?->pulse_bpm,
                'temperatureCelsius' => $vitals?->temperature_celsius,
                'spo2Percent' => $vitals?->spo2_percent,
                'weightKg' => $vitals?->weight_kg,
                'heightCm' => $vitals?->height_cm,
                'bmi' => $weight !== null && $height !== null && $height > 0
                    ? round($weight / (($height / 100) ** 2), 1) : null,
            ],
            'diagnoses' => $encounter->diagnoses->map(fn (EncounterDiagnosis $diagnosis): array => [
                'text' => $diagnosis->diagnosis_text,
                'code' => $diagnosis->diagnosis_code,
                'isPrimary' => (bool) $diagnosis->is_primary,
            ])->values()->all(),
        ];
    }

    /** The completed Dispensary handoff of this visit (consultation or OTC), if it went through Dispensary. */
    private function completedHandoff(Visit $visit): ?DispensaryHandoff
    {
        $case = DispensaryCase::query()->where('visit_id', $visit->id)->where('status', DispensaryCase::STATUS_COMPLETED)->first();

        return $case ? DispensaryHandoff::query()->where('dispensary_case_id', $case->id)->where('status', DispensaryHandoff::STATUS_COMPLETED)->orderByDesc('attempt_number')->first() : null;
    }

    /**
     * DS-01c: "ordered" is what the doctor sent; "dispensed" is the CA's final line. A line the CA added has
     * no ordered side, and a line the CA removed is kept and marked, so the record shows every change.
     *
     * @return list<array<string, mixed>>
     */
    private function medicines(?TreatmentPlan $plan, ?DispensaryHandoff $handoff): array
    {
        $items = $handoff ? DispensaryItem::query()->where('dispensary_handoff_id', $handoff->id)->orderBy('id')->get() : collect();
        $byOrder = $items->whereNotNull('treatment_plan_medicine_order_id')->keyBy('treatment_plan_medicine_order_id')->all();
        $rows = [];
        $orders = $plan ? $plan->medicineOrders->where('status', TreatmentPlanMedicineOrder::STATUS_ACTIVE) : collect();
        foreach ($orders as $order) {
            $item = $byOrder[$order->id] ?? null;
            $rows[] = [
                'name' => $order->medicine_name_snapshot,
                'strength' => $order->strength_snapshot,
                'dosageForm' => $order->dosage_form_snapshot,
                'unit' => $order->unit_snapshot,
                'quantityOrdered' => $order->quantity_ordered,
                'dosage' => $order->dosage,
                'frequency' => $order->frequency,
                'duration' => $order->duration,
                'route' => $order->route,
                'instruction' => $order->administration_instruction,
                'indication' => $order->indication,
                'precaution' => $order->precaution,
                'source' => 'doctor',
                'changeState' => $item->change_state ?? 'unchanged',
                'dispensedQuantity' => $item?->quantity_dispensed,
                'dispensedPacks' => $item ? DispensaryPackDisplay::text($item) : null,
                'dispensedStatus' => $item?->status,
                'dispensed' => $item ? $this->dispensedText($item) : null,
            ];
        }
        foreach ($items->whereNull('treatment_plan_medicine_order_id') as $item) {
            $rows[] = [
                'name' => $item->medicine_name_snapshot,
                'strength' => $item->strength_snapshot,
                'dosageForm' => $item->dosage_form_snapshot,
                'unit' => $item->unit_snapshot,
                'quantityOrdered' => null,
                'dosage' => null,
                'frequency' => null,
                'duration' => null,
                'route' => null,
                'instruction' => null,
                'indication' => null,
                'precaution' => null,
                'source' => 'ca',
                'changeState' => $item->change_state,
                'dispensedQuantity' => $item->quantity_dispensed,
                'dispensedPacks' => DispensaryPackDisplay::text($item),
                'dispensedStatus' => $item->status,
                'dispensed' => $this->dispensedText($item),
            ];
        }

        return $rows;
    }

    /** @return array<string, string|null> */
    private function dispensedText(DispensaryItem $item): array
    {
        return [
            'dosage' => $item->effective('dosage'),
            'frequency' => $item->effective('frequency'),
            'duration' => $item->effective('duration'),
            'route' => $item->effective('route'),
            'instruction' => $item->effective('administration_instruction'),
            'precaution' => $item->effective('precaution'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function services(?TreatmentPlan $plan, ?DispensaryHandoff $handoff, string $timezone): array
    {
        $orders = $plan ? $plan->serviceOrders->where('status', TreatmentPlanServiceOrder::STATUS_ACTIVE) : collect();
        $lines = $handoff ? DispensaryServiceLine::query()->where('dispensary_handoff_id', $handoff->id)->orderBy('id')->get() : collect();
        $deliveries = ServiceDelivery::query()
            ->whereIn('treatment_plan_service_order_id', $orders->pluck('id'))
            ->get()->keyBy('treatment_plan_service_order_id')->all();
        $byOrder = $lines->whereNotNull('treatment_plan_service_order_id')->keyBy('treatment_plan_service_order_id')->all();
        $rows = [];
        foreach ($orders as $order) {
            $delivery = $deliveries[$order->id] ?? null;
            $line = $byOrder[$order->id] ?? null;
            $rows[] = [
                'name' => $order->service_name_snapshot,
                'unit' => $order->unit_snapshot,
                'quantityOrdered' => $order->quantity_ordered,
                'instruction' => $order->clinical_instruction,
                'source' => 'doctor',
                'changeState' => $line->change_state ?? 'unchanged',
                'disposition' => $line->disposition ?? $delivery?->disposition,
                'quantityPerformed' => $line->quantity_performed ?? $delivery?->quantity_performed,
                'doctorQuantityPerformed' => $delivery?->quantity_performed,
                'finalInstruction' => $line?->effectiveInstruction(),
                'performedAt' => ($line->performed_at ?? $delivery?->performed_at)?->setTimezone($timezone)->format('j M Y, g:i A'),
            ];
        }
        foreach ($lines->whereNull('treatment_plan_service_order_id') as $line) {
            $rows[] = [
                'name' => $line->service_name_snapshot,
                'unit' => $line->unit_snapshot,
                'quantityOrdered' => null,
                'instruction' => null,
                'source' => 'ca',
                'changeState' => $line->change_state,
                'disposition' => $line->disposition,
                'quantityPerformed' => $line->quantity_performed,
                'doctorQuantityPerformed' => null,
                'finalInstruction' => $line->effectiveInstruction(),
                'performedAt' => $line->performed_at?->setTimezone($timezone)->format('j M Y, g:i A'),
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function financial(User $actor, Visit $visit, Invoice $invoice, bool $canLines, string $timezone): array
    {
        $payments = Payment::query()
            ->whereIn('id', PaymentAllocation::query()->where('invoice_id', $invoice->id)->select('payment_id'))
            ->orderBy('id')->get();
        // BIL-19: who recorded each receipt, by the same name rule as the Billing page (BIL-2); screens only.
        $recorders = app(StaffAccessService::class)->visibleUsers($actor)
            ->whereIn('id', $payments->pluck('recorded_by_user_id')->filter()->unique())->pluck('name', 'id');
        $canPrint = $actor->can('billing.print.branch');
        $panelPrintBlocked = PanelInvoicePrinting::blocked($visit, $invoice);
        $refunded = FinancialLedger::approvedRefundsByPayment($payments->pluck('id'));

        return [
            'invoiceNumber' => $invoice->invoice_number,
            'status' => $invoice->status,
            'currency' => $invoice->currency,
            'state' => $this->ledger->state($invoice),
            'adjustment' => InvoiceAdjustmentService::summary($invoice),
            'refundCreditSen' => (int) FinancialLedger::approvedCredits([$invoice->id])->sum('amount_sen'),
            'lines' => $canLines ? InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('id')->get()
                ->map(fn (InvoiceLine $line): array => [
                    'type' => $line->line_type,
                    'name' => $line->display_name,
                    'unit' => $line->unit_snapshot,
                    'quantity' => $line->quantity,
                    'unitPriceSen' => $line->unit_price_sen,
                    'totalSen' => $line->line_total_sen,
                    // PKG-4b: only a package's item lines carry this key.
                    ...($line->catalogue_package_id !== null && $line->line_type !== 'package' ? ['inPackage' => true] : []),
                ])->all() : [],
            'payments' => $payments->map(fn (Payment $payment): array => [
                'receiptNumber' => $payment->receipt_number,
                'amountSen' => $payment->amount_sen,
                'refundedSen' => $refunded[$payment->id] ?? 0,
                'method' => $payment->method_snapshot,
                'status' => $payment->status,
                'receivedAt' => $payment->received_at->setTimezone($timezone)->format('j M Y, g:i A'),
                'recordedBy' => (string) ($recorders[$payment->recorded_by_user_id] ?? 'Staff member'),
                'printUrl' => $canPrint ? route('billing.receipt', [$visit, $invoice, $payment]) : null,
            ])->all(),
            // PCA-1: a Panel patient never gets a printed invoice; receipts above still print.
            'printUrl' => $canPrint && ! $panelPrintBlocked ? route('billing.print', [$visit, $invoice]) : null,
            'panelNoInvoicePrint' => $canPrint && $panelPrintBlocked,
        ];
    }

    /** BIL-37: offered only to the visit's own doctor, and only once a non-draft invoice exists. */
    private function billView(User $actor, Visit $visit, string $from): ?string
    {
        $review = app(BillingReviewService::class);

        return $actor->can(BillingReviewService::PERMISSION) && $review->canOpen($actor, $visit) && $review->hasBill($visit)
            ? route('billing.review', [$visit, 'from' => $from]) : null;
    }

    /** The date of birth is a calendar date: compare it with the branch's own today, so a birthday counts in full. */
    private function age(?CarbonInterface $dateOfBirth, string $timezone): ?string
    {
        if ($dateOfBirth === null) {
            return null;
        }
        $diff = CarbonImmutable::parse($dateOfBirth->toDateString(), $timezone)->diff(now()->setTimezone($timezone));

        return $diff->y >= 2 ? "{$diff->y} years" : ($diff->y * 12 + $diff->m).' months';
    }
}
