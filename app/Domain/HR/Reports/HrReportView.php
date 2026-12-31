<?php

namespace App\Domain\HR\Reports;

use App\Domain\HR\Attendance\Services\AttendanceSupport;

/**
 * The look of an HR report (owner pick A, 31 Dec 2026, "Kad biru dan bar"): the total and its parts for the blue card,
 * then one bar for each person or claim type, the longest first. Only words and lengths; HrReportService adds up.
 */
final class HrReportView
{
    /**
     * @param  array<int, list<int|float|string>>  $rows  HrReportService::table
     * @param  array<int, string>  $roles
     * @return array{hero: array{label: string, value: string, sub: string, tiles: list<array{string, string}>}, heading: string, legend: array<string, string>, rows: list<array<string, mixed>>}
     */
    public static function make(string $report, array $rows, bool $waiting, array $roles): array
    {
        $sum = fn (int $at): int|float => array_sum(array_column($rows, $at));
        $people = self::count(count($rows), 'person', 'people');
        $time = AttendanceSupport::duration(...);

        [$label, $value, $sub, $tiles, $heading, $legend] = match ($report) {
            'attendance' => ['Total hours worked', $time((int) $sum(2)), $people.', '.self::count($sum(1), 'day', 'days'),
                [['On time', self::onTime($rows)], ['Late', (string) $sum(3)], ['Left early', (string) $sum(4)], ['No clock-out', (string) $sum(5)]], 'Hours by person', []],
            'overtime' => ['Approved overtime', $time((int) $sum(3)), $people.', '.self::count($sum(1), 'request', 'requests'),
                [['Requested', $time((int) $sum(2))], ['Waiting', $time((int) $sum(5))], ['Not approved', $time((int) ($sum(2) - $sum(3) - $sum(5)))]],
                'Overtime by person', ['dark' => 'Approved', 'blue' => 'Waiting', 'grey' => 'Not approved']],
            'leave' => ['Leave taken', self::count($sum(4), 'day', 'days'), $people,
                [['Annual leave', (string) $sum(1)], ['Sick leave', (string) $sum(2)], ['Other', (string) $sum(3)]],
                'Leave by person', ['annual' => 'Annual leave', 'sick' => 'Sick leave', 'other' => 'Other']],
            'training' => ['Training hours', $sum(2).' h', $people.' trained',
                [['Courses attended', (string) $sum(1)], ['Average', $rows === [] ? '–' : round($sum(2) / count($rows), 1).' h'], ['Certificates', (string) $sum(3)]], 'Hours by person', []],
            default => ['Total claims', self::rm($sum($waiting ? 5 : 4)), self::count($sum(1), 'claim', 'claims'),
                [['Paid', self::rm($sum($waiting ? 4 : 3))], ['To pay', self::rm($sum($waiting ? 3 : 2))], ...($waiting ? [['Waiting', self::rm($sum(2))]] : [])],
                'Claims by type', ['dark' => 'Paid', 'blue' => 'To pay', ...($waiting ? ['grey' => 'Waiting'] : [])]],
        };

        $lines = [];
        foreach ($rows as $id => $row) {
            $lines[] = ['name' => (string) $row[0], 'role' => $roles[$id] ?? null, ...self::line($report, $row, $waiting)];
        }
        // PHP keeps equal rows in the order they came in, which is by name.
        usort($lines, fn (array $a, array $b): int => $b['size'] <=> $a['size']);

        return ['hero' => ['label' => $label, 'value' => $value, 'sub' => $sub, 'tiles' => $tiles], 'heading' => $heading, 'legend' => $legend, 'rows' => $lines];
    }

    /**
     * @param  list<int|float|string>  $row
     * @return array{size: int|float, parts: list<array{string, int|float, string}>, value: string, sub: ?string, chips: list<array{string, string}>}
     */
    private static function line(string $report, array $row, bool $waiting): array
    {
        /** @var array<int, int|float> $n every column after the name is a figure */
        $n = array_slice($row, 1, null, true);
        [$size, $parts, $value, $sub, $chips] = match ($report) {
            'attendance' => [$n[2], [['dark', $n[2], '']], $n[2] === 0 ? '–' : AttendanceSupport::duration((int) $n[2]), self::count($n[1], 'day', 'days'),
                self::filled([['amber', $n[3], $n[3].' late'], ['amber', $n[4], $n[4].' left early'], ['red', $n[5], $n[5].' no clock-out']])
                    ?: [$n[6] === 0 ? ['grey', 'No shift planned'] : ['green', 'On time']]],
            'overtime' => [$n[2], [['dark', $n[3], AttendanceSupport::duration((int) $n[3])], ['blue', $n[5], AttendanceSupport::duration((int) $n[5])],
                ['grey', $n[2] - $n[3] - $n[5], AttendanceSupport::duration((int) ($n[2] - $n[3] - $n[5]))]],
                $n[3] === 0 ? '–' : AttendanceSupport::duration((int) $n[3]), 'of '.AttendanceSupport::duration((int) $n[2]), [$n[4] > 0 ? ['blue', $n[4].' waiting'] : ['green', 'Decided']]],
            'leave' => [$n[4], [['annual', $n[1], ''], ['sick', $n[2], ''], ['other', $n[3], '']], self::count($n[4], 'day', 'days'), null,
                self::filled([['grey', $n[1], $n[1].' annual'], ['grey', $n[2], $n[2].' sick'], ['grey', $n[3], $n[3].' other']])],
            'training' => [$n[2], [['dark', $n[2], '']], $n[2].' h', self::count($n[1], 'course', 'courses'),
                [$n[3] > 0 ? ['green', self::count($n[3], 'certificate', 'certificates')] : ['grey', 'No certificate']]],
            default => [$n[$waiting ? 5 : 4], [['dark', $n[$waiting ? 4 : 3], self::rm($n[$waiting ? 4 : 3])], ['blue', $n[$waiting ? 3 : 2], self::rm($n[$waiting ? 3 : 2])],
                ...($waiting ? [['grey', $n[2], self::rm($n[2])]] : [])], self::rm($n[$waiting ? 5 : 4]), self::count($n[1], 'claim', 'claims'), []],
        };

        return ['size' => $size, 'parts' => array_values(array_filter($parts, fn (array $p): bool => $p[1] > 0)), 'value' => $value, 'sub' => $sub, 'chips' => $chips];
    }

    /**
     * Days without a late start, for the people who had a shift planned.
     *
     * @param  array<int, list<int|float|string>>  $rows
     */
    private static function onTime(array $rows): string
    {
        $planned = array_filter($rows, fn (array $r): bool => $r[6] > 0);
        $days = array_sum(array_column($planned, 1));

        return $days === 0 ? '–' : max(0, (int) floor(($days - array_sum(array_column($planned, 3))) / $days * 100)).'%';
    }

    /**
     * @param  list<array{string, int|float|string, string}>  $chips
     * @return list<array{string, string}>
     */
    private static function filled(array $chips): array
    {
        return array_values(array_map(fn (array $c): array => [$c[0], $c[2]], array_filter($chips, fn (array $c): bool => $c[1] > 0)));
    }

    private static function count(int|float|string $n, string $one, string $many): string
    {
        return $n.' '.($n > 0 && $n <= 1 ? $one : $many);
    }

    private static function rm(int|float|string $sen): string
    {
        return 'RM '.number_format((int) $sen / 100, 2);
    }
}
