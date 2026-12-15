<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Models\PanelClaimLine;
use Illuminate\Support\Facades\DB;

/**
 * PNL-MED-4 (owner, 15 Dec 2026, docs/teams/panel/PANEL-MEDICINE-RULES-DESIGN.md section 1, item 4): the Panel's own code
 * beside each medicine line on the claim page, so typing into the Panel portal is faster. Read only: the code comes from
 * the Panel's list in force on the visit date, through the PNL-MED-2 match. Nothing is stored on the claim.
 */
final class PanelMedicineCodes
{
    public function __construct(private readonly PanelMedicineWarnings $rules) {}

    /**
     * @param  iterable<PanelClaimLine>  $claimLines
     * @return array<int, string> the Panel's code by claim line number; a line with no matched Panel line is left out
     */
    public function forClaim(PanelClaim $claim, iterable $claimLines): array
    {
        $list = PanelMedicineList::query()->where('organisation_id', $claim->organisation_id)->where('panel_id', $claim->panel_id)
            ->where('status', 'approved')->where('effective_from', '<=', $claim->visit_date->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($list === null) {
            return [];
        }

        // Each claim line keeps our charge code (unique in the organisation), which names the catalogue medicine.
        $medicineLines = collect($claimLines)->filter(fn (PanelClaimLine $line): bool => $line->line_type === 'medicine');
        $medicineByCode = DB::table('charge_definitions')->where('organisation_id', $claim->organisation_id)
            ->whereIn('code', $medicineLines->pluck('code_snapshot')->unique()->values()->all())->whereNotNull('medicine_catalogue_item_id')
            ->pluck('medicine_catalogue_item_id', 'code');
        $medicineByLine = [];
        foreach ($medicineLines as $line) {
            if (isset($medicineByCode[$line->code_snapshot])) {
                $medicineByLine[(int) $line->line_number] = (int) $medicineByCode[$line->code_snapshot];
            }
        }
        if ($medicineByLine === []) {
            return [];
        }

        $keysByMedicine = [];
        foreach (PanelMedicineMatch::query()->where('panel_id', $claim->panel_id)->where('kind', 'medicine')
            ->whereIn('medicine_catalogue_item_id', array_values(array_unique($medicineByLine)))->get(['medicine_catalogue_item_id', 'match_key']) as $match) {
            $keysByMedicine[(int) $match->medicine_catalogue_item_id][] = $match->match_key;
        }
        $codesByKey = [];
        foreach ($this->rules->rules($list, array_values(array_unique(array_merge([], ...array_values($keysByMedicine))))) as $rule) {
            $code = trim((string) $rule->panel_code);
            if ($code !== '') {
                $codesByKey[PanelMedicineMatch::keyFor($rule->panel_code, $rule->name, $rule->strength)][$code] = $code;
            }
        }

        $out = [];
        foreach ($medicineByLine as $number => $medicineId) {
            $codes = [];
            foreach ($keysByMedicine[$medicineId] ?? [] as $key) {
                $codes += $codesByKey[$key] ?? [];
            }
            if ($codes !== []) {
                $out[$number] = implode(' / ', $codes);
            }
        }

        return $out;
    }
}
