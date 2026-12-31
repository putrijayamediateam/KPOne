<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\ClinicalEncounterAllergyReview;
use App\Domain\Clinical\Models\ClinicalServiceCatalogueItem;
use App\Domain\Clinical\Models\ConsultationCheckout;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Clinical\Models\PatientAllergyProfile;
use App\Domain\Clinical\Models\PrescribingPhrase;
use App\Domain\Clinical\Models\TreatmentPlan;
use App\Domain\Clinical\Models\TreatmentPlanMedicineOrder;
use App\Domain\Clinical\Models\TreatmentPlanServiceOrder;
use App\Domain\Organisation\Inventory\Services\InventoryAvailabilityService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineWarnings;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TreatmentPlanDirectoryService
{
    public function __construct(private CurrentClinicalCareService $currentCare) {}

    /** @return array<string, mixed> */
    public function detail(User $actor, ClinicalEncounter $encounter): array
    {
        Gate::forUser($actor)->authorize('viewTreatmentPlan', $encounter);
        $plan = TreatmentPlan::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $encounter->branch_id)
            ->where('clinical_encounter_id', $encounter->id)
            ->with(['medicineOrders.package:id,public_id,display_name', 'medicineOrders.package.items', 'serviceOrders.package:id,public_id,display_name', 'serviceOrders.package.items'])
            ->first();

        $checkout = ConsultationCheckout::query()->where('current_visit_guard', $encounter->visit_id)->first();
        $isHeld = $encounter->activeHold()->exists();

        return [
            'present' => $plan !== null,
            'status' => $plan?->status,
            'lockVersion' => $plan?->lock_version,
            'medicines' => $plan ? $plan->medicineOrders->where('status', TreatmentPlanMedicineOrder::STATUS_ACTIVE)->map(fn (TreatmentPlanMedicineOrder $order): array => $this->medicine($order))->values()->all() : [],
            'withdrawnMedicines' => $plan ? $plan->medicineOrders->where('status', TreatmentPlanMedicineOrder::STATUS_WITHDRAWN)->map(fn (TreatmentPlanMedicineOrder $order): array => $this->withdrawnMedicine($order))->values()->all() : [],
            'services' => $plan ? $plan->serviceOrders->where('status', TreatmentPlanServiceOrder::STATUS_ACTIVE)->map(fn (TreatmentPlanServiceOrder $order): array => $this->service($order))->values()->all() : [],
            'withdrawnServices' => $plan ? $plan->serviceOrders->where('status', TreatmentPlanServiceOrder::STATUS_WITHDRAWN)->map(fn (TreatmentPlanServiceOrder $order): array => $this->withdrawnService($order))->values()->all() : [],
            'canSave' => ($plan === null || $plan->status === TreatmentPlan::STATUS_IN_PROGRESS)
                && ! $isHeld
                && $encounter->visit->status === Visit::STATUS_REGISTERED
                && $encounter->visit->queueEntry?->status === 'serving'
                && Gate::forUser($actor)->allows($plan ? 'updateTreatmentPlan' : 'createTreatmentPlan', $encounter),
            'canSendToDispensary' => $this->canSend($actor, $encounter, $plan),
            'canCompleteConsultation' => $actor->can('consultations.complete.own') && $checkout === null
                && ! $isHeld
                && $encounter->visit->status === Visit::STATUS_REGISTERED && $encounter->visit->queueEntry?->status === 'serving'
                && (($plan === null || $plan->medicineOrders->where('status', 'active')->isEmpty()) || $this->canSend($actor, $encounter, $plan)),
            'checkout' => $checkout ? ['route' => $checkout->route, 'lockVersion' => $checkout->lock_version,
                'canReopen' => app(CheckoutReopenEligibility::class)->allows($actor, $encounter->visit)] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array<string, mixed>>
     */
    public function searchMedicines(User $actor, Visit $visit, array $attributes): array
    {
        return DB::transaction(function () use ($actor, $visit, $attributes): array {
            $branch = $this->currentCare->activeBranch($actor, $visit, $attributes);
            $this->currentCare->lock($actor, $visit, $branch, 'treatment_plans.view.own', allowHeld: true);
            $term = '%'.$this->escapeLike(Str::lower(trim($attributes['query']))).'%';

            // Owner, 28 Dec 2026: what this branch's dispensary can give now, and the expiry that goes out first. In-stock
            // medicines come first; a medicine with no stock link has null for both.
            $totals = app(InventoryAvailabilityService::class)->dispensaryTotals((int) $actor->organisation_id, $branch);

            return array_values(MedicineCatalogueItem::query()
                ->leftJoin('medicine_catalogue_inventory_skus as sku_link', fn ($join) => $join
                    ->on('sku_link.medicine_catalogue_item_id', '=', 'medicine_catalogue_items.id')
                    ->on('sku_link.organisation_id', '=', 'medicine_catalogue_items.organisation_id')
                    ->where('sku_link.is_active', true))
                ->leftJoinSub($totals, 'totals', 'totals.inventory_sku_id', '=', 'sku_link.inventory_sku_id')
                ->where('medicine_catalogue_items.organisation_id', $actor->organisation_id)
                ->where('medicine_catalogue_items.is_active', true)
                ->where(fn ($query) => $query
                    ->whereRaw("LOWER(display_name) LIKE ? ESCAPE '\\'", [$term])
                    ->orWhereRaw("LOWER(code) LIKE ? ESCAPE '\\'", [$term]))
                ->orderByRaw('CASE WHEN totals.in_stock > 0 THEN 0 ELSE 1 END')
                ->orderBy('display_name')->orderBy('medicine_catalogue_items.id')->limit(20)
                ->select('medicine_catalogue_items.*')
                ->addSelect(['sku_link.inventory_sku_id as linked_sku_id', 'totals.in_stock', 'totals.first_expiry'])
                ->get()
                ->map(fn (MedicineCatalogueItem $item): array => [
                    ...self::presentMedicine($item),
                    'inStock' => $item->getAttribute('linked_sku_id') === null ? null : (float) $item->getAttribute('in_stock'),
                    'firstExpiry' => $item->getAttribute('first_expiry') === null ? null : substr((string) $item->getAttribute('first_expiry'), 0, 10),
                ])->all());
        });
    }

    /**
     * SUG-2: the clinic's prescribing phrases a doctor may put into a medicine order: the active ones that are
     * approved, or that a doctor typed in "Others" (SUG-3); a draft of the clinic's own never reaches a prescription. Same access as the medicine search. Read only; the order keeps its own text.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<array{id: int, kind: string, en: string, ms: string, typed: bool}>
     */
    public function phrases(User $actor, Visit $visit, array $attributes): array
    {
        return DB::transaction(function () use ($actor, $visit, $attributes): array {
            $branch = $this->currentCare->activeBranch($actor, $visit, $attributes);
            $this->currentCare->lock($actor, $visit, $branch, 'treatment_plans.view.own', allowHeld: true);

            // shortcut: every phrase in one answer, add a search per kind if a clinic ever keeps more than 400.
            return array_values(PrescribingPhrase::query()->where('organisation_id', $actor->organisation_id)
                ->where('is_active', true)->where(fn ($q) => $q->where('status', 'approved')->orWhere('source', PrescribingPhrase::SOURCE_DOCTOR))
                ->orderBy('label_en')->orderBy('id')->limit(400)->get(['id', 'kind', 'label_en', 'label_ms', 'source'])
                ->map(fn (PrescribingPhrase $phrase): array => ['id' => $phrase->id, 'kind' => $phrase->kind, 'en' => $phrase->label_en, 'ms' => $phrase->label_ms,
                    'typed' => $phrase->source === PrescribingPhrase::SOURCE_DOCTOR])->all());
        });
    }

    /**
     * PNL-MED-3: the plan's medicines on screen (saved or not) against the visit Panel's medicine list. Warns only;
     * without item prices for the doctor (PNL-26b). Same access as the medicine search.
     *
     * @param  array<string, mixed>  $attributes  validated by CheckPanelMedicinesRequest
     * @return list<array{key: string, rule: string, text: string}>
     */
    public function panelMedicineWarnings(User $actor, Visit $visit, array $attributes): array
    {
        return DB::transaction(function () use ($actor, $visit, $attributes): array {
            $branch = $this->currentCare->activeBranch($actor, $visit, $attributes);
            $this->currentCare->lock($actor, $visit, $branch, 'treatment_plans.view.own', allowHeld: true);

            return app(PanelMedicineWarnings::class)->check($visit, PanelMedicineWarnings::linesFrom((int) $actor->organisation_id, (array) ($attributes['lines'] ?? [])), false);
        });
    }

    /**
     * One catalogue medicine as a search row; the Iris consultation helper returns the same shape, so "Add" prefills alike.
     *
     * @return array<string, mixed>
     */
    public static function presentMedicine(MedicineCatalogueItem $item): array
    {
        return [
            'publicId' => $item->public_id,
            'code' => $item->code,
            'displayName' => $item->display_name,
            'strength' => $item->strength_text,
            'dosageForm' => $item->dosage_form,
            'unit' => $item->order_unit,
            // Catalogue defaults a new order row is prefilled from; the doctor can change every one of them.
            'defaultDosageAmount' => $item->default_dosage_amount,
            'defaultDosageUnit' => $item->default_dosage_unit,
            'defaultFrequency' => $item->default_frequency,
            'defaultDuration' => $item->default_duration,
            'defaultInstruction' => $item->default_instruction,
            'defaultPrecaution' => $item->default_precaution,
            'defaultIndication' => $item->default_indication,
            'usualQuantity' => $item->usual_quantity,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array<string, mixed>>
     */
    public function searchServices(User $actor, Visit $visit, array $attributes): array
    {
        return DB::transaction(function () use ($actor, $visit, $attributes): array {
            $branch = $this->currentCare->activeBranch($actor, $visit, $attributes);
            $this->currentCare->lock($actor, $visit, $branch, 'treatment_plans.view.own', allowHeld: true);
            $term = '%'.$this->escapeLike(Str::lower(trim($attributes['query']))).'%';

            return array_values(ClinicalServiceCatalogueItem::query()
                ->where('organisation_id', $actor->organisation_id)
                ->where('is_active', true)
                ->where(fn ($query) => $query
                    ->whereRaw("LOWER(display_name) LIKE ? ESCAPE '\\'", [$term])
                    ->orWhereRaw("LOWER(code) LIKE ? ESCAPE '\\'", [$term]))
                ->orderBy('display_name')->orderBy('id')->limit(20)
                ->get(['public_id', 'code', 'display_name', 'order_unit'])
                ->map(fn (ClinicalServiceCatalogueItem $item): array => [
                    'publicId' => $item->public_id,
                    'code' => $item->code,
                    'displayName' => $item->display_name,
                    'unit' => $item->order_unit,
                ])->all());
        });
    }

    /** @return array<string, mixed> */
    private function medicine(TreatmentPlanMedicineOrder $order): array
    {
        return [
            'publicId' => $order->public_id,
            // PNL-MED-3: the catalogue medicine, so the Panel medicine check covers saved rows too.
            'medicinePublicId' => $order->catalogueItem?->public_id,
            // PKG-4a: the package this order was added with (billing applies the package price in PKG-4b).
            'packagePublicId' => $order->package?->public_id,
            'packageName' => $order->package?->display_name,
            // PKG-4b: the quantity the package holds, so the doctor is warned before giving less.
            'packageQuantity' => $order->package?->items->firstWhere('medicine_catalogue_item_id', $order->medicine_catalogue_item_id)?->quantity,
            'code' => $order->medicine_code_snapshot,
            'displayName' => $order->medicine_name_snapshot,
            'strength' => $order->strength_snapshot,
            'dosageForm' => $order->dosage_form_snapshot,
            'unit' => $order->unit_snapshot,
            'quantityOrdered' => $order->quantity_ordered,
            'dosage' => $order->dosage,
            'frequency' => $order->frequency,
            'duration' => $order->duration,
            'route' => $order->route,
            'administrationInstruction' => $order->administration_instruction,
            'indication' => $order->indication,
            'precaution' => $order->precaution,
            'allergyProfileVersionValidated' => $order->allergy_profile_version_validated,
        ];
    }

    /** @return array<string, mixed> */
    private function service(TreatmentPlanServiceOrder $order): array
    {
        return [
            'publicId' => $order->public_id,
            // PKG-4a: the package this order was added with (billing applies the package price in PKG-4b).
            'packagePublicId' => $order->package?->public_id,
            'packageName' => $order->package?->display_name,
            'packageQuantity' => $order->package?->items->firstWhere('clinical_service_catalogue_item_id', $order->clinical_service_catalogue_item_id)?->quantity,
            'code' => $order->service_code_snapshot,
            'displayName' => $order->service_name_snapshot,
            'unit' => $order->unit_snapshot,
            'quantityOrdered' => $order->quantity_ordered,
            'clinicalInstruction' => $order->clinical_instruction,
        ];
    }

    /** @return array<string, mixed> */
    private function withdrawnMedicine(TreatmentPlanMedicineOrder $order): array
    {
        return ['displayName' => $order->medicine_name_snapshot, 'withdrawnAt' => $order->withdrawn_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function withdrawnService(TreatmentPlanServiceOrder $order): array
    {
        return ['displayName' => $order->service_name_snapshot, 'withdrawnAt' => $order->withdrawn_at?->toIso8601String()];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function canSend(User $actor, ClinicalEncounter $encounter, ?TreatmentPlan $plan): bool
    {
        if (! $plan || $plan->status !== TreatmentPlan::STATUS_IN_PROGRESS || ! $actor->hasRole('resident_doctor') || ! $actor->can('treatment_plans.send_to_dispensary.own')
            || $encounter->activeHold()->exists()) {
            return false;
        }
        $orders = $plan->medicineOrders->where('status', TreatmentPlanMedicineOrder::STATUS_ACTIVE);
        if ($orders->isEmpty()) {
            return false;
        }
        $patientId = $encounter->visit()->value('patient_id');
        $profile = PatientAllergyProfile::query()->where('organisation_id', $actor->organisation_id)->where('patient_id', $patientId)->first();
        $review = ClinicalEncounterAllergyReview::query()->where('clinical_encounter_id', $encounter->id)->first();

        return $profile && $profile->status !== PatientAllergyProfile::STATUS_UNKNOWN && $review
            && $review->reviewed_by_user_id === $encounter->attending_clinician_user_id
            && $review->allergy_profile_lock_version_reviewed === $profile->lock_version
            && $orders->every(fn (TreatmentPlanMedicineOrder $order): bool => $order->allergy_profile_version_validated === $profile->lock_version);
    }
}
