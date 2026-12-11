<?php
declare(strict_types=1);

use Payroll\Db\Database;

return function (PDO $pdo, string $driver): void {
    $id = Database::idColumn($driver);
    $fk = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';

    $pdo->exec("CREATE TABLE employees (
        id $id,
        employee_no VARCHAR(50) NOT NULL UNIQUE,
        last_name VARCHAR(100) NOT NULL,
        first_name VARCHAR(100) NOT NULL,
        position VARCHAR(100) NOT NULL DEFAULT '',
        department VARCHAR(100) NOT NULL DEFAULT '',
        tin VARCHAR(30) NOT NULL DEFAULT '',
        sss_no VARCHAR(30) NOT NULL DEFAULT '',
        philhealth_no VARCHAR(30) NOT NULL DEFAULT '',
        pagibig_no VARCHAR(30) NOT NULL DEFAULT '',
        monthly_salary DECIMAL(12,2) NOT NULL,
        minimum_wage_earner TINYINT NOT NULL DEFAULT 0,
        date_hired VARCHAR(10) NULL,
        active TINYINT NOT NULL DEFAULT 1
    )");

    $pdo->exec("CREATE TABLE allowance_types (
        id $id,
        name VARCHAR(100) NOT NULL UNIQUE,
        taxable TINYINT NOT NULL DEFAULT 1,
        monthly_exempt_cap DECIMAL(12,2) NULL
    )");

    $pdo->exec("CREATE TABLE employee_allowances (
        id $id,
        employee_id $fk NOT NULL,
        allowance_type_id $fk NOT NULL,
        amount_per_cutoff DECIMAL(12,2) NOT NULL,
        active TINYINT NOT NULL DEFAULT 1,
        FOREIGN KEY (employee_id) REFERENCES employees(id),
        FOREIGN KEY (allowance_type_id) REFERENCES allowance_types(id)
    )");

    $ins = $pdo->prepare('INSERT INTO allowance_types (name, taxable, monthly_exempt_cap) VALUES (?, ?, ?)');
    foreach ([
        ['Hazard pay', 1, null],
        ['Rice subsidy', 0, '2000.00'],
        ['Meal allowance', 1, null],
        ['Uniform/clothing', 0, '500.00'],
    ] as $row) {
        $ins->execute($row);
    }
};
