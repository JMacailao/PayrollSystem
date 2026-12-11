# Hospital Payroll (Philippines)

Plain PHP 8.3 payroll web app (no framework). Money is `brick/math` BigDecimal / `DECIMAL(12,2)`.

## Setup

1. `composer install`
2. Configure: defaults live in `config/config.php` (env vars `DB_DSN`, `DB_USER`, `DB_PASS`, `COMPANY_NAME`, `APP_TIMEZONE`). To override, create `config/config.local.php` (git-ignored) returning an array of the keys to change, e.g. a MySQL DSN `mysql:host=127.0.0.1;dbname=payroll;charset=utf8mb4`. Pay rates (including the daily-rate factor, default 261) are not configured here: they are set on the **Rates** screen.
3. Migrate: `php bin/migrate.php`
4. Create a user: `php bin/create-user.php admin <password>`
5. Run: `php -S localhost:8000 -t public` and open http://localhost:8000
6. Tests: `vendor/bin/phpunit`

### MySQL

Create the database with a full Unicode character set before migrating (names such as "Peñafrancia" must store correctly):

```sql
CREATE DATABASE payroll CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

## XAMPP notes

- Put the project in `htdocs/` and point the Apache DocumentRoot (or a vhost) at the `public/` folder; `public/.htaccess` needs `mod_rewrite` and `AllowOverride All`.
- Enable `pdo_mysql` (or `pdo_sqlite`) in `php.ini`; PHP 8.3 is required.
- Create the MySQL database as shown above, set it in `config/config.local.php`, then run steps 3-4 from the XAMPP shell.
- Serve it over HTTPS where possible: the session cookie is then marked Secure automatically.

## Running payroll

1. **Log in.**
2. **Rates** – check every rate (SSS, PhilHealth, Pag-IBIG, tax table, premiums, daily-rate factor) with the accountant before the first payroll of the year and whenever a rate changes. Draft payrolls use the current rates; finalized ones keep the rates they were computed with.
3. **Holidays** – enter the regular and special holidays for the year (they move pay dates and set holiday premiums).
4. **Employees** – add or update each employee (monthly salary, date hired, minimum wage earner), then on the employee page attach recurring **allowances** and record **loans**. A loan can be edited until its first payroll deduction; **Close loan** records an early payoff at any time.
5. **Payroll** – create a pay period by its start date (the **1st** or the **16th** of the month). Every active employee hired by the period end gets an entry. On the period page you can **Add employee** or **Remove** one while it is a draft, or **Delete period** if it was created by mistake.
6. Open each employee's entry (**Edit**) and enter absences, late minutes, leave days converted and the hours grid (overtime, night differential, rest days, holidays). Saving recomputes that entry.
7. **Compute all** – recomputes every entry and the pay date with the current rates and holidays.
8. **Review** the totals and each payslip. Draft payslips are marked **DRAFT – NOT FINAL** and the draft register downloads as `payroll-register-<start>-DRAFT.csv`; do not release them.
9. **Finalize** – locks the period, records loan deductions and reduces loan balances. It is blocked if any net pay is negative.
10. **Print all payslips** and **Download register (CSV)** from the finalized period.

### December

1. Run and finalize the December 1–15 payroll as usual.
2. On **13th month**, create the run for the year. The 13th-month pay is released with the December 1–15 pay. It counts finalized basic pay plus a projection for every cutoff of the year not yet finalized (from the date hired).
3. **Finalize the 13th-month run before finalizing the December 16–31 payroll** (the app blocks December 16–31 until you do). Any 13th-month pay over the tax-free cap is taxed in the December 16–31 payroll. It shows on that payslip as an information line and is not paid a second time.
4. Print the 13th-month slips from the run page (a draft run's slips are also marked DRAFT) and download its CSV.
5. Then compute, review and finalize December 16–31.
