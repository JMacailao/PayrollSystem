<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class PayslipCalculator
{
    public static function compute(PayInputs $in): PayslipResult
    {
        $r = $in->rates;
        $monthly = $in->monthlySalary;
        $zero = Money::round(0);

        if ($in->cutoff !== 1 && $in->cutoff !== 2) {
            throw new InvalidArgumentException('Cutoff must be 1 or 2');
        }
        if (!$monthly->isPositive()) {
            throw new InvalidArgumentException('Monthly salary must be greater than zero');
        }
        if ($in->daysAbsent->isNegative() || $in->minutesLate < 0
            || Money::of($in->otherTaxableEarnings)->isNegative()
            || Money::of($in->otherDeductions)->isNegative()
            || Money::of($in->thirteenthTaxableExcess)->isNegative()) {
            throw new InvalidArgumentException('Absence, lateness, other earnings and deductions must not be negative');
        }

        $basic = Money::round($monthly->dividedBy(2, 10, RoundingMode::HALF_UP));
        $absence = Money::round(Rates::daily($r, $monthly)->multipliedBy($in->daysAbsent));
        $late = Money::round(
            Rates::hourly($r, $monthly)->dividedBy(60, 20, RoundingMode::HALF_UP)->multipliedBy($in->minutesLate)
        );

        $premiumLines = [];
        $premiums = $zero;
        foreach ($in->hours as $key => $hours) {
            $parts = explode(':', (string) $key, 2);
            $day = DayType::tryFrom($parts[0]);
            $kind = count($parts) === 2 ? HourKind::tryFrom($parts[1]) : null;
            if ($day === null || $kind === null) {
                throw new InvalidArgumentException("Invalid hours key: $key");
            }
            $h = Money::of($hours);
            if ($h->isZero()) {
                continue;
            }
            $pay = Rates::premiumPay($r, $monthly, $day, $kind, $h);
            $premiumLines[(string) $key] = $pay;
            $premiums = $premiums->plus($pay);
        }

        $allowanceLines = [];
        $alExempt = $zero;
        $alTaxable = $zero;
        foreach ($in->allowances as $a) {
            $cap = $a['monthlyCap'] ?? null;
            $s = Splits::allowance(
                Money::of($a['amount']),
                (bool) $a['taxable'],
                $cap === null ? null : Money::of($cap),
            );
            $name = (string) $a['name'];
            $prev = $allowanceLines[$name] ?? ['exempt' => $zero, 'taxable' => $zero];
            $allowanceLines[$name] = [
                'exempt' => $prev['exempt']->plus($s['exempt']),
                'taxable' => $prev['taxable']->plus($s['taxable']),
            ];
            $alExempt = $alExempt->plus($s['exempt']);
            $alTaxable = $alTaxable->plus($s['taxable']);
        }

        $leave = Splits::leaveConversion(
            $r,
            $monthly,
            Money::of($in->leaveDays),
            Money::of($in->leaveDaysAlreadyThisYear),
        );

        $other = Money::round($in->otherTaxableEarnings);
        $otherDed = Money::round($in->otherDeductions);
        $thirteenthExcess = Money::round($in->thirteenthTaxableExcess);

        $gross = $basic->plus($premiums)->plus($alTaxable)->plus($leave['taxable'])->plus($other)
            ->minus($absence)->minus($late);
        $nonTaxable = $alExempt->plus($leave['exempt']);

        $sss = Contributions::sss($r, $monthly);
        $ph = Contributions::philhealth($r, $monthly);
        $pi = Contributions::pagibig($r, $monthly);
        $share = static fn (BigDecimal $m): BigDecimal => Contributions::periodShare($m, $in->cutoff);
        $sssEe = $share($sss->employee);
        $phEe = $share($ph->employee);
        $piEe = $share($pi->employee);

        // The 13th-month excess was paid on the 13th-month slip: it is taxed here, not paid again.
        $taxable = $gross->minus($sssEe)->minus($phEe)->minus($piEe)->plus($thirteenthExcess);
        if ($taxable->isNegative()) {
            $taxable = $zero;
        }
        $tax = WithholdingTax::semiMonthly($r, $taxable, $in->minimumWageEarner);

        $loanLines = [];
        $loansTotal = $zero;
        foreach ($in->loans as $l) {
            $d = Splits::loanDeduction(Money::of($l['amortization']), Money::of($l['balance']));
            $loanLines[(int) $l['loanId']] = $d;
            $loansTotal = $loansTotal->plus($d);
        }

        $net = $gross->plus($nonTaxable)->minus($sssEe)->minus($phEe)->minus($piEe)
            ->minus($tax)->minus($loansTotal)->minus($otherDed);

        return new PayslipResult(
            basicPay: $basic,
            absenceDeduction: $absence,
            lateDeduction: $late,
            premiumsTotal: $premiums,
            allowancesExempt: $alExempt,
            allowancesTaxable: $alTaxable,
            leaveExempt: $leave['exempt'],
            leaveTaxable: $leave['taxable'],
            otherTaxableEarnings: $other,
            thirteenthTaxableExcess: $thirteenthExcess,
            grossTaxable: $gross,
            nonTaxable: $nonTaxable,
            sssEe: $sssEe,
            philhealthEe: $phEe,
            pagibigEe: $piEe,
            sssEr: $share($sss->employer),
            sssEc: $share($sss->ec),
            philhealthEr: $share($ph->employer),
            pagibigEr: $share($pi->employer),
            taxableIncome: $taxable,
            withholdingTax: $tax,
            loansTotal: $loansTotal,
            otherDeductions: $otherDed,
            netPay: $net,
            premiumLines: $premiumLines,
            allowanceLines: $allowanceLines,
            loanLines: $loanLines,
        );
    }
}
