<?php
declare(strict_types=1);

use Payroll\Db\Database;

return function (PDO $pdo, string $driver): void {
    $id = Database::idColumn($driver);
    $pdo->exec("CREATE TABLE users (
        id $id,
        username VARCHAR(100) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        created_at VARCHAR(19) NOT NULL
    )");
};
