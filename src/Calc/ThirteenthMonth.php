<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** 13th-month pay (PD 851): basic salary earned in the year / 12; the part above the tax-free cap is taxable. */
final class ThirteenthMonth
{
    /** @return array{amount: BigDecimal, taxableExcess: BigDecimal} */
    public static function compute(RateSettings $r, BigDecimal $basicEarnedTotal): array
    {
        $amount = Money::round($basicEarnedTotal->dividedBy(12, 10, RoundingMode::HALF_UP));
        $excess = $amount->minus($r->thirteenthExemptCap);

        return [
            'amount' => $amount,
            'taxableExcess' => Money::round($excess->isPositive() ? $excess : BigDecimal::zero()),
        ];
    }
}
