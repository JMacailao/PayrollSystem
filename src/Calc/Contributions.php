<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Monthly government contributions; every number comes from RateSettings. */
final class Contributions
{
    public static function sss(RateSettings $r, BigDecimal $monthly): Contribution
    {
        $s = $r->sss;
        $step = $s['mscStep'];
        $units = $monthly->plus($step->dividedBy(2, 10, RoundingMode::HALF_UP))
            ->dividedBy($step, 0, RoundingMode::FLOOR);
        $msc = $step->multipliedBy($units);
        if ($msc->isLessThan($s['mscMin'])) {
            $msc = $s['mscMin'];
        }
        if ($msc->isGreaterThan($s['mscMax'])) {
            $msc = $s['mscMax'];
        }
        $ec = $msc->isLessThan($s['ecThreshold']) ? $s['ecLow'] : $s['ecHigh'];

        return new Contribution(
            Money::round($msc->multipliedBy($s['eeRate'])),
            Money::round($msc->multipliedBy($s['erRate'])),
            Money::round($ec),
        );
    }

    public static function philhealth(RateSettings $r, BigDecimal $monthly): Contribution
    {
        $p = $r->philhealth;
        $base = $monthly;
        if ($base->isLessThan($p['floor'])) {
            $base = $p['floor'];
        }
        if ($base->isGreaterThan($p['ceiling'])) {
            $base = $p['ceiling'];
        }
        $half = Money::round($base->multipliedBy($p['rate'])->dividedBy(2, 10, RoundingMode::HALF_UP));

        return new Contribution($half, $half, Money::round(0));
    }

    public static function pagibig(RateSettings $r, BigDecimal $monthly): Contribution
    {
        $p = $r->pagibig;
        $base = $monthly->isGreaterThan($p['salaryCap']) ? $p['salaryCap'] : $monthly;
        $eeRate = $monthly->isLessThanOrEqualTo($p['lowThreshold']) ? $p['eeRateLow'] : $p['eeRate'];

        return new Contribution(
            Money::round($base->multipliedBy($eeRate)),
            Money::round($base->multipliedBy($p['erRate'])),
            Money::round(0),
        );
    }

    /** Cutoff 1 deducts half (rounded); cutoff 2 deducts the remainder. */
    public static function periodShare(BigDecimal $monthly, int $cutoff): BigDecimal
    {
        $first = Money::round($monthly->dividedBy(2, 10, RoundingMode::HALF_UP));
        return $cutoff === 1 ? $first : Money::round($monthly)->minus($first);
    }
}
