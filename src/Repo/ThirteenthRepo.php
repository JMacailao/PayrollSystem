<?php
declare(strict_types=1);

namespace Payroll\Repo;

use PDO;
use Payroll\Calc\Money;
use Payroll\Exceptions\PeriodLocked;

/** Yearly 13th-month runs and their per-employee lines. A finalized run is read-only. */
final class ThirteenthRepo
{
    public const DRAFT = 'draft';
    public const FINALIZED = 'finalized';
    /** Transient status held only inside the finalize transaction (never committed). */
    public const FINALIZING = 'finalizing';

    private const MONEY = ['basic_earned', 'projected', 'amount', 'taxable_excess'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM thirteenth_month_runs WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public function findByYear(int $year): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM thirteenth_month_runs WHERE year = ?');
        $s->execute([$year]);

        return $s->fetch() ?: null;
    }

    /**
     * Lines with employee_no / last_name / first_name, ordered by name. Money columns
     * are returned as 2-decimal strings.
     */
    public function lines(int $runId): array
    {
        $s = $this->pdo->prepare('SELECT l.*, e.employee_no, e.last_name, e.first_name
            FROM thirteenth_month_lines l JOIN employees e ON e.id = l.employee_id
            WHERE l.run_id = ? ORDER BY e.last_name, e.first_name, l.id');
        $s->execute([$runId]);
        $out = [];
        foreach ($s->fetchAll() as $row) {
            foreach (self::MONEY as $f) {
                $row[$f] = (string) Money::round((string) $row[$f]);
            }
            $out[] = $row;
        }

        return $out;
    }

    /** Taxable excess of this employee's line in the year's FINALIZED run, or null. */
    public function finalizedExcess(int $year, int $employeeId): ?string
    {
        $s = $this->pdo->prepare('SELECT l.taxable_excess FROM thirteenth_month_lines l
            JOIN thirteenth_month_runs r ON r.id = l.run_id
            WHERE r.year = ? AND r.status = ? AND l.employee_id = ?');
        $s->execute([$year, self::FINALIZED, $employeeId]);
        $v = $s->fetchColumn();

        return $v === false ? null : (string) Money::round((string) $v);
    }

    public function create(int $year, string $releaseDate): int
    {
        $this->pdo->prepare('INSERT INTO thirteenth_month_runs (year, release_date, status) VALUES (?, ?, ?)')
            ->execute([$year, $releaseDate, self::DRAFT]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @throws PeriodLocked */
    public function updateReleaseDate(int $id, string $releaseDate): void
    {
        $this->assertDraft($id);
        $this->pdo->prepare('UPDATE thirteenth_month_runs SET release_date = ? WHERE id = ?')->execute([$releaseDate, $id]);
    }

    /**
     * Replaces all lines of a draft run.
     *
     * @param list<array{employee_id:int, basic_earned:string, projected:string, amount:string, taxable_excess:string}> $lines
     * @throws PeriodLocked
     */
    public function replaceLines(int $runId, array $lines): void
    {
        $this->assertDraft($runId);
        $this->pdo->prepare('DELETE FROM thirteenth_month_lines WHERE run_id = ?')->execute([$runId]);
        $ins = $this->pdo->prepare('INSERT INTO thirteenth_month_lines
            (run_id, employee_id, basic_earned, projected, amount, taxable_excess) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($lines as $l) {
            $ins->execute([$runId, $l['employee_id'], $l['basic_earned'], $l['projected'], $l['amount'], $l['taxable_excess']]);
        }
    }

    /**
     * Claims a draft run for finalizing (draft → finalizing) with one conditional UPDATE.
     *
     * @throws PeriodLocked the run is not (or no longer) draft
     */
    public function claimForFinalize(int $id): void
    {
        $s = $this->pdo->prepare('UPDATE thirteenth_month_runs SET status = ? WHERE id = ? AND status = ?');
        $s->execute([self::FINALIZING, $id, self::DRAFT]);
        if ($s->rowCount() !== 1) {
            throw PeriodLocked::thirteenthRun($id);
        }
    }

    /**
     * The only way to lock a run: draft/finalizing → finalized.
     *
     * @throws PeriodLocked the run was already finalized (no row matched)
     */
    public function markFinalized(int $id, int $userId): void
    {
        $s = $this->pdo->prepare('UPDATE thirteenth_month_runs SET status = ?, finalized_at = ?, finalized_by = ?
            WHERE id = ? AND status IN (?, ?)');
        $s->execute([self::FINALIZED, date('Y-m-d H:i:s'), $userId, $id, self::DRAFT, self::FINALIZING]);
        if ($s->rowCount() !== 1) {
            throw PeriodLocked::thirteenthRun($id);
        }
    }

    /** @throws PeriodLocked */
    public function assertDraft(int $id): void
    {
        $r = $this->find($id);
        if ($r !== null && $r['status'] === self::FINALIZED) {
            throw PeriodLocked::thirteenthRun($id);
        }
    }
}
