<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

/**
 * PNL-MED-1 (owner, 15 Dec 2026: "make it all english"): the nine sheets of the clinic's monthly Panel workbooks
 * (PMCare Mediline, MiCare eClaims, AIA Medi-Connect), each saved as one CSV with these English column headings.
 * A Panel portal's own export format is a later slice.
 *
 * Each column maps to a rule field: code, name, generic, strength, unit, diagnosis, diagnosis_code, price and claim
 * (ringgit, stored in sen), max_qty and the four PMCare quantity limits, supplement (Yes or No), or detail (shown only).
 * The key fields identify one line, so next month's list can be compared line by line.
 */
final class PanelMedicineFormats
{
    /** @var array<string, array{panel: string, title: string, key: list<string>, columns: list<array{0: string, 1: string, 2: bool}>}> */
    private const SHEETS = [
        'pmcare_limits' => ['panel' => 'PMCare', 'title' => 'Medicine limits', 'key' => ['code'], 'columns' => [
            ['Code', 'code', true], ['Product name', 'name', true], ['Generic name', 'generic', false], ['Unit', 'unit', false],
            ['Max cost per unit (RM)', 'price', false],
            ['Qty limit ordinary chronic', 'qty_ordinary_chronic', false], ['Qty limit ordinary non-chronic', 'qty_ordinary_non_chronic', false],
            ['Qty limit VIP chronic', 'qty_vip_chronic', false], ['Qty limit VIP non-chronic', 'qty_vip_non_chronic', false],
            ['Supplement', 'supplement', false], ['Status', 'detail', false],
        ]],
        'pmcare_supplements' => ['panel' => 'PMCare', 'title' => 'Supplement list', 'key' => ['code'], 'columns' => [
            ['Code', 'code', true], ['Product name', 'name', true], ['Generic name', 'generic', false],
        ]],
        'micare_hmo_prices' => ['panel' => 'MiCare', 'title' => 'HMO prices', 'key' => ['code'], 'columns' => [
            ['MiCare ID', 'code', true], ['Item name', 'name', true], ['Category', 'detail', false], ['Unit', 'unit', false],
            ['HMO price (RM)', 'price', false],
        ]],
        'micare_hmo_max_qty' => ['panel' => 'MiCare', 'title' => 'HMO maximum quantity', 'key' => ['code'], 'columns' => [
            ['MiCare ID', 'code', true], ['Medicine name', 'name', true], ['Unit price (RM)', 'price', false], ['Unit', 'unit', false],
            ['Max qty', 'max_qty', false], ['Max value (RM)', 'claim', false],
        ]],
        'micare_view_drugs' => ['panel' => 'MiCare', 'title' => 'View Drugs', 'key' => ['code'], 'columns' => [
            ['Drug ID', 'code', true], ['Item name', 'name', true], ['Category', 'detail', false], ['Unit price (RM)', 'price', false],
            ['Unit', 'unit', false],
        ]],
        'micare_ffs' => ['panel' => 'MiCare', 'title' => 'FFS list', 'key' => ['code'], 'columns' => [
            ['MiCare ID', 'code', true], ['Medicine name', 'name', true], ['Generic name', 'generic', false], ['Category', 'detail', false],
            ['Classification', 'detail', false], ['Route', 'detail', false], ['Unit', 'unit', false],
        ]],
        'aia_medicines' => ['panel' => 'AIA', 'title' => 'Medicines', 'key' => ['name', 'strength'], 'columns' => [
            ['Medicine name', 'name', true], ['Strength', 'strength', false], ['Unit', 'unit', false], ['Max unit price (RM)', 'price', false],
            ['Pack size', 'detail', false], ['Generic or original', 'detail', false], ['LTM', 'detail', false],
            ['Allowed companies', 'detail', false], ['Allowed diagnoses', 'detail', false],
        ]],
        'aia_by_diagnosis' => ['panel' => 'AIA', 'title' => 'Medicines by diagnosis', 'key' => ['diagnosis', 'name', 'strength'], 'columns' => [
            ['Diagnosis', 'diagnosis', true], ['Medicine name', 'name', true], ['Strength', 'strength', false], ['Unit', 'unit', false],
            ['Max unit price (RM)', 'price', false], ['Pack size', 'detail', false], ['Generic or original', 'detail', false],
            ['LTM', 'detail', false], ['Allowed companies', 'detail', false],
        ]],
        'aia_max_qty' => ['panel' => 'AIA', 'title' => 'Maximum quantity', 'key' => ['diagnosis', 'code', 'name'], 'columns' => [
            ['Diagnosis', 'diagnosis', true], ['Diagnosis code', 'diagnosis_code', false], ['Medicine', 'name', true],
            ['Medicine code', 'code', false], ['Unit', 'unit', false], ['Strength', 'strength', false],
            ['Max unit price (RM)', 'price', false], ['Max qty', 'max_qty', false], ['Max per claim (RM)', 'claim', false],
        ]],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::SHEETS);
    }

    public static function exists(string $sheet): bool
    {
        return isset(self::SHEETS[$sheet]);
    }

    /** @return array{panel: string, title: string, key: list<string>, columns: list<array{0: string, 1: string, 2: bool}>} */
    public static function sheet(string $sheet): array
    {
        return self::SHEETS[$sheet];
    }

    public static function label(string $sheet): string
    {
        return isset(self::SHEETS[$sheet]) ? self::SHEETS[$sheet]['panel'].' · '.self::SHEETS[$sheet]['title'] : $sheet;
    }

    /** The template's heading row, as the CSV the Panel Officer fills in. */
    public static function headingRow(string $sheet): string
    {
        foreach (self::forPage() as $format) {
            if ($format['key'] === $sheet) {
                return implode(',', $format['columns']);
            }
        }

        return '';
    }

    /** @return list<array{key: string, panel: string, title: string, columns: list<string>, required: list<string>}> */
    public static function forPage(): array
    {
        $out = [];
        foreach (self::SHEETS as $key => $sheet) {
            $columns = [];
            $required = [];
            foreach ($sheet['columns'] as $column) {
                $columns[] = (string) $column[0];
                if ($column[2] === true) {
                    $required[] = (string) $column[0];
                }
            }
            $out[] = ['key' => $key, 'panel' => $sheet['panel'], 'title' => $sheet['title'], 'columns' => $columns, 'required' => $required];
        }

        return $out;
    }
}
