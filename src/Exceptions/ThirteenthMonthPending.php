<?php
declare(strict_types=1);

namespace Payroll\Exceptions;

use DomainException;

/** The Dec 16–31 cutoff cannot be finalized while that year's 13th-month run is still draft. */
final class ThirteenthMonthPending extends DomainException
{
    public static function forYear(int $year): self
    {
        return new self("The $year 13th-month run is still draft. Finalize it before finalizing the December 16–31 payroll.");
    }
}
