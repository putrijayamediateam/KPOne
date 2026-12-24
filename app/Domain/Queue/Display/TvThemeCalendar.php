<?php

namespace App\Domain\Queue\Display;

use Carbon\CarbonImmutable;

/**
 * TV themes (owner, 23 Dec 2026): which festival theme the waiting-room TV shows on a branch-local date when the
 * branch leaves its theme on "auto". Each festival runs from a week before its day to the end of its season.
 */
final class TvThemeCalendar
{
    public const AUTO = 'auto';

    public const NORMAL = 'normal';

    public const THEMES = [self::NORMAL, 'raya', 'cny', 'deepavali', 'christmas', 'merdeka'];

    public const CHOICES = [self::AUTO, ...self::THEMES];

    /**
     * First day of the moving festivals in Malaysia (2028 Hari Raya and Deepavali are tentative).
     * shortcut: dates are listed by hand to 2028; add each new year's dates once they are gazetted.
     *
     * @var array<string, list<string>>
     */
    private const MOVING = [
        'cny' => ['2026-02-17', '2027-02-06', '2028-01-26'],
        'raya' => ['2026-03-21', '2027-03-10', '2028-02-27'],
        'deepavali' => ['2026-11-08', '2027-10-29', '2028-10-17'],
    ];

    /** Days before and after a moving festival's first day that its theme shows. */
    private const SEASON = ['cny' => [7, 14], 'raya' => [7, 29], 'deepavali' => [7, 7]];

    public static function resolve(string $choice, CarbonImmutable $localDate): string
    {
        if ($choice !== self::AUTO) {
            return in_array($choice, self::THEMES, true) ? $choice : self::NORMAL;
        }

        $day = $localDate->format('m-d');
        if ($day >= '12-15' && $day <= '12-26') {
            return 'christmas';
        }

        // Merdeka (31 Aug) through Hari Malaysia (16 Sep).
        if ($day >= '08-24' && $day <= '09-16') {
            return 'merdeka';
        }

        foreach (self::MOVING as $theme => $dates) {
            [$before, $after] = self::SEASON[$theme];
            foreach ($dates as $date) {
                $first = CarbonImmutable::parse($date);
                if ($localDate->betweenIncluded($first->subDays($before), $first->addDays($after))) {
                    return $theme;
                }
            }
        }

        return self::NORMAL;
    }
}
