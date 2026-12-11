<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;

final readonly class PayInputs
{
    public BigDecimal $daysAbsent;

    /**
     * @param array<string,string> $hours "DAYTYPE:KIND" => hours
     * @param list<array{name:string,amount:string,taxable:bool,monthlyCap:?string}> $allowances
     * @param list<array{loanId:int,label:string,amortization:string,balance:string}> $loans
     */
    public function __construct(
        public BigDecimal $monthlySalary,
        public int $cutoff,
        public RateSettings $rates,
        public bool $minimumWageEarner = false,
        BigDecimal|string $daysAbsent = '0',
        public int $minutesLate = 0,
        public array $hours = [],
        public array $allowances = [],
        public string $leaveDays = '0',
        public string $leaveDaysAlreadyThisYear = '0',
        public array $loans = [],
        public string $otherTaxableEarnings = '0',
        public string $otherDeductions = '0',
        /** 13th-month pay over the tax-free cap, already paid on the 13th-month slip: taxable only, never paid again. */
        public string $thirteenthTaxableExcess = '0',
    ) {
        $this->daysAbsent = Money::of($daysAbsent);
    }
}
