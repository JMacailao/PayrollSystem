<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Daily/hourly rates and premium pay for holidays, rest days, OT and night differential. */
final class Rates
{
    private const SCALE = 20;

    /** Unrounded daily rate = monthly x 12 / factor. */
    public static function daily(RateSettings $r, BigDecimal $monthly): BigDecimal
    {
        return $monthly->multipliedBy(12)->dividedBy($r->dailyRateFactor, self::SCALE, RoundingMode::HALF_UP);
    }

    /** Unrounded hourly rate = daily / 8. */
    public static function hourly(RateSettings $r, BigDecimal $monthly): BigDecimal
    {
        return self::daily($r, $monthly)->dividedBy(8, self::SCALE, RoundingMode::HALF_UP);
    }

    /** @throws InvalidArgumentException on negative hours */
    public static function premiumPay(
        RateSettings $r,
        BigDecimal $monthly,
        DayType $day,
        HourKind $kind,
        BigDecimal $hours,
    ): BigDecimal {
        if ($hours->isNegative()) {
            throw new InvalidArgumentException('Hours must not be negative');
        }
        $hourly = self::hourly($r, $monthly);
        $rate = $r->dayRates[$day->value]['rate'];
        $otRate = $r->dayRates[$day->value]['otRate'];

        $multiplier = match ($kind) {
            HourKind::REGULAR => ($day->isRestDay() && $r->dailyRateFactor !== 365)
                ? $rate
                : $rate->minus(1),
            HourKind::OT => $otRate,
            HourKind::ND => $r->ndRate->multipliedBy($rate),
            HourKind::ND_OT => $r->ndRate->multipliedBy($otRate),
        };

        return Money::round($hourly->multipliedBy($multiplier)->multipliedBy($hours));
    }
}
