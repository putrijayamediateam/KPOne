<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use App\Domain\Clinical\Models\ClinicalEncounter;
use App\Domain\Clinical\Models\EncounterDiagnosis;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Visit\Billing\Models\ChargeDefinition;
use App\Domain\Visit\Billing\Models\PriceBook;
use App\Domain\Visit\Billing\Models\PriceEntry;
use App\Domain\Visit\Billing\Services\ExactMoney;
use App\Domain\Visit\Billing\Services\PriceResolutionService;
use App\Domain\Visit\Models\Panel;
use App\Domain\Visit\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PNL-MED-3 (owner, 15 Dec 2026, docs/teams/panel/PANEL-MEDICINE-RULES-DESIGN.md section 2): a Panel visit's medicines
 * against that Panel's list in force on the visit date. It only warns and never blocks; nothing is stored. Quantities use
 * the strictest ordinary, non-chronic limit (owner answer 1). Without amounts (the doctor, PNL-26b: never an item price)
 * the price and per-claim lines name the rule only. Reads only, no locks.
 */
final class PanelMedicineWarnings
{
    /**
     * @param  list<array{key: string, medicineId: int, quantity: string}>  $lines
     * @return list<array{key: string, rule: string, text: string}>
     */
    public function check(Visit $visit, array $lines, bool $showAmounts): array
    {
        if ($visit->coverage_type !== 'panel' || $visit->panel_id === null || $lines === []) {
            return [];
        }
        $panel = Panel::query()->where('organisation_id', $visit->organisation_id)->find($visit->panel_id);
        $day = CarbonImmutable::parse($visit->registered_at)->setTimezone((string) $visit->branch()->value('timezone'))->toDateString();
        $list = PanelMedicineList::query()->where('organisation_id', $visit->organisation_id)->where('panel_id', $visit->panel_id)
            ->where('status', 'approved')->where('effective_from', '<=', $day)->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($panel === null || $list === null) {
            return [];
        }

        $ids = array_values(array_unique(array_column($lines, 'medicineId')));
        $names = MedicineCatalogueItem::query()->where('organisation_id', $visit->organisation_id)->whereIn('id', $ids)->pluck('display_name', 'id');
        $keys = [];
        $wanted = [];
        foreach (PanelMedicineMatch::query()->where('panel_id', $visit->panel_id)->where('kind', 'medicine')->whereIn('medicine_catalogue_item_id', $ids)->get(['medicine_catalogue_item_id', 'match_key']) as $match) {
            $keys[(int) $match->medicine_catalogue_item_id][$match->match_key] = true;
            $wanted[$match->match_key] = $match->match_key;
        }
        $rules = $this->rules($list, array_values($wanted));
        $prices = $this->panelPrices($visit, $ids);
        $diagnoses = $this->diagnoses($visit);
        $money = fn (int $sen): string => 'RM '.number_format($sen / 100, 2);
        $short = $panel->name;

        $out = [];
        foreach ($lines as $line) {
            $name = (string) ($names[$line['medicineId']] ?? 'This medicine');
            $add = function (string $rule, string $text) use (&$out, $line, $short): void {
                $out[] = ['key' => $line['key'], 'rule' => $rule, 'text' => $short.': '.$text];
            };
            $mine = array_values(array_filter($rules, fn (PanelMedicineRule $r): bool => isset($keys[$line['medicineId']][PanelMedicineMatch::keyFor($r->panel_code, $r->name, $r->strength)])));
            if ($mine === []) {
                $add('not_listed', $name.' is not on '.$short.'\'s list.');

                continue;
            }
            // AIA: a line tied to diagnoses applies only when the visit has one of them.
            $forDiagnosis = array_values(array_filter($mine, fn (PanelMedicineRule $r): bool => $r->diagnosis === null || $this->diagnosisMatches($r, $diagnoses)));
            if ($forDiagnosis === []) {
                $add('diagnosis', $name.' is not listed for '.($diagnoses === [] ? 'this visit\'s diagnosis' : $diagnoses[0]['text']).'.');

                continue;
            }
            if (collect($forDiagnosis)->contains('is_supplement', true)) {
                $add('supplement', $name.' is a supplement for '.$short.'.');
            }
            $qty = ExactMoney::quantity($line['quantity']);
            $qtyLimit = collect($forDiagnosis)->flatMap(fn (PanelMedicineRule $r): array => array_filter([$r->qty_ordinary_non_chronic, $r->max_quantity], fn ($q) => $q !== null))->map(fn ($q) => (float) $q)->min();
            if ($qtyLimit !== null && (float) $line['quantity'] > $qtyLimit) {
                $add('quantity', $name.', '.$this->trim($line['quantity']).' given, limit '.$this->trim((string) $qtyLimit).'.');
            }
            $unit = $prices[$line['medicineId']] ?? null;
            $priceLimit = collect($forDiagnosis)->pluck('price_limit_sen')->filter(fn ($v) => $v !== null)->min();
            if ($unit !== null && $priceLimit !== null && $unit > $priceLimit) {
                $add('price', $showAmounts ? 'price '.$money($unit).' a unit, '.$short.' pays up to '.$money((int) $priceLimit).'.' : $name.'\'s price is above '.$short.'\'s price limit.');
            }
            $claimLimit = collect($forDiagnosis)->pluck('claim_limit_sen')->filter(fn ($v) => $v !== null)->min();
            if ($unit !== null && $claimLimit !== null && ($total = ExactMoney::line($qty, $unit)) > $claimLimit) {
                $add('claim', $showAmounts ? 'this line is '.$money($total).', '.$short.' pays up to '.$money((int) $claimLimit).' a claim.' : $name.' is above '.$short.'\'s amount per claim.');
            }
        }

        return $out;
    }

