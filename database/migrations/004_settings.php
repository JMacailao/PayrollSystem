<?php
declare(strict_types=1);

return function (PDO $pdo, string $driver): void {
    $fk = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';

    $pdo->exec("CREATE TABLE settings (
        setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
        value TEXT NOT NULL,
        updated_at VARCHAR(19) NOT NULL,
        updated_by $fk NULL
    )");
};
