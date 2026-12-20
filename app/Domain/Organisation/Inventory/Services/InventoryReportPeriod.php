<?php

declare(strict_types=1);

namespace App\Domain\Organisation\Inventory\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/**
 * Owner, 21 Dec 2026 (prototype, card A "Ikut prototype sebijik"): every inventory report has the same period filter,
 * This month, Last month, Last 30 days or Choose dates (From and To), in the branch's time zone. Dates are inclusive.
 */
final class InventoryReportPeriod
{
    public const KEYS = ['month', 'last', '30', 'pick'];

    /**
     * @param  array<string, mixed>  $query
     * @return array{key: string, from: string, to: string, label: string, days: int}
     */
    public static function from(array $query, string $zone, ?CarbonImmutable $now = null): array
    {
        $data = Validator::make($query, [
            'period' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', self::KEYS)],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();
        $today = ($now ?? CarbonImmutable::now())->setTimezone($zone)->startOfDay();
        // A link with From or To and no period (older links, CSV links) is a chosen range; a month (Y-m) is that month.
        $month = is_string($query['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $query['month']) === 1 ? $query['month'] : null;
        $key = (string) ($data['period'] ?? (isset($data['from']) || isset($data['to']) || $month !== null ? 'pick' : 'month'));
        if ($key === 'pick' && $month !== null && ! isset($data['from']) && ! isset($data['to'])) {
            $first = CarbonImmutable::parse($month.'-01', $zone);
            $data['from'] = $first->toDateString();
            $data['to'] = min($first->endOfMonth()->toDateString(), $today->toDateString());
        }
        [$from, $to] = match ($key) {
            'last' => [$today->startOfMonth()->subMonthNoOverflow(), $today->startOfMonth()->subDay()],
            '30' => [$today->subDays(29), $today],
            'pick' => [
                isset($data['from']) ? CarbonImmutable::parse((string) $data['from'], $zone) : $today->startOfMonth(),
                isset($data['to']) ? CarbonImmutable::parse((string) $data['to'], $zone) : $today,
            ],
            default => [$today->startOfMonth(), $today],
        };
        // A chosen range is passed on as chosen, so each report refuses what it cannot show (a future date, too long).
        if ($key !== 'pick' && $to->greaterThan($today)) {
            $to = $today;
        }
        $label = $from->format('j M Y').' – '.$to->format('j M Y');

        return ['key' => $key, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'label' => $label, 'days' => (int) $from->diffInDays($to) + 1];
    }
}
