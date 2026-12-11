<?php
declare(strict_types=1);

namespace Payroll\Repo;

use Brick\Math\BigDecimal;
use PDO;
use Payroll\Exceptions\PeriodLocked;

final class PayrollEntryRepo
{
    /** Input columns staff may edit on a draft entry. */
    private const INPUTS = ['days_absent', 'minutes_late', 'hours', 'leave_days', 'skip_loans',
        'other_taxable_earnings', 'other_deductions'];

    private PayPeriodRepo $periods;

    public function __construct(private readonly PDO $pdo)
    {
        $this->periods = new PayPeriodRepo($pdo);
    }

    public function find(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM payroll_entries WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    /** Entries of a period with employee_no / last_name / first_name, ordered by name. */
    public function forPeriod(int $periodId): array
    {
        $s = $this->pdo->prepare('SELECT pe.*, e.employee_no, e.last_name, e.first_name
            FROM payroll_entries pe JOIN employees e ON e.id = pe.employee_id
            WHERE pe.pay_period_id = ? ORDER BY e.last_name, e.first_name, pe.id');
        $s->execute([$periodId]);

        return $s->fetchAll();
    }

    /** A new entry with zero inputs. */
    public function create(int $periodId, int $employeeId): int
    {
        $this->periods->assertDraft($periodId);
        $this->pdo->prepare('INSERT INTO payroll_entries (pay_period_id, employee_id, days_absent, minutes_late, hours,
            leave_days, skip_loans, other_taxable_earnings, other_deductions) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$periodId, $employeeId, '0', 0, '{}', '0', 0, '0', '0']);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Updates the given input fields (others unchanged). `hours` is an array
     * ("DAYTYPE:KIND" => hours) and is stored as JSON; `skip_loans` is a bool.
     *
     * The UPDATE matches only while the entry's period is draft, so a finalize that
     * claimed the period after any earlier read still wins. MySQL's rowCount() counts
     * changed rows, so a 0 is double-checked: an unchanged save of a draft entry is fine.
     *
     * @throws PeriodLocked
     */
    public function update(int $id, array $d): void
    {
        $entry = $this->find($id);
        if ($entry === null) {
            return;
        }
        $periodId = (int) $entry['pay_period_id'];
        if (!$this->periodIsDraft($periodId)) {
            throw PeriodLocked::period($periodId);
        }
        $set = [];
        $vals = [];
        foreach (self::INPUTS as $f) {
            if (!array_key_exists($f, $d)) {
                continue;
            }
            $v = $d[$f];
            $v = match ($f) {
                'hours' => json_encode((object) $v, JSON_THROW_ON_ERROR),
                'skip_loans' => $v ? 1 : 0,
                'minutes_late' => (int) $v,
                default => (string) $v,
            };
            $set[] = "$f = ?";
            $vals[] = $v;
        }
        if ($set === []) {
            return;
        }
        $s = $this->pdo->prepare('UPDATE payroll_entries SET ' . implode(', ', $set)
            . ' WHERE id = ? AND pay_period_id IN (SELECT id FROM pay_periods WHERE id = ? AND status = ?)');
        $s->execute([...$vals, $id, $periodId, PayPeriodRepo::DRAFT]);
        if ($s->rowCount() === 0 && !($this->find($id) !== null && $this->periodIsDraft($periodId))) {
            throw PeriodLocked::period($periodId);
        }
    }

    private function periodIsDraft(int $periodId): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM pay_periods WHERE id = ? AND status = ?');
        $s->execute([$periodId, PayPeriodRepo::DRAFT]);

        return (int) $s->fetchColumn() === 1;
    }

    /**
     * Removes a draft entry and its loan deductions. The entry row is deleted only while
     * its period is draft; callers run this in a transaction.
     *
     * @throws PeriodLocked
     */
    public function delete(int $id): void
    {
        $this->assertEntryDraft($id);
        $this->pdo->prepare('DELETE FROM loan_deductions WHERE payroll_entry_id = ?')->execute([$id]);
        $s = $this->pdo->prepare('DELETE FROM payroll_entries WHERE id = ?
            AND pay_period_id IN (SELECT id FROM pay_periods WHERE status = ?)');
        $s->execute([$id, PayPeriodRepo::DRAFT]);
        if ($s->rowCount() !== 1 && $this->find($id) !== null) {
            throw PeriodLocked::period((int) $this->find($id)['pay_period_id']);
        }
    }

    /** @throws PeriodLocked */
    public function saveResult(int $id, string $resultJson, string $netPay): void
    {
        $this->assertEntryDraft($id);
        $this->pdo->prepare('UPDATE payroll_entries SET result = ?, net_pay = ? WHERE id = ?')
            ->execute([$resultJson, $netPay, $id]);
    }

    /** @throws PeriodLocked */
    public function addLoanDeduction(int $entryId, int $loanId, string $amount): void
    {
        $this->assertEntryDraft($entryId);
        $this->pdo->prepare('INSERT INTO loan_deductions (payroll_entry_id, loan_id, amount) VALUES (?, ?, ?)')
            ->execute([$entryId, $loanId, $amount]);
    }

    /**
     * Leave days on this employee's entries in finalized periods starting in $year,
     * excluding entry $excludeEntryId. Returned as a decimal string.
     */
    public function finalizedLeaveDays(int $employeeId, int $year, int $excludeEntryId): string
    {
        $s = $this->pdo->prepare('SELECT pe.leave_days FROM payroll_entries pe
            JOIN pay_periods p ON p.id = pe.pay_period_id
            WHERE pe.employee_id = ? AND pe.id <> ? AND p.status = ? AND p.start_date >= ? AND p.start_date <= ?');
        $s->execute([$employeeId, $excludeEntryId, PayPeriodRepo::FINALIZED, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);
        $sum = BigDecimal::zero();
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $v) {
            $sum = $sum->plus(BigDecimal::of((string) $v));
        }

        return (string) $sum;
    }

    /**
     * Every entry in periods starting in $year: employee_id, start_date, period status
     * and the stored result snapshot, ordered by employee and start date.
     */
    public function forYear(int $year): array
    {
        $s = $this->pdo->prepare('SELECT pe.employee_id, pe.result, p.start_date, p.status FROM payroll_entries pe
            JOIN pay_periods p ON p.id = pe.pay_period_id
            WHERE p.start_date >= ? AND p.start_date <= ? ORDER BY pe.employee_id, p.start_date');
        $s->execute([sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);

        return $s->fetchAll();
    }

    private function assertEntryDraft(int $id): void
    {
        $e = $this->find($id);
        if ($e !== null) {
            $this->periods->assertDraft((int) $e['pay_period_id']);
        }
    }
}
