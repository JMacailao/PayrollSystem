<?php
declare(strict_types=1);

namespace Payroll\Repo;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Payroll\Calc\Money;

final class LoanRepo
{
    public const KINDS = [
        'SSS_SALARY' => 'SSS salary loan',
        'SSS_CALAMITY' => 'SSS calamity loan',
        'PAGIBIG_MPL' => 'Pag-IBIG multi-purpose loan',
        'PAGIBIG_CALAMITY' => 'Pag-IBIG calamity loan',
        'COMPANY' => 'Company loan',
        'CASH_ADVANCE' => 'Cash advance',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array{employee_id:int,kind:string,principal:string,amortization_per_cutoff:string,start_date:string} $d */
    public function create(array $d): int
    {
        $this->pdo->prepare('INSERT INTO loans (employee_id, kind, principal, amortization_per_cutoff, start_date, balance, closed_at)
            VALUES (?, ?, ?, ?, ?, ?, NULL)')
            ->execute([$d['employee_id'], $d['kind'], $d['principal'], $d['amortization_per_cutoff'], $d['start_date'], $d['principal']]);

        return (int) $this->pdo->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM loans WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public function forEmployee(int $employeeId): array
    {
        $s = $this->pdo->prepare('SELECT * FROM loans WHERE employee_id = ? ORDER BY start_date, id');
        $s->execute([$employeeId]);

        return $s->fetchAll();
    }

    /** Loans that are not closed, started on or before $date, with a positive balance. */
    public function openOn(int $employeeId, DateTimeImmutable $date): array
    {
        $s = $this->pdo->prepare('SELECT * FROM loans WHERE employee_id = ? AND closed_at IS NULL
            AND start_date <= ? AND balance > 0 ORDER BY start_date, id');
        $s->execute([$employeeId, $date->format('Y-m-d')]);

        return $s->fetchAll();
    }

    /**
     * Deducts $amount in one atomic UPDATE (no read-then-write), flooring at 0 and
     * closing the loan when it reaches 0. closed_at is assigned first so it sees
     * the old balance on MySQL (left-to-right SET) as well as SQLite.
     *
     * @throws InvalidArgumentException negative amount
     */
    public function reduceBalance(int $loanId, BigDecimal $amount): void
    {
        if ($amount->isNegative()) {
            throw new InvalidArgumentException('Loan deduction must not be negative');
        }
        $a = (string) Money::round($amount);
        $this->pdo->prepare('UPDATE loans SET
                closed_at = CASE WHEN ROUND(balance - ?, 2) <= 0 THEN COALESCE(closed_at, ?) ELSE closed_at END,
                balance = CASE WHEN ROUND(balance - ?, 2) <= 0 THEN 0 ELSE ROUND(balance - ?, 2) END
            WHERE id = ?')
            ->execute([$a, date('Y-m-d H:i:s'), $a, $a, $loanId]);
    }
}
