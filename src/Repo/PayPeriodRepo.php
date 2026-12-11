<?php
declare(strict_types=1);

namespace Payroll\Repo;

use PDO;
use Payroll\Exceptions\PeriodLocked;

final class PayPeriodRepo
{
    public const DRAFT = 'draft';
    public const FINALIZED = 'finalized';
    /** Transient status held only inside the finalize transaction (never committed). */
    public const FINALIZING = 'finalizing';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM pay_periods WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public function findByStart(string $start): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM pay_periods WHERE start_date = ?');
        $s->execute([$start]);

        return $s->fetch() ?: null;
    }

    /** Newest first. */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM pay_periods ORDER BY start_date DESC')->fetchAll();
    }

    /** @return array<string,true> start dates ('Y-m-d') of finalized periods starting in $year */
    public function finalizedStarts(int $year): array
    {
        $s = $this->pdo->prepare('SELECT start_date FROM pay_periods WHERE status = ? AND start_date >= ? AND start_date <= ?');
        $s->execute([self::FINALIZED, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);

        return array_fill_keys(array_map('strval', $s->fetchAll(PDO::FETCH_COLUMN)), true);
    }

    public function isFinalized(int $id): bool
    {
        $p = $this->find($id);

        return $p !== null && $p['status'] === self::FINALIZED;
    }

    /** @param string $start,$end,$payDate 'Y-m-d' */
    public function create(string $start, string $end, string $payDate): int
    {
        $this->pdo->prepare('INSERT INTO pay_periods (start_date, end_date, pay_date, status) VALUES (?, ?, ?, ?)')
            ->execute([$start, $end, $payDate, self::DRAFT]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Draft periods only; the only editable field is pay_date. */
    public function update(int $id, array $d): void
    {
        $this->assertDraft($id);
        if (array_key_exists('pay_date', $d)) {
            $this->pdo->prepare('UPDATE pay_periods SET pay_date = ? WHERE id = ?')->execute([$d['pay_date'], $id]);
        }
    }

    /**
     * Draft periods only; removes the period, its entries and their loan deductions.
     * The period row is deleted conditionally (status = draft), so a period claimed by a
     * concurrent finalize throws; callers run this in a transaction so nothing is lost then.
     *
     * @throws PeriodLocked
     */
    public function delete(int $id): void
    {
        $this->assertDraft($id);
        $this->pdo->prepare('DELETE FROM loan_deductions WHERE payroll_entry_id IN
            (SELECT id FROM payroll_entries WHERE pay_period_id = ?)')->execute([$id]);
        $this->pdo->prepare('DELETE FROM payroll_entries WHERE pay_period_id = ?')->execute([$id]);
        $s = $this->pdo->prepare('DELETE FROM pay_periods WHERE id = ? AND status = ?');
        $s->execute([$id, self::DRAFT]);
        if ($s->rowCount() !== 1 && $this->find($id) !== null) {
            throw PeriodLocked::period($id);
        }
    }

    /**
     * Claims a draft period for finalizing (draft → finalizing) with one conditional
     * UPDATE, taking the row lock. A concurrent second finalize blocks here and then
     * matches no row, so it fails before writing anything.
     *
     * @throws PeriodLocked the period is not (or no longer) draft
     */
    public function claimForFinalize(int $id): void
    {
        $s = $this->pdo->prepare('UPDATE pay_periods SET status = ? WHERE id = ? AND status = ?');
        $s->execute([self::FINALIZING, $id, self::DRAFT]);
        if ($s->rowCount() !== 1) {
            throw PeriodLocked::period($id);
        }
    }

    /**
     * The only way to lock a period: draft/finalizing → finalized, freezing the pay date.
     *
     * @throws PeriodLocked the period was already finalized (no row matched)
     */
    public function markFinalized(int $id, int $userId, string $payDate): void
    {
        $s = $this->pdo->prepare('UPDATE pay_periods SET status = ?, pay_date = ?, finalized_at = ?, finalized_by = ?
            WHERE id = ? AND status IN (?, ?)');
        $s->execute([self::FINALIZED, $payDate, date('Y-m-d H:i:s'), $userId, $id, self::DRAFT, self::FINALIZING]);
        if ($s->rowCount() !== 1) {
            throw PeriodLocked::period($id);
        }
    }

    /** @throws PeriodLocked */
    public function assertDraft(int $id): void
    {
        if ($this->isFinalized($id)) {
            throw PeriodLocked::period($id);
        }
    }
}
