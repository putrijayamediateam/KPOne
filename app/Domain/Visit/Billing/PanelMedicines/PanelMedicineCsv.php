<?php

namespace App\Domain\Visit\Billing\PanelMedicines;

use Illuminate\Validation\ValidationException;

/**
 * PNL-MED-1: reads one sheet of a Panel's monthly workbook, saved as CSV with the template's English headings
 * (PanelMedicineFormats). The heading row must match the template: every required column present, no column the
 * template does not know (so a wrong sheet is refused, not half read). Each line becomes one rule; nothing is guessed.
 */
final class PanelMedicineCsv
{
    public const MAX_BYTES = 5_242_880;

    public const MAX_ROWS = 10_000;

    private const MAX_ERRORS = 5;

    /** Rule fields compared between months (details are compared as one field). */
    public const FIELDS = [
        'panel_code', 'name', 'generic_name', 'strength', 'unit', 'diagnosis', 'diagnosis_code', 'price_limit_sen', 'max_quantity',
        'qty_ordinary_chronic', 'qty_ordinary_non_chronic', 'qty_vip_chronic', 'qty_vip_non_chronic', 'claim_limit_sen', 'is_supplement', 'details',
    ];

    private const LIMITS = ['panel_code' => 80, 'name' => 300, 'generic_name' => 2000, 'strength' => 120, 'unit' => 80, 'diagnosis' => 300, 'diagnosis_code' => 40];

    private const TARGET = [
        'code' => 'panel_code', 'name' => 'name', 'generic' => 'generic_name', 'strength' => 'strength', 'unit' => 'unit',
        'diagnosis' => 'diagnosis', 'diagnosis_code' => 'diagnosis_code', 'price' => 'price_limit_sen', 'claim' => 'claim_limit_sen',
        'max_qty' => 'max_quantity', 'qty_ordinary_chronic' => 'qty_ordinary_chronic', 'qty_ordinary_non_chronic' => 'qty_ordinary_non_chronic',
        'qty_vip_chronic' => 'qty_vip_chronic', 'qty_vip_non_chronic' => 'qty_vip_non_chronic', 'supplement' => 'is_supplement',
    ];

