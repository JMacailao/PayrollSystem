<?php
declare(strict_types=1);

namespace Payroll\Exceptions;

use RuntimeException;

/** A write was attempted on a finalized (read-only) pay period or one of its rows. */
final class PeriodLocked extends RuntimeException
{
    public static function period(int $periodId): self
    {
        return new self("Pay period $periodId is finalized and cannot be changed");
    }
}
