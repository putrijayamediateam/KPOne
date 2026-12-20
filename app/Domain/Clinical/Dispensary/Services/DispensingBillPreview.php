<?php

namespace App\Domain\Clinical\Dispensary\Services;

use App\Domain\Clinical\Dispensary\Models\DispensaryCase;
use App\Domain\Clinical\Dispensary\Models\DispensaryHandoff;
use App\Domain\Clinical\Dispensary\Models\DispensaryItem;
use App\Domain\Clinical\Dispensary\Models\DispensaryServiceLine;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineWarnings;
use App\Domain\Visit\Billing\Services\ExactMoney;
use App\Domain\Visit\Billing\Services\PanelVisitLimit;
use App\Domain\Visit\Billing\Services\PriceResolutionService;
use App\Domain\Visit\Models\Visit;

/**
 * Clinic operation (owner, 20 Dec 2026, from the prototype): what the bill will be while the CA dispenses, and who pays
 * each medicine on a Panel visit. Read only, no locks; the bill itself is still built by BillingBuilderService.
 *
 * Who pays a medicine: what staff chose on the line (with a reason), else KPJaya's answer from the Panel's approved
 * medicine list (PNL-MED): on the list, the Panel pays; not on the list or not listed for the diagnosis, the patient pays.
 * The consultation and services stay with the Panel. The Panel's share is capped at its limit a visit; the rest goes to
 * the patient. `partial` is true when a line has no price yet or the visit has a package (the package price is applied
 * when the bill is built), so the total is an estimate.
 */
final class DispensingBillPreview
{
    public const PAYER_PANEL = 'panel';

    public const PAYER_PATIENT = 'patient';

    /**
     * @return array{totalSen: int, panelSen: int, patientSen: int, overLimitSen: int, limitSen: int|null, partial: bool, panelName: string|null,
     *     items: array<int, array{amountSen: int|null, payer: string|null, systemPayer: string|null, reason: string|null}>}
     */
    public function forHandoff(DispensaryCase $case, DispensaryHandoff $handoff): array
    {
        $visit = Visit::query()->whereKey($case->visit_id)->firstOrFail();
        $panelVisit = $visit->coverage_type === 'panel' && $visit->panel_id !== null;
        $items = DispensaryItem::query()->where('dispensary_handoff_id', $handoff->id)->orderBy('id')->get();
        $services = DispensaryServiceLine::query()->where('dispensary_handoff_id', $handoff->id)->orderBy('id')->get();

        $lines = [];
        if ($case->case_type !== DispensaryCase::TYPE_OTC) {
            $lines[] = ['key' => 'consultation', 'charge' => 'consultation', 'unit' => 'consultation', 'quantity' => '1.000', 'item' => null];
        }
        foreach ($services as $line) {
            if (ExactMoney::quantity($line->quantity_performed) > 0) {
                $lines[] = ['key' => 'service:'.$line->id, 'charge' => 'service:'.$line->clinical_service_catalogue_item_id, 'unit' => (string) $line->unit_snapshot, 'quantity' => (string) $line->quantity_performed, 'item' => null];
            }
        }
        foreach ($items as $item) {
            $quantity = $item->change_state === DispensaryItem::CHANGE_REMOVED ? '0.000' : (string) ($item->quantity_dispensed ?? $item->quantity_ordered);
            $lines[] = ['key' => 'item:'.$item->id, 'charge' => 'medicine:'.$item->medicine_catalogue_item_id, 'unit' => (string) $item->unit_snapshot, 'quantity' => $quantity, 'item' => $item];
        }

        $prices = $this->unitPrices($visit, array_column($lines, 'charge'));
        $notListed = $panelVisit ? $this->notOnPanelList($visit, $items) : [];
        $partial = $case->case_type !== DispensaryCase::TYPE_OTC && DispensaryItem::query()->where('dispensary_handoff_id', $handoff->id)
            ->join('treatment_plan_medicine_orders', 'treatment_plan_medicine_orders.id', '=', 'dispensary_items.treatment_plan_medicine_order_id')
            ->whereNotNull('treatment_plan_medicine_orders.catalogue_package_id')->exists();

        $total = 0;
        $panel = 0;
        $out = [];
        foreach ($lines as $line) {
            $unit = $prices[$line['charge'].'|'.$line['unit']] ?? null;
            $amount = $unit === null ? null : ExactMoney::line(ExactMoney::quantity($line['quantity']), $unit);
            $partial = $partial || ($amount === null && ExactMoney::quantity($line['quantity']) > 0);
            $total += $amount ?? 0;
            $item = $line['item'];
            $payer = null;
            $system = null;
            if ($panelVisit) {
                $system = $item !== null && isset($notListed[$item->id]) ? self::PAYER_PATIENT : self::PAYER_PANEL;
                $payer = $item?->payer ?? $system;
                $panel += $payer === self::PAYER_PANEL ? ($amount ?? 0) : 0;
            }
            if ($item !== null) {
                $out[$item->id] = ['amountSen' => $amount, 'payer' => $payer, 'systemPayer' => $system, 'reason' => $item->payer_reason];
            }
        }

        $limit = $panelVisit ? app(PanelVisitLimit::class)->limitSen($visit) : null;
        $cover = $limit === null ? $panel : min($panel, $limit);

        return ['totalSen' => $total, 'panelSen' => $cover, 'patientSen' => $total - $cover, 'overLimitSen' => $panel - $cover, 'limitSen' => $limit,
            'partial' => $partial, 'panelName' => $panelVisit ? $visit->coverage_panel_name_snapshot : null, 'items' => $out];
    }

