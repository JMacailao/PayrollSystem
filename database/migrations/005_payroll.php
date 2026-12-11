<?php
declare(strict_types=1);

use Payroll\Db\Database;

return function (PDO $pdo, string $driver): void {
    $id = Database::idColumn($driver);
    $fk = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';

    $pdo->exec("CREATE TABLE pay_periods (
        id $id,
        start_date VARCHAR(10) NOT NULL UNIQUE,
        end_date VARCHAR(10) NOT NULL,
        pay_date VARCHAR(10) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'draft',
        finalized_at VARCHAR(19) NULL,
        finalized_by $fk NULL,
        FOREIGN KEY (finalized_by) REFERENCES users(id)
    )");

    $pdo->exec("CREATE TABLE payroll_entries (
        id $id,
        pay_period_id $fk NOT NULL,
        employee_id $fk NOT NULL,
        days_absent DECIMAL(5,2) NOT NULL DEFAULT 0,
        minutes_late INTEGER NOT NULL DEFAULT 0,
        hours TEXT NOT NULL,
        leave_days DECIMAL(5,2) NOT NULL DEFAULT 0,
        skip_loans TINYINT NOT NULL DEFAULT 0,
        other_taxable_earnings DECIMAL(12,2) NOT NULL DEFAULT 0,
        other_deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
        result TEXT NULL,
        net_pay DECIMAL(12,2) NULL,
        UNIQUE (pay_period_id, employee_id),
        FOREIGN KEY (pay_period_id) REFERENCES pay_periods(id),
        FOREIGN KEY (employee_id) REFERENCES employees(id)
    )");

    $pdo->exec("CREATE TABLE loan_deductions (
        id $id,
        payroll_entry_id $fk NOT NULL,
        loan_id $fk NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        FOREIGN KEY (payroll_entry_id) REFERENCES payroll_entries(id),
        FOREIGN KEY (loan_id) REFERENCES loans(id)
    )");
};
