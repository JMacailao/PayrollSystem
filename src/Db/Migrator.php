<?php
declare(strict_types=1);

namespace Payroll\Db;

use PDO;

final class Migrator
{
    public static function migrate(PDO $pdo, ?string $dir = null): void
    {
        $dir ??= dirname(__DIR__, 2) . '/database/migrations';
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, ran_at VARCHAR(19) NOT NULL)');
        $done = $pdo->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);

        $files = glob($dir . '/[0-9][0-9][0-9]_*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (in_array($name, $done, true)) {
                continue;
            }
            $migration = require $file;
            $migration($pdo, $driver);
            $pdo->prepare('INSERT INTO migrations (name, ran_at) VALUES (?, ?)')->execute([$name, date('Y-m-d H:i:s')]);
        }
    }
}
