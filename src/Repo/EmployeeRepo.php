<?php
declare(strict_types=1);

namespace Payroll\Repo;

use PDO;

final class EmployeeRepo
{
    private const FIELDS = ['employee_no', 'last_name', 'first_name', 'position', 'department', 'tin', 'sss_no',
        'philhealth_no', 'pagibig_no', 'monthly_salary', 'minimum_wage_earner', 'date_hired', 'active'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM employees WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public function findByNo(string $no): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM employees WHERE employee_no = ?');
        $s->execute([$no]);

        return $s->fetch() ?: null;
    }

    public function all(bool $includeInactive = false): array
    {
        $sql = 'SELECT * FROM employees' . ($includeInactive ? '' : ' WHERE active = 1') . ' ORDER BY last_name, first_name, id';

        return $this->pdo->query($sql)->fetchAll();
    }

    public function active(): array
    {
        return $this->all(false);
    }

    public function create(array $d): int
    {
        $cols = implode(', ', self::FIELDS);
        $marks = implode(', ', array_fill(0, count(self::FIELDS), '?'));
        $this->pdo->prepare("INSERT INTO employees ($cols) VALUES ($marks)")->execute($this->values($d));

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $d): void
    {
        $set = implode(', ', array_map(fn (string $f) => "$f = ?", self::FIELDS));
        $this->pdo->prepare("UPDATE employees SET $set WHERE id = ?")->execute([...$this->values($d), $id]);
    }

    private function values(array $d): array
    {
        return array_map(fn (string $f) => $d[$f] ?? null, self::FIELDS);
    }
}