    /**
     * Unit prices by "charge key|unit": the same choice billing makes (PriceResolutionService::select), without locks.
     *
     * @param  list<string>  $chargeKeys
     * @return array<string, int>
     */
    private function unitPrices(Visit $visit, array $chargeKeys): array
    {
        $charges = ChargeDefinition::query()->where('organisation_id', $visit->organisation_id)->whereIn('source_key', array_unique($chargeKeys))->where('is_active', true)->orderBy('id')->get();
        $books = PriceBook::query()->where('organisation_id', $visit->organisation_id)->where('currency', 'MYR')->where('is_active', true)
            ->where(function ($query) use ($visit): void {
                $query->where(fn ($self) => $self->where('price_tier', 'self_pay')->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $visit->branch_id)))
                    ->orWhere(fn ($panel) => $panel->where('price_tier', 'panel')->whereNull('branch_id')->where(function ($s) use ($visit): void {
                        $s->whereNull('panel_id');
                        if ($visit->panel_id !== null) {
                            $s->orWhere('panel_id', $visit->panel_id);
                        }
                    }));
            })->orderBy('id')->get();
        $entries = PriceEntry::query()->where('organisation_id', $visit->organisation_id)->whereIn('price_book_id', $books->pluck('id'))
            ->whereIn('charge_definition_id', $charges->pluck('id'))->where('effective_at', '<=', now()->utc())->orderBy('id')->get();
        $resolver = new PriceResolutionService;
        $out = [];
        foreach ($charges as $charge) {
            $price = $resolver->select($books, $entries, $charge, $visit->coverage_type === 'panel', $visit->panel_id, (int) $visit->branch_id);
            if ($price !== null) {
                $out[$charge->source_key.'|'.$charge->unit] = (int) $price->unit_price_sen;
            }
        }

        return $out;
    }

    /**
     * The lines the Panel's approved list does not cover (not on the list, or not listed for this diagnosis).
     *
     * @param  iterable<DispensaryItem>  $items
     * @return array<int, true>
     */
    private function notOnPanelList(Visit $visit, iterable $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            if ($item->medicine_catalogue_item_id !== null) {
                $lines[] = ['key' => (string) $item->id, 'medicineId' => (int) $item->medicine_catalogue_item_id, 'quantity' => (string) ($item->quantity_dispensed ?? $item->quantity_ordered)];
            }
        }
        $out = [];
        foreach (app(PanelMedicineWarnings::class)->check($visit, $lines, false) as $warning) {
            if (in_array($warning['rule'], ['not_listed', 'diagnosis'], true)) {
                $out[(int) $warning['key']] = true;
            }
        }

        return $out;
    }
}
