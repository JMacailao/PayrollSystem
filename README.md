# Hospital Payroll (Philippines)

Plain PHP 8.3 payroll web app (no framework). Money is `brick/math` BigDecimal / `DECIMAL(12,2)`.

## Setup

1. `composer install`
2. Configure: defaults live in `config/config.php` (env vars `DB_DSN`, `DB_USER`, `DB_PASS`, `DAILY_RATE_FACTOR`, `COMPANY_NAME`, `APP_TIMEZONE`). To override, create `config/config.local.php` (git-ignored) returning an array of the keys to change, e.g. a MySQL DSN `mysql:host=127.0.0.1;dbname=payroll;charset=utf8mb4`.
3. Migrate: `php bin/migrate.php`
4. Create a user: `php bin/create-user.php admin <password>`
5. Run: `php -S localhost:8000 -t public` and open http://localhost:8000
6. Tests: `vendor/bin/phpunit`

## XAMPP notes

- Put the project in `htdocs/` and point the Apache DocumentRoot (or a vhost) at the `public/` folder; `public/.htaccess` needs `mod_rewrite` and `AllowOverride All`.
- Enable `pdo_mysql` (or `pdo_sqlite`) in `php.ini`; PHP 8.3 is required.
- Create an empty MySQL database, set it in `config/config.local.php`, then run steps 3-4 from the XAMPP shell.