    /**
     * @return list<array<string, mixed>> one array per line, keyed by rule column, plus row_key and line
     */
    public static function read(string $content, string $sheet): array
    {
        $format = PanelMedicineFormats::sheet($sheet);
        $content = self::normalise($content);
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            self::refuse('The file could not be read. Try again.');
        }
        fwrite($handle, $content);
        rewind($handle);
        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d): int => substr_count($firstLine, $d))->first();

        $columns = null;
        $rows = [];
        $errors = [];
        $seen = [];
        $line = 0;
        while (($cells = fgetcsv($handle, 0, (string) $delimiter, '"', '')) !== false) {
            $line++;
            $cells = array_map(static fn (mixed $c): string => trim((string) preg_replace('/\s+/u', ' ', (string) $c)), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($columns === null) {
                $columns = self::columns($cells, $format);

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);
                self::refuse('The file has more than '.number_format(self::MAX_ROWS).' lines. Split the sheet and ask for help.');
            }
            $row = ['line' => $line, 'details' => []];
            $bad = [];
            foreach ($columns as $index => [$heading, $field]) {
                $value = $cells[$index] ?? '';
                if ($field === 'detail') {
                    if ($value !== '') {
                        $row['details'][$heading] = mb_substr($value, 0, 500);
                    }

                    continue;
                }
                $target = self::TARGET[$field];
                try {
                    $row[$target] = match ($field) {
                        'price', 'claim' => self::money($value),
                        'max_qty', 'qty_ordinary_chronic', 'qty_ordinary_non_chronic', 'qty_vip_chronic', 'qty_vip_non_chronic' => self::quantity($value),
                        'supplement' => self::yesNo($value),
                        default => self::text($value, self::LIMITS[$target] ?? 300),
                    };
                } catch (\InvalidArgumentException $e) {
                    $errors[] = 'Line '.$line.', '.$heading.': '.$e->getMessage();
                    $bad[$heading] = true;
                }
            }
            foreach ($columns as [$heading, $field, $required]) {
                if ($required && ($row[self::TARGET[$field]] ?? null) === null && ! isset($bad[$heading])) {
                    $errors[] = 'Line '.$line.', '.$heading.': it is empty.';
                }
            }
            $key = implode(' | ', array_map(static fn (string $f): string => mb_strtolower((string) ($row[self::TARGET[$f]] ?? '')), $format['key']));
            $row['row_key'] = mb_substr($key, 0, 400);
            if (isset($seen[$row['row_key']]) && trim(str_replace('|', '', $row['row_key'])) !== '') {
                $errors[] = 'Lines '.$seen[$row['row_key']].' and '.$line.' are the same line ('.implode(', ', array_map(static fn (string $f): string => self::headingOf($format, $f), $format['key'])).').';
            }
            $seen[$row['row_key']] ??= $line;
            $rows[] = $row;
            if (count($errors) >= self::MAX_ERRORS) {
                break;
            }
        }
        fclose($handle);
        if ($columns === null) {
            self::refuse('The first row must hold the column names of the template.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, self::MAX_ERRORS)]);
        }
        if ($rows === []) {
            self::refuse('The file has no lines under the column names.');
        }

        return $rows;
    }

    /** Plain UTF-8 text without a byte-order mark; anything binary is refused. */
    public static function normalise(string $content): string
    {
        if ($content === '' || str_contains($content, "\0")) {
            self::refuse('Choose a CSV file.');
        }
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            // Spreadsheet programs often save CSV in the Windows character set.
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", $content);
    }

    /**
     * @param  list<string>  $headings
     * @param  array{panel: string, title: string, key: list<string>, columns: list<array{0: string, 1: string, 2: bool}>}  $format
     * @return array<int, array{0: string, 1: string, 2: bool}>
     */
    private static function columns(array $headings, array $format): array
    {
        $known = [];
        foreach ($format['columns'] as $column) {
            $known[mb_strtolower($column[0])] = $column;
        }
        $columns = [];
        $unknown = [];
        foreach ($headings as $index => $heading) {
            if ($heading === '') {
                continue;
            }
            $column = $known[mb_strtolower($heading)] ?? null;
            if ($column === null) {
                $unknown[] = $heading;

                continue;
            }
            if (in_array($column, $columns, true)) {
                self::refuse('The column "'.$heading.'" appears twice.');
            }
            $columns[$index] = $column;
        }
        $title = $format['panel'].' · '.$format['title'];
        if ($unknown !== []) {
            self::refuse('These columns are not in the '.$title.' template: '.implode(', ', array_slice($unknown, 0, 5)).'. Check that you chose the right sheet.');
        }
        $missing = array_values(array_map(static fn (array $c): string => $c[0], array_filter($format['columns'], static fn (array $c): bool => $c[2] && ! in_array($c, $columns, true))));
        if ($missing !== []) {
            self::refuse('The '.$title.' template needs these columns: '.implode(', ', $missing).'.');
        }

        return $columns;
    }

    /** @param array{columns: list<array{0: string, 1: string, 2: bool}>} $format */
    private static function headingOf(array $format, string $field): string
    {
        foreach ($format['columns'] as $column) {
            if ($column[1] === $field) {
                return $column[0];
            }
        }

        return $field;
    }

    private static function text(string $value, int $limit): ?string
    {
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $limit) {
            throw new \InvalidArgumentException('it is longer than '.$limit.' characters.');
        }

        return $value;
    }

    /** Ringgit with up to 2 decimals ("2.23", "RM 1,234.50"); empty or "-" means none. Returns sen. */
    private static function money(string $value): ?int
    {
        $plain = str_replace([',', ' '], '', preg_replace('/^RM/i', '', $value) ?? '');
        if ($plain === '' || $plain === '-') {
            return null;
        }
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $plain, $m) !== 1) {
            throw new \InvalidArgumentException('"'.mb_substr($value, 0, 30).'" is not an amount in ringgit, like 12.50.');
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** A quantity with up to 3 decimals; empty or "-" means none. */
    private static function quantity(string $value): ?string
    {
        $plain = str_replace(',', '', $value);
        if ($plain === '' || $plain === '-') {
            return null;
        }
        if (preg_match('/^\d{1,9}(\.\d{1,3})?$/', $plain) !== 1) {
            throw new \InvalidArgumentException('"'.mb_substr($value, 0, 30).'" is not a quantity, like 30.');
        }

        [$whole, $fraction] = array_pad(explode('.', $plain), 2, '');

        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 3, '0');
    }

    private static function yesNo(string $value): bool
    {
        return match (mb_strtolower($value)) {
            '', 'no' => false,
            'yes' => true,
            default => throw new \InvalidArgumentException('write Yes or No.'),
        };
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
