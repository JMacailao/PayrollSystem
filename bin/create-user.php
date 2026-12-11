<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php bin/create-user.php <username> <password>\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/config.php';
$pdo = Payroll\Db\Database::connect($config);
try {
    (new Payroll\Auth\Auth($pdo, new Payroll\Http\ArraySession()))->register($argv[1], $argv[2]);
} catch (PDOException $e) {
    fwrite(STDERR, 'Could not create user: ' . $e->getMessage() . "\n");
    exit(1);
}
echo "User {$argv[1]} created.\n";
