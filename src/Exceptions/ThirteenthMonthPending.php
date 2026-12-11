<?php
declare(strict_types=1);

namespace Payroll\Exceptions;

use DomainException;

/** The Dec 16–31 cutoff cannot be finalized until that year's 13th-month run is finalized (draft or missing). */
final class ThirteenthMonthPending extends DomainException
{
    public static function forYear(int $year): self
    {
        return new self("Finalize the $year 13th-month run before finalizing the December 16–31 payroll.");
    }
}
