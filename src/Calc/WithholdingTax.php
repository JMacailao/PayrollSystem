<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;

/** Semi-monthly withholding tax on compensation (BIR TRAIN table from RateSettings). */
final class WithholdingTax
{
    public static function semiMonthly(RateSettings $r, BigDecimal $taxable, bool $minimumWageEarner = false): BigDecimal
    {
        if ($minimumWageEarner || !$taxable->isPositive()) {
            return Money::round(0);
        }
        $bracket = $r->taxBrackets[0];
        foreach ($r->taxBrackets as $b) {
            if ($b[0]->isLessThan($taxable)) {
                $bracket = $b;
            }
        }
        [$over, $base, $rate] = $bracket;

        return Money::round($base->plus($rate->multipliedBy($taxable->minus($over))));
    }
}
