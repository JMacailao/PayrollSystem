<?php
declare(strict_types=1);

use Payroll\Db\Database;

return function (PDO $pdo, string $driver): void {
    $id = Database::idColumn($driver);
    $fk = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';

    $pdo->exec("CREATE TABLE holidays (
        id $id,
        date VARCHAR(10) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        type VARCHAR(10) NOT NULL
    )");

    $pdo->exec("CREATE TABLE loans (
        id $id,
        employee_id $fk NOT NULL,
        kind VARCHAR(30) NOT NULL,
        principal DECIMAL(12,2) NOT NULL,
        amortization_per_cutoff DECIMAL(12,2) NOT NULL,
        start_date VARCHAR(10) NOT NULL,
        balance DECIMAL(12,2) NOT NULL,
        closed_at VARCHAR(19) NULL,
        FOREIGN KEY (employee_id) REFERENCES employees(id)
    )");
};
