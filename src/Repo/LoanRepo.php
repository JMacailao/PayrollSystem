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

    /** With deduction_count: the number of payroll deductions taken from the loan. */
    public function forEmployee(int $employeeId): array
    {
        $s = $this->pdo->prepare('SELECT l.*, (SELECT COUNT(*) FROM loan_deductions d WHERE d.loan_id = l.id) AS deduction_count
            FROM loans l WHERE l.employee_id = ? ORDER BY l.start_date, l.id');
        $s->execute([$employeeId]);

        return $s->fetchAll();
    }

    /** True while the loan is open and no payroll deduction has been taken from it. */
    public function isEditable(int $id): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM loans l WHERE l.id = ? AND l.closed_at IS NULL
            AND NOT EXISTS (SELECT 1 FROM loan_deductions d WHERE d.loan_id = l.id)');
        $s->execute([$id]);

        return (int) $s->fetchColumn() === 1;
    }

    /**
     * Corrects an open loan that has no deductions yet; balance is reset to the principal.
     * One conditional UPDATE, so a deduction written concurrently by a finalize wins.
     * MySQL counts only changed rows, so an unchanged save is confirmed by isEditable().
     *
     * @param array{kind:string,principal:string,amortization_per_cutoff:string,start_date:string} $d
     * @return bool false when the loan is closed, has deductions or does not exist
     */
    public function update(int $id, array $d): bool
    {
        $s = $this->pdo->prepare('UPDATE loans SET kind = ?, principal = ?, amortization_per_cutoff = ?, start_date = ?, balance = ?
            WHERE id = ? AND closed_at IS NULL AND NOT EXISTS (SELECT 1 FROM loan_deductions d WHERE d.loan_id = ?)');
        $s->execute([$d['kind'], $d['principal'], $d['amortization_per_cutoff'], $d['start_date'], $d['principal'], $id, $id]);

        return $s->rowCount() === 1 || $this->isEditable($id);
    }

    /** Early payoff: balance 0 and closed (closed_at kept if already set). Allowed any time. */
    public function close(int $id): void
    {
        $this->pdo->prepare('UPDATE loans SET balance = 0, closed_at = COALESCE(closed_at, ?) WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), $id]);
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