    /**
     * Screen lines (validated: key, medicine public id, quantity) as check() lines; a medicine outside the
     * organisation is dropped.
     *
     * @param  array<mixed>  $lines
     * @return list<array{key: string, medicineId: int, quantity: string}>
     */
    public static function linesFrom(int $organisationId, array $lines): array
    {
        $rows = array_values(array_filter($lines, fn ($l): bool => is_array($l) && is_string($l['key'] ?? null) && is_string($l['medicine'] ?? null) && is_numeric($l['quantity'] ?? null)));
        $ids = MedicineCatalogueItem::query()->where('organisation_id', $organisationId)->whereIn('public_id', array_column($rows, 'medicine'))->pluck('id', 'public_id');
        $out = [];
        foreach ($rows as $l) {
            if (isset($ids[$l['medicine']])) {
                $out[] = ['key' => $l['key'], 'medicineId' => (int) $ids[$l['medicine']], 'quantity' => (string) $l['quantity']];
            }
        }

        return $out;
    }

    /**
     * The draft bill's medicine lines, keyed by invoice line. Billing sees amounts.
     *
     * @return list<array{key: string, rule: string, text: string}>
     */
    public function forDraftInvoice(Visit $visit, int $invoiceId): array
    {
        $lines = [];
        foreach (DB::table('invoice_lines')->join('charge_definitions', 'charge_definitions.id', '=', 'invoice_lines.charge_definition_id')
            ->where('invoice_lines.invoice_id', $invoiceId)->where('invoice_lines.line_type', 'medicine')->whereNotNull('charge_definitions.medicine_catalogue_item_id')
            ->orderBy('invoice_lines.id')->get(['invoice_lines.id', 'invoice_lines.quantity', 'charge_definitions.medicine_catalogue_item_id']) as $row) {
            $lines[] = ['key' => 'line:'.$row->id, 'medicineId' => (int) $row->medicine_catalogue_item_id, 'quantity' => (string) $row->quantity];
        }

        return $this->check($visit, $lines, true);
    }

