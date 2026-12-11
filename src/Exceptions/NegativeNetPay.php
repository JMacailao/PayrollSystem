<?php
declare(strict_types=1);

namespace Payroll\Exceptions;

use RuntimeException;

/** Finalizing was refused because one or more employees would get a negative net pay. */
final class NegativeNetPay extends RuntimeException
{
    /** @param list<string> $employeeNames */
    public function __construct(private readonly array $employeeNames)
    {
        parent::__construct('Net pay is negative for: ' . implode('; ', $employeeNames));
    }

    /** @return list<string> */
    public function getEmployeeNames(): array
    {
        return $this->employeeNames;
    }
}
