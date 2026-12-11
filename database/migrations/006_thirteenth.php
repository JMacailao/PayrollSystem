<?php
declare(strict_types=1);

use Payroll\Db\Database;

return function (PDO $pdo, string $driver): void {
    $id = Database::idColumn($driver);
    $fk = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';

    $pdo->exec("CREATE TABLE thirteenth_month_runs (
        id $id,
        year INTEGER NOT NULL UNIQUE,
        release_date VARCHAR(10) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'draft',
        finalized_at VARCHAR(19) NULL,
        finalized_by $fk NULL,
        FOREIGN KEY (finalized_by) REFERENCES users(id)
    )");

    $pdo->exec("CREATE TABLE thirteenth_month_lines (
        id $id,
        run_id $fk NOT NULL,
        employee_id $fk NOT NULL,
        basic_earned DECIMAL(12,2) NOT NULL,
        projected DECIMAL(12,2) NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        taxable_excess DECIMAL(12,2) NOT NULL,
        UNIQUE (run_id, employee_id),
        FOREIGN KEY (run_id) REFERENCES thirteenth_month_runs(id),
        FOREIGN KEY (employee_id) REFERENCES employees(id)
    )");
};
