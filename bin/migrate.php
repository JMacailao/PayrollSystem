<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/config.php';
Payroll\Db\Migrator::migrate(Payroll\Db\Database::connect($config));
echo "Migrations complete.\n";
