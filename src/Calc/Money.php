<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class Money
{
    /** Parse into a BigDecimal. Floats are rejected with a TypeError (strict types). */
    public static function of(BigDecimal|int|string $v): BigDecimal
    {
        return $v instanceof BigDecimal ? $v : BigDecimal::of($v);
    }

    /** Round to centavos (scale 2, half-up). Call once per line item. */
    public static function round(BigDecimal|int|string $v): BigDecimal
    {
        return self::of($v)->toScale(2, RoundingMode::HALF_UP);
    }

    public static function zero(): BigDecimal
    {
        return BigDecimal::zero();
    }
}
