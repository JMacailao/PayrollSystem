<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$env = static fn (string $k, string $default): string => (($v = getenv($k)) === false || $v === '') ? $default : $v;

$config = [
    'db_dsn' => $env('DB_DSN', 'sqlite:' . $root . '/var/payroll.sqlite'),
    'db_user' => $env('DB_USER', ''),
    'db_pass' => $env('DB_PASS', ''),
    'daily_rate_factor' => (int) $env('DAILY_RATE_FACTOR', '261'),
    'company_name' => $env('COMPANY_NAME', 'Hospital'),
    'timezone' => $env('APP_TIMEZONE', 'Asia/Manila'),
];

if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_replace($config, require __DIR__ . '/config.local.php');
}

return $config;
