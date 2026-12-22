<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Which theme the page is drawn in: the visitor's choice, or else the season's. */
class Theme
{
    public const COOKIE = 'theme';

    public const THEMES = ['system', 'light', 'dark', 'natal', 'anonovo', 'carnaval'];

    public static function resolve(mixed $chosen): string
    {
        return in_array($chosen, self::THEMES, true) ? $chosen : self::seasonal(today());
    }

    private static function seasonal(CarbonInterface $day): string
    {
        // Month and day as one number: 1227 is December 27.
        $date = $day->month * 100 + $day->day;

        if ($date >= 1227 || $date <= 102) {
            return 'anonovo';
        }

        if ($date >= 1201) {
            return 'natal';
        }

        $ashWednesday = self::easter($day->year)->subDays(46);

        return $day->between($ashWednesday->subDays(11), $ashWednesday) ? 'carnaval' : 'system';
    }

    /** Easter Sunday, by the Gregorian computus; PHP only has it with the calendar extension. */
    private static function easter(int $year): CarbonImmutable
    {
        $golden = $year % 19;
        $century = intdiv($year, 100);
        $rest = $year % 100;
        $epact = (19 * $golden + $century - intdiv($century, 4) - intdiv($century - intdiv($century + 8, 25) + 1, 3) + 15) % 30;
        $weekday = (32 + 2 * ($century % 4) + 2 * intdiv($rest, 4) - $epact - $rest % 4) % 7;
        $late = intdiv($golden + 11 * $epact + 22 * $weekday, 451);
        $offset = $epact + $weekday - 7 * $late + 114;

        return CarbonImmutable::create($year, intdiv($offset, 31), $offset % 31 + 1);
    }
}
