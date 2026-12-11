<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Exempt/taxable splits for allowances and leave conversion, and loan deduction capping. */
final class Splits
{
    /** @return array{exempt: BigDecimal, taxable: BigDecimal} */
    public static function allowance(BigDecimal $amountPerCutoff, bool $taxable, ?BigDecimal $monthlyExemptCap): array
    {
        if ($amountPerCutoff->isNegative()) {
            throw new InvalidArgumentException('Amount must not be negative');
        }
        $amount = Money::round($amountPerCutoff);
        if ($taxable) {
            return ['exempt' => Money::round(0), 'taxable' => $amount];
        }
        if ($monthlyExemptCap === null) {
            return ['exempt' => $amount, 'taxable' => Money::round(0)];
        }
        $perCutoffCap = Money::round($monthlyExemptCap->dividedBy(2, 20, RoundingMode::HALF_UP));
        $exempt = $amount->isGreaterThan($perCutoffCap) ? $perCutoffCap : $amount;

        return ['exempt' => $exempt, 'taxable' => Money::round($amount->minus($exempt))];
    }

    /** @return array{exempt: BigDecimal, taxable: BigDecimal} */
    public static function leaveConversion(
        RateSettings $r,
        BigDecimal $monthly,
        BigDecimal $days,
        BigDecimal $daysAlreadyConvertedThisYear,
    ): array {
        if ($days->isNegative() || $daysAlreadyConvertedThisYear->isNegative()) {
            throw new InvalidArgumentException('Days must not be negative');
        }
        $remaining = $r->leaveExemptDaysPerYear->minus($daysAlreadyConvertedThisYear);
        $exemptDays = $remaining->isNegative() ? BigDecimal::zero() : $remaining;
        if ($exemptDays->isGreaterThan($days)) {
            $exemptDays = $days;
        }
        $taxableDays = $days->minus($exemptDays);
        $daily = Rates::daily($r, $monthly);

        return [
            'exempt' => Money::round($daily->multipliedBy($exemptDays)),
            'taxable' => Money::round($daily->multipliedBy($taxableDays)),
        ];
    }

    public static function loanDeduction(BigDecimal $amortization, BigDecimal $balance): BigDecimal
    {
        $m = $amortization->isLessThan($balance) ? $amortization : $balance;

        return Money::round($m->isNegative() ? BigDecimal::zero() : $m);
    }
}
