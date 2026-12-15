<?php

declare(strict_types=1);

namespace App\Domain\Visit\Billing\PanelMedicines;

use Illuminate\Support\Facades\DB;

/**
 * PNL-MED-5: each Panel's price limit for our medicines, from each Panel's approved list in force on a date, through the
 * PNL-MED-2 matches. The strictest (lowest) limit wins when several matched lines carry one, as for the warnings.
 * Read only.
 */
final class PanelMedicineLimits
{
    public function __construct(private readonly PanelMedicineWarnings $rules) {}

    /**
     * @param  list<int>  $medicineIds
     * @return array<int, list<array{panel: string, limitSen: int}>> by medicine id, lowest limit first
     */
    public function onDate(int $organisationId, array $medicineIds, string $date): array
    {
        if ($medicineIds === []) {
            return [];
        }
        // The newest approved list in force on the date, one per Panel.
        $lists = PanelMedicineList::query()->where('organisation_id', $organisationId)->where('status', 'approved')
            ->where('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->get()->unique('panel_id');
        $names = DB::table('panels')->whereIn('id', $lists->pluck('panel_id'))->pluck('name', 'id');

        $out = [];
        foreach ($lists as $list) {
            $keysByMedicine = [];
            foreach (PanelMedicineMatch::query()->where('panel_id', $list->panel_id)->where('kind', 'medicine')
                ->whereIn('medicine_catalogue_item_id', $medicineIds)->get(['medicine_catalogue_item_id', 'match_key']) as $match) {
                $keysByMedicine[(int) $match->medicine_catalogue_item_id][] = $match->match_key;
            }
            if ($keysByMedicine === []) {
                continue;
            }
            $limitByKey = [];
            foreach ($this->rules->rules($list, array_values(array_unique(array_merge([], ...array_values($keysByMedicine))))) as $rule) {
                if ($rule->price_limit_sen !== null) {
                    $key = PanelMedicineMatch::keyFor($rule->panel_code, $rule->name, $rule->strength);
                    $limitByKey[$key] = min($limitByKey[$key] ?? PHP_INT_MAX, $rule->price_limit_sen);
                }
            }
            foreach ($keysByMedicine as $medicineId => $keys) {
                $limits = array_intersect_key($limitByKey, array_flip($keys));
                if ($limits !== []) {
                    $out[$medicineId][] = ['panel' => (string) ($names[$list->panel_id] ?? 'Panel'), 'limitSen' => min($limits)];
                }
            }
        }
        foreach ($out as &$rows) {
            usort($rows, fn (array $a, array $b): int => [$a['limitSen'], $a['panel']] <=> [$b['limitSen'], $b['panel']]);
        }

        return $out;
    }
}
