<?php
declare(strict_types=1);

namespace Payroll\Repo;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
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

    public function reduceBalance(int $loanId, BigDecimal $amount): void
    {
        $loan = $this->find($loanId);
        if ($loan === null) {
            return;
        }
        $new = BigDecimal::of((string) $loan['balance'])->minus($amount);
        if ($new->isNegative()) {
            $new = BigDecimal::zero();
        }
        $new = Money::round($new);
        $closedAt = $new->isZero() ? date('Y-m-d H:i:s') : null;
        $this->pdo->prepare('UPDATE loans SET balance = ?, closed_at = ? WHERE id = ?')
            ->execute([(string) $new, $closedAt, $loanId]);
    }
}
