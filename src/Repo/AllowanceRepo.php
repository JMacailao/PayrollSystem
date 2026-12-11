<?php
declare(strict_types=1);

namespace Payroll\Repo;

use PDO;

final class AllowanceRepo
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function types(): array
    {
        return $this->pdo->query('SELECT * FROM allowance_types ORDER BY name')->fetchAll();
    }

    public function findType(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM allowance_types WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public function findTypeByName(string $name): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM allowance_types WHERE name = ?');
        $s->execute([$name]);

        return $s->fetch() ?: null;
    }

    /** @param array{name:string,taxable:int,monthly_exempt_cap:?string} $d */
    public function createType(array $d): int
    {
        $this->pdo->prepare('INSERT INTO allowance_types (name, taxable, monthly_exempt_cap) VALUES (?, ?, ?)')
            ->execute([$d['name'], $d['taxable'], $d['monthly_exempt_cap']]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateType(int $id, array $d): void
    {
        $this->pdo->prepare('UPDATE allowance_types SET name = ?, taxable = ?, monthly_exempt_cap = ? WHERE id = ?')
            ->execute([$d['name'], $d['taxable'], $d['monthly_exempt_cap'], $id]);
    }

    public function forEmployee(int $employeeId, bool $activeOnly = true): array
    {
        $sql = 'SELECT ea.id, ea.employee_id, ea.allowance_type_id, ea.amount_per_cutoff, ea.active,
                       t.name, t.taxable, t.monthly_exempt_cap
                FROM employee_allowances ea JOIN allowance_types t ON t.id = ea.allowance_type_id
                WHERE ea.employee_id = ?' . ($activeOnly ? ' AND ea.active = 1' : '') . ' ORDER BY t.name, ea.id';
        $s = $this->pdo->prepare($sql);
        $s->execute([$employeeId]);

        return $s->fetchAll();
    }

    public function findAttached(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM employee_allowances WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    /** True when the employee has an active allowance of this type (other than row $exceptId). */
    public function hasActiveOfType(int $employeeId, int $typeId, int $exceptId = 0): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM employee_allowances
            WHERE employee_id = ? AND allowance_type_id = ? AND active = 1 AND id <> ?');
        $s->execute([$employeeId, $typeId, $exceptId]);

        return (int) $s->fetchColumn() > 0;
    }

    public function attach(int $employeeId, int $typeId, string $amount): int
    {
        $this->pdo->prepare('INSERT INTO employee_allowances (employee_id, allowance_type_id, amount_per_cutoff, active) VALUES (?, ?, ?, 1)')
            ->execute([$employeeId, $typeId, $amount]);

        return (int) $this->pdo->lastInsertId();
    }

    public function setActive(int $id, bool $active): void
    {
        $this->pdo->prepare('UPDATE employee_allowances SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    }
}
