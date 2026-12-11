<?php
declare(strict_types=1);

namespace Payroll\Calc;

use DateTimeImmutable;
use InvalidArgumentException;

/** Semi-monthly pay dates: 15th and 30th (Feb: last day), moved earlier off weekends and holidays. */
final class PayDates
{
    /** @param list<string> $holidays 'Y-m-d' strings */
    public static function payDate(DateTimeImmutable $periodStart, array $holidays): DateTimeImmutable
    {
        $date = self::nominal($periodStart);
        while ((int) $date->format('N') >= 6 || in_array($date->format('Y-m-d'), $holidays, true)) {
            $date = $date->modify('-1 day');
        }

        return $date;
    }

    public static function periodEnd(DateTimeImmutable $periodStart): DateTimeImmutable
    {
        $end = self::nominal($periodStart);
        if ((int) $periodStart->format('j') === 16) {
            return $periodStart->setDate((int) $periodStart->format('Y'), (int) $periodStart->format('n'), (int) $periodStart->format('t'))->setTime(0, 0);
        }

        return $end;
    }

    /** 15th, or 30th (last day of month if shorter). */
    private static function nominal(DateTimeImmutable $start): DateTimeImmutable
    {
        $day = (int) $start->format('j');
        if ($day !== 1 && $day !== 16) {
            throw new InvalidArgumentException('Period start must be the 1st or 16th, got day ' . $day);
        }
        $target = $day === 1 ? 15 : min(30, (int) $start->format('t'));

        return $start->setDate((int) $start->format('Y'), (int) $start->format('n'), $target)->setTime(0, 0);
    }
}