    /**
     * The list's rules for the wanted match keys. Narrowed in SQL by code or first name word, then compared exactly.
     *
     * @param  list<string>  $keys
     * @return list<PanelMedicineRule>
     */
    private function rules(PanelMedicineList $list, array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $wanted = array_flip($keys);
        $rules = PanelMedicineRule::query()->where('panel_medicine_list_id', $list->id)->where(function ($w) use ($keys): void {
            foreach ($keys as $key) {
                [$type, $value] = array_pad(explode(':', $key, 2), 2, '');
                $type === 'code'
                    ? $w->orWhereRaw('LOWER(TRIM(panel_code)) = ?', [$value])
                    : $w->orWhereRaw('LOWER(name) LIKE ?', [addcslashes(explode(' ', explode('|', $value)[0])[0], '%_\\').'%']);
            }
        })->limit(1000)->get();

        return array_values($rules->filter(fn (PanelMedicineRule $r): bool => isset($wanted[PanelMedicineMatch::keyFor($r->panel_code, $r->name, $r->strength)]))->all());
    }

    /**
     * Our price for each medicine on this Panel visit: the same choice billing makes (PriceResolutionService::select).
     *
     * @param  list<int>  $medicineIds
     * @return array<int, int> unit price in sen by medicine id
     */
    private function panelPrices(Visit $visit, array $medicineIds): array
    {
        $charges = ChargeDefinition::query()->where('organisation_id', $visit->organisation_id)->whereIn('medicine_catalogue_item_id', $medicineIds)->where('is_active', true)->get();
        $books = PriceBook::query()->where('organisation_id', $visit->organisation_id)->where('currency', 'MYR')->where('is_active', true)
            ->where('price_tier', 'panel')->whereNull('branch_id')->where(fn ($s) => $s->whereNull('panel_id')->orWhere('panel_id', $visit->panel_id))->orderBy('id')->get();
        $entries = PriceEntry::query()->where('organisation_id', $visit->organisation_id)->whereIn('price_book_id', $books->pluck('id'))
            ->whereIn('charge_definition_id', $charges->pluck('id'))->where('effective_at', '<=', now()->utc())->orderBy('id')->get();
        $resolver = new PriceResolutionService;
        $out = [];
        foreach ($charges as $charge) {
            $price = $resolver->select($books, $entries, $charge, true, $visit->panel_id, (int) $visit->branch_id);
            if ($price !== null) {
                $out[(int) $charge->medicine_catalogue_item_id] = (int) $price->unit_price_sen;
            }
        }

        return $out;
    }

    /** @return list<array{text: string, code: string|null}> primary first */
    private function diagnoses(Visit $visit): array
    {
        $encounterId = ClinicalEncounter::query()->where('visit_id', $visit->id)->value('id');
        if ($encounterId === null) {
            return [];
        }

        return array_values(EncounterDiagnosis::query()->where('clinical_encounter_id', $encounterId)->orderByDesc('is_primary')->orderBy('position')->get(['diagnosis_text', 'diagnosis_code'])
            ->map(fn (EncounterDiagnosis $d): array => ['text' => (string) $d->diagnosis_text, 'code' => $d->diagnosis_code])->all());
    }

    /** @param list<array{text: string, code: string|null}> $diagnoses */
    private function diagnosisMatches(PanelMedicineRule $rule, array $diagnoses): bool
    {
        $text = mb_strtolower((string) $rule->diagnosis);
        foreach ($diagnoses as $d) {
            if (($rule->diagnosis_code !== null && $d['code'] !== null && strcasecmp(trim($rule->diagnosis_code), trim($d['code'])) === 0)
                || str_contains($text, mb_strtolower(trim($d['text']))) || str_contains(mb_strtolower($d['text']), $text)) {
                return true;
            }
        }

        return false;
    }

    private function trim(string $q): string
    {
        return str_contains($q, '.') ? rtrim(rtrim($q, '0'), '.') : $q;
    }
}
