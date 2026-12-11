<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;

final readonly class PayslipResult
{
    private const MONEY = [
        'basicPay', 'absenceDeduction', 'lateDeduction', 'premiumsTotal', 'allowancesExempt',
        'allowancesTaxable', 'leaveExempt', 'leaveTaxable', 'otherTaxableEarnings', 'thirteenthTaxableExcess', 'grossTaxable',
        'nonTaxable', 'sssEe', 'philhealthEe', 'pagibigEe', 'sssEr', 'sssEc', 'philhealthEr',
        'pagibigEr', 'taxableIncome', 'withholdingTax', 'loansTotal', 'otherDeductions', 'netPay',
    ];

    /**
     * @param array<string,BigDecimal> $premiumLines
     * @param array<string,array{exempt:BigDecimal,taxable:BigDecimal}> $allowanceLines
     * @param array<int,BigDecimal> $loanLines
     */
    public function __construct(
        public BigDecimal $basicPay,
        public BigDecimal $absenceDeduction,
        public BigDecimal $lateDeduction,
        public BigDecimal $premiumsTotal,
        public BigDecimal $allowancesExempt,
        public BigDecimal $allowancesTaxable,
        public BigDecimal $leaveExempt,
        public BigDecimal $leaveTaxable,
        public BigDecimal $otherTaxableEarnings,
        /** Taxable non-cash income: included in taxableIncome, excluded from grossTaxable and netPay. */
        public BigDecimal $thirteenthTaxableExcess,
        public BigDecimal $grossTaxable,
        public BigDecimal $nonTaxable,
        public BigDecimal $sssEe,
        public BigDecimal $philhealthEe,
        public BigDecimal $pagibigEe,
        public BigDecimal $sssEr,
        public BigDecimal $sssEc,
        public BigDecimal $philhealthEr,
        public BigDecimal $pagibigEr,
        public BigDecimal $taxableIncome,
        public BigDecimal $withholdingTax,
        public BigDecimal $loansTotal,
        public BigDecimal $otherDeductions,
        public BigDecimal $netPay,
        public array $premiumLines = [],
        public array $allowanceLines = [],
        public array $loanLines = [],
    ) {
    }

    public function toArray(): array
    {
        $out = [];
        foreach (self::MONEY as $f) {
            $out[$f] = (string) $this->$f;
        }
        $out['premiumLines'] = array_map(static fn (BigDecimal $v): string => (string) $v, $this->premiumLines);
        $out['allowanceLines'] = array_map(static fn (array $l): array => [
            'exempt' => (string) $l['exempt'],
            'taxable' => (string) $l['taxable'],
        ], $this->allowanceLines);
        $out['loanLines'] = array_map(static fn (BigDecimal $v): string => (string) $v, $this->loanLines);
        return $out;
    }

    public static function fromArray(array $a): self
    {
        $args = [];
        foreach (self::MONEY as $f) {
            // Snapshots stored before the 13th-month excess field existed read it as zero.
            $args[$f] = BigDecimal::of($f === 'thirteenthTaxableExcess' ? ($a[$f] ?? '0.00') : $a[$f]);
        }
        $args['premiumLines'] = array_map(static fn ($v) => BigDecimal::of($v), $a['premiumLines'] ?? []);
        $args['allowanceLines'] = array_map(static fn (array $l): array => [
            'exempt' => BigDecimal::of($l['exempt']),
            'taxable' => BigDecimal::of($l['taxable']),
        ], $a['allowanceLines'] ?? []);
        $args['loanLines'] = array_map(static fn ($v) => BigDecimal::of($v), $a['loanLines'] ?? []);
        return new self(...$args);
    }
}
