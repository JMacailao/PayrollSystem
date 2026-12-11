<?php
declare(strict_types=1);

namespace Payroll\Repo;

use DateTimeImmutable;
use PDO;

final class HolidayRepo
{
    public const TYPES = ['regular', 'special'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<string> 'Y-m-d' dates, inclusive of both ends, ascending */
    public function datesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $s = $this->pdo->prepare('SELECT date FROM holidays WHERE date >= ? AND date <= ? ORDER BY date');
        $s->execute([$from->format('Y-m-d'), $to->format('Y-m-d')]);

        return array_map('strval', $s->fetchAll(PDO::FETCH_COLUMN));
    }

    public function all(int $year): array
    {
        $s = $this->pdo->prepare('SELECT * FROM holidays WHERE date >= ? AND date <= ? ORDER BY date');
        $s->execute([sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);

        return $s->fetchAll();
    }

    public function findByDate(string $date): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM holidays WHERE date = ?');
        $s->execute([$date]);

        return $s->fetch() ?: null;
    }

    /** @param array{date:string,name:string,type:string} $d */
    public function create(array $d): int
    {
        $this->pdo->prepare('INSERT INTO holidays (date, name, type) VALUES (?, ?, ?)')
            ->execute([$d['date'], $d['name'], $d['type']]);

        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM holidays WHERE id = ?')->execute([$id]);
    }
}
