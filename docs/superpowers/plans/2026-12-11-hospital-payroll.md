# Hospital Payroll System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A staff-only web app in plain PHP (no framework) that runs semi-monthly payroll for a private Philippine hospital: hours in, payslips and register out.

**Architecture:** All pay math lives in pure PHP classes under `src/Calc/` (namespace `Payroll\Calc`) and is unit-tested with PHPUnit. A small hand-written web layer — front controller `public/index.php`, `Router`, PDO repositories, plain-PHP templates, session login and CSRF tokens — stores data, calls the calculator, and snapshots results into `payroll_entries.result` (JSON), which becomes read-only once the period is finalized.

**Tech Stack:** PHP 8.3 (no framework), PDO (MySQL 8 in production, SQLite in-memory for tests), Composer only for PSR-4 autoloading, `brick/math` (decimals) and PHPUnit 11 (dev).

**Spec:** `docs/superpowers/specs/2026-12-11-payroll-system-design.md`

## Global Constraints

- No framework packages (no Laravel, Symfony components, Slim, Twig, Eloquent/Doctrine). Allowed Composer packages: `brick/math`, and dev-only `phpunit/phpunit`.
- PSR-4: namespace `Payroll\` → `src/`; tests namespace `Payroll\Tests\` → `tests/`. `declare(strict_types=1);` in every PHP file.
- Currency is the Philippine peso: screens and payslips show amounts as `₱13,271.30` via `peso()`; CSV files use plain numbers (`13271.30`).
- Money is `Brick\Math\BigDecimal` in PHP and `DECIMAL(12,2)` in the database; never `float`. Round only via `Money::round()` (scale 2, `RoundingMode::HALF_UP`) once per line item.
- `src/Calc/` must not touch the database, sessions, globals or config; settings and holidays are passed in as arguments. Dates are `DateTimeImmutable`.
- `config/config.php` returns an array, values from environment with defaults: `db_dsn` (default `sqlite:` + `var/payroll.sqlite`), `db_user`, `db_pass`, `daily_rate_factor` (261), `company_name` ('Hospital'), `timezone` ('Asia/Manila'). `config/config.local.php`, if present, overrides it and is git-ignored.
- All SQL through PDO prepared statements; `PDO::ERRMODE_EXCEPTION`. Every template value escaped with `e()` (`htmlspecialchars`, ENT_QUOTES, UTF-8).
- Every POST carries a valid CSRF token, else 419. Every route except `GET/POST /login` requires a logged-in user, else redirect to `/login`. Passwords via `password_hash` / `password_verify`; session ID regenerated on login.
- Pay dates are the 15th and 30th (February: last day); a weekend or calendar-holiday pay date moves to the nearest earlier working day. No pay date is ever a Saturday, Sunday or holiday.
- A finalized pay period / 13th-month run and its child rows cannot be updated or deleted: every repository write method checks and throws `Payroll\Exceptions\PeriodLocked`.
- Tests: `tests/Unit/**` extend `PHPUnit\Framework\TestCase`; `tests/Feature/**` extend `Payroll\Tests\AppTestCase` (fresh SQLite in-memory DB, migrated, helpers `login()`, `get()`, `post()` that drive `App::handle()` in-process). Run with `vendor/bin/phpunit`.

## Review Focus

1. **Negative net pay** (big loan amortization plus absences) — finalize refused with a message naming the employee; staff can tick "skip loans" and recompute. Task 10.
2. **Holiday added after a draft period was created** — pay date recalculated on compute while draft and frozen at finalize. Task 10.
3. **Last loan payment smaller than amortization** (balance 700, amortization 1,000 → deduct 700, loan closed; never a negative balance). Tasks 6 and 10.
4. **Second-cutoff contribution remainder** with odd centavos (salary 25,557 → PhilHealth EE monthly 638.93: cutoff 1 = 319.47, cutoff 2 = 319.46). Task 2.
5. **Writes after finalize or without CSRF** — blocked in repositories and by the CSRF check, not just by hidden buttons. Tasks 1, 10 and 11.

---

### Task 1: Project skeleton, web core and Money helper

**Files:**
- Create: `composer.json` (PSR-4 as above, `require: php ^8.3, brick/math ^0.12`, `require-dev: phpunit/phpunit ^11`), `phpunit.xml` (suites `Unit`, `Feature`), `.gitignore` (`/vendor`, `/var/*.sqlite`, `/config/config.local.php`, `/.superpowers`), `public/index.php`, `public/.htaccess` (rewrite all to index.php), `config/config.php`, `src/Calc/Money.php`, `src/App.php`, `src/Http/{Request,Response,Router}.php`, `src/Http/Csrf.php`, `src/Auth/Auth.php`, `src/Db/Database.php`, `src/Db/Migrator.php`, `database/migrations/001_users.php`, `bin/migrate.php`, `bin/create-user.php`, `src/View.php`, `templates/{layout,login,home}.php`, `tests/AppTestCase.php`, `README.md` (setup: composer install, configure, migrate, create user, `php -S localhost:8000 -t public`, XAMPP notes)
- Test: `tests/Unit/Calc/MoneyTest.php`, `tests/Unit/Http/RouterTest.php`, `tests/Feature/AuthTest.php`

**Interfaces:**
- Produces:
  - `Money::of(BigDecimal|int|string $v): BigDecimal` (throws `\TypeError` on float), `Money::round(BigDecimal|int|string $v): BigDecimal`, `Money::zero(): BigDecimal`.
  - `Request` (readonly: `method`, `path`, `query` array, `body` array; `static fromGlobals()`); `Response(int $status, string $body, array $headers)` with `static html()`, `static redirect(string $to)`, `static csv(string $filename, string $body)`, `send()`.
  - `Router::get/post(string $pattern, callable $handler, bool $public = false)`; patterns like `/employees/{id}`; `dispatch(Request): Response` (404 unknown, 405 wrong method).
  - `App::__construct(array $config, ?PDO $pdo = null)`, `App::handle(Request $r): Response` — runs CSRF check on POST, auth check on non-public routes, then the handler. Routes are registered in `App::routes()`; later tasks add theirs there.
  - `Database::connect(array $config): PDO`; `Migrator::migrate(PDO $pdo): void` — runs `database/migrations/NNN_*.php` in order, each returning `fn(PDO $pdo, string $driver): void`, records names in `migrations` table. `Database::idColumn(string $driver): string` → `INTEGER PRIMARY KEY AUTOINCREMENT` (sqlite) / `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY` (mysql).
  - `users(id, username unique, password_hash, created_at)`; `Auth::attempt(string $user, string $pass): bool`, `Auth::user(): ?array`, `Auth::logout()`.
  - `View::render(string $template, array $vars): string`, global helpers `e(string): string`, `csrf_field(): string`, `money(BigDecimal|string): string` (formats `13,271.30`).
  - `AppTestCase`: `setUp()` builds in-memory SQLite + migrates + new `App`; `login()`, `get(string $path)`, `post(string $path, array $data)` (auto-adds CSRF token) returning `Response`.

- [ ] **Step 1:** `composer install` with the composer.json above; `vendor/bin/phpunit` runs (0 tests).
- [ ] **Step 2: Write failing tests**
```php
// MoneyTest
public function test_rounds_half_up(): void { $this->assertSame('862.07', (string) Money::round('862.065')); }
public function test_accepts_int_and_string(): void { $this->assertSame('5.00', (string) Money::round(5)); $this->assertSame('1.01', (string) Money::round('1.005')); }
public function test_rejects_float(): void { $this->expectException(\TypeError::class); Money::of(1.5); }
// RouterTest: '/employees/{id}' matches '/employees/7' with id '7'; unknown path → 404; GET-only route on POST → 405
// AuthTest: GET / as guest → 302 Location /login; POST /login wrong password → 200 with "Invalid"; right password → 302 to /; POST without CSRF token → 419; GET /logout → logged out
```
- [ ] **Step 3:** `vendor/bin/phpunit` → FAIL (classes missing)
- [ ] **Step 4:** Implement.
- [ ] **Step 5:** `vendor/bin/phpunit` → all PASS; `php bin/migrate.php && php bin/create-user.php admin secret123` against a temp SQLite file succeeds; `php -S 127.0.0.1:8099 -t public` serves `/login` with status 200.
- [ ] **Step 6:** Commit `feat: plain-PHP skeleton, auth, CSRF and Money helper`

### Task 1b: Rate settings value object

**Files:** Create `src/Calc/RateSettings.php`; Test `tests/Unit/Calc/RateSettingsTest.php`

**Interfaces:**
- Produces `final readonly class RateSettings` — every payroll number the calculator uses, so HR can change them in the app (Task 9b) and they are saved:
  - `int $dailyRateFactor` (261), `BigDecimal $ndRate` (0.10)
  - `array $dayRates`: `DayType value => ['rate' => BigDecimal, 'otRate' => BigDecimal]` — spec table (ORDINARY 1.00/1.25 … DOUBLE_HOLIDAY_REST 3.90/5.07). Keys are the 8 strings `ORDINARY, REST_DAY, SPECIAL, SPECIAL_REST, REGULAR_HOLIDAY, REGULAR_HOLIDAY_REST, DOUBLE_HOLIDAY, DOUBLE_HOLIDAY_REST`.
  - `array $sss`: `eeRate 0.05, erRate 0.10, mscMin 5000, mscMax 35000, mscStep 500, ecLow 10, ecHigh 30, ecThreshold 15000`
  - `array $philhealth`: `rate 0.05, floor 10000, ceiling 100000` (split 50/50)
  - `array $pagibig`: `eeRateLow 0.01, lowThreshold 1500, eeRate 0.02, erRate 0.02, salaryCap 10000`
  - `array $taxBrackets`: list of `[over, baseTax, rate]` BigDecimals — spec semi-monthly table
  - `BigDecimal $leaveExemptDaysPerYear` (10), `BigDecimal $thirteenthExemptCap` (90000)
  - `static defaults(): self`; `toArray(): array` (all numbers as strings, JSON-safe); `static fromArray(array $a): self` (throws `\InvalidArgumentException` on missing key, negative number, a day type missing, or tax brackets not strictly ascending by `over` / not starting at 0); `with(array $dotted): self` (e.g. `['sss.eeRate' => '0.045']`, `['dayRates.REGULAR_HOLIDAY.rate' => '2.50']`) returning a validated copy.

- [ ] **Step 1: Failing tests:** `defaults()` holds the spec values (spot-check `sss.eeRate` 0.05, `dayRates.REGULAR_HOLIDAY` 2.00/2.60, `dayRates.SPECIAL.rate` 1.30, `ndRate` 0.10, bracket 4 = [33333, 4270.70, 0.25]); `fromArray(defaults()->toArray()) == defaults()`; `json_encode` of `toArray()` contains no floats (all strings/ints); negative rate → exception; missing `DOUBLE_HOLIDAY` → exception; brackets out of order → exception; `with(['sss.eeRate' => '0.045'])->sss['eeRate']` == 0.045 and original unchanged.
- [ ] **Step 2:** `vendor/bin/phpunit --filter RateSettingsTest` → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: editable rate settings value object`

### Task 2: Government contributions

**Files:** Create `src/Calc/Contribution.php`, `src/Calc/Contributions.php`; Test `tests/Unit/Calc/ContributionsTest.php`

**Interfaces:**
- Produces:
  - `final readonly class Contribution { public function __construct(public BigDecimal $employee, public BigDecimal $employer, public BigDecimal $ec) }`
  - `Contributions::sss(RateSettings $r, BigDecimal $monthly): Contribution`, `::philhealth(RateSettings $r, BigDecimal $monthly)`, `::pagibig(RateSettings $r, BigDecimal $monthly)` — monthly amounts, rounded, every number read from `$r` (Task 1b).
  - `Contributions::periodShare(BigDecimal $monthly, int $cutoff): BigDecimal` — cutoff 1 = round(monthly/2); cutoff 2 = monthly − cutoff 1.

- [ ] **Step 1: Failing tests** (data providers)
```php
// sss: salary => [ee, er, ec]
'4000'  => ['250.00','500.00','10.00'],   '5250'  => ['275.00','550.00','10.00'],
'14749' => ['725.00','1450.00','10.00'],  '24749' => ['1225.00','2450.00','30.00'],
'25000' => ['1250.00','2500.00','30.00'], '50000' => ['1750.00','3500.00','30.00'],
// philhealth ee=er: 8000=>250.00, 30000=>750.00, 25555=>638.88, 150000=>2500.00
// pagibig [ee,er]: 1500=>['15.00','30.00'], 8000=>['160.00','160.00'], 30000=>['200.00','200.00']
// periodShare: ('1500',1)=>750.00, ('1500',2)=>750.00, ('638.93',1)=>319.47, ('638.93',2)=>319.46
// saved rates are used: defaults()->with(['sss.eeRate' => '0.045']) → sss('25000')->employee == 1125.00
```
- [ ] **Step 2:** `vendor/bin/phpunit --filter ContributionsTest` → FAIL
- [ ] **Step 3:** Implement per spec with numbers from `$r` (MSC = step × floor((salary + step/2) / step), clamped to min–max).
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: SSS, PhilHealth, Pag-IBIG contributions`

### Task 3: Withholding tax

**Files:** Create `src/Calc/WithholdingTax.php`; Test `tests/Unit/Calc/WithholdingTaxTest.php`

**Interfaces:**
- Produces: `WithholdingTax::semiMonthly(RateSettings $r, BigDecimal $taxable, bool $minimumWageEarner = false): BigDecimal`; brackets from `$r->taxBrackets`.

- [ ] **Step 1: Failing tests:** `0→0.00, 10417→0.00, 13775→503.70, 16667→937.50, 20000→1604.10, 33333→4270.70, 100000→21770.80, 400000→115104.15`; MWE with 50000 → 0.00; −5 → 0.00 (all with `RateSettings::defaults()`); custom brackets `[['0','0','0'],['10000','0','0.10']]` → 15000 gives 500.00.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement: highest bracket with `over < taxable`; `base + rate × (taxable − over)`; round.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: BIR semi-monthly withholding tax`

### Task 4: Premium pay (double pay, 30%, OT, night differential)

**Files:** Create `src/Calc/DayType.php`, `HourKind.php`, `Rates.php`; Test `tests/Unit/Calc/RatesTest.php`

**Interfaces:**
- Produces:
  - `enum DayType: string { ORDINARY, REST_DAY, SPECIAL, SPECIAL_REST, REGULAR_HOLIDAY, REGULAR_HOLIDAY_REST, DOUBLE_HOLIDAY, DOUBLE_HOLIDAY_REST }` with `isRestDay(): bool`, `label(): string`; the rates themselves come from `$r->dayRates[$day->value]` (Task 1b).
  - `enum HourKind: string { REGULAR, OT, ND, ND_OT }` with `label(): string` ("Regular hours", "Overtime", "Night differential", "Night differential – OT").
  - `Rates::daily(RateSettings $r, BigDecimal $monthly): BigDecimal`, `Rates::hourly(RateSettings $r, BigDecimal $monthly)` (unrounded, scale ≥ 10; factor = `$r->dailyRateFactor`)
  - `Rates::premiumPay(RateSettings $r, BigDecimal $monthly, DayType $day, HourKind $kind, BigDecimal $hours): BigDecimal` (rounded; negative hours → `\InvalidArgumentException`)

- [ ] **Step 1: Failing tests** (monthly 30000, factor 261, data provider `[day, kind, hours, expected]`):
  `ORDINARY REGULAR 8 0.00`, `ORDINARY OT 2 431.03`, `REST_DAY REGULAR 8 1793.10`, `REST_DAY OT 2 582.76`, `SPECIAL REGULAR 8 413.79`, `SPECIAL_REST REGULAR 8 2068.97`, `REGULAR_HOLIDAY REGULAR 8 1379.31`, `REGULAR_HOLIDAY OT 2 896.55`, `REGULAR_HOLIDAY_REST REGULAR 8 3586.21`, `DOUBLE_HOLIDAY REGULAR 8 2758.62`, `DOUBLE_HOLIDAY_REST REGULAR 8 5379.31`, `ORDINARY ND 8 137.93`, `REGULAR_HOLIDAY ND 8 275.86`, `ORDINARY ND_OT 2 43.10`. Plus: `defaults()->with(['dailyRateFactor' => 365])` `REST_DAY REGULAR 8` = round(hourly₃₆₅ × 0.30 × 8); `defaults()->with(['dayRates.REGULAR_HOLIDAY.rate' => '2.50'])` `REGULAR_HOLIDAY REGULAR 8` = 2068.97; negative hours throws.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement per spec "Premium pay".
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: holiday, rest-day, OT and night-differential pay`

### Task 5: Pay dates

**Files:** Create `src/Calc/PayDates.php`; Test `tests/Unit/Calc/PayDatesTest.php`

**Interfaces:**
- Produces: `PayDates::payDate(DateTimeImmutable $periodStart, array $holidays): DateTimeImmutable` — `$holidays` is a list of `'Y-m-d'` strings. Start day 1 → nominal 15th; day 16 → 30th or last day of month if shorter; step back one day while Saturday, Sunday or in `$holidays`. Start day not 1 or 16 → `\InvalidArgumentException`.
- `PayDates::periodEnd(DateTimeImmutable $periodStart): DateTimeImmutable` — 15th or last day of month.

- [ ] **Step 1: Failing tests:** `2026-12-01 → 2026-12-15`; `2026-11-01 → 2026-11-13`; `2026-08-01 → 2026-08-14`; `2026-11-16 → 2026-11-30`; `2026-05-16 → 2026-05-29`; `2027-02-16 → 2027-02-26`; `2028-02-16 → 2028-02-29`; `2026-12-16` with holidays `['2026-12-30']` → `2026-12-29`; holidays `['2026-11-13']` with start `2026-11-01` → `2026-11-12`; every period start 2026-01..2030-12 with no holidays → weekday Mon–Fri; start `2026-12-05` throws.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: pay dates avoiding weekends and holidays`

### Task 6: Allowance, leave-conversion and loan splits

**Files:** Create `src/Calc/Splits.php`; Test `tests/Unit/Calc/SplitsTest.php`

**Interfaces:**
- Produces (each returns `array{exempt: BigDecimal, taxable: BigDecimal}` unless noted):
  - `Splits::allowance(BigDecimal $amountPerCutoff, bool $taxable, ?BigDecimal $monthlyExemptCap)` — taxable type → all taxable; else exempt = min(amount, cap/2), rest taxable; null cap on non-taxable type → all exempt.
  - `Splits::leaveConversion(RateSettings $r, BigDecimal $monthly, BigDecimal $days, BigDecimal $daysAlreadyConvertedThisYear)` — first `$r->leaveExemptDaysPerYear` days/year exempt.
  - `Splits::loanDeduction(BigDecimal $amortization, BigDecimal $balance): BigDecimal` — min, never negative.

- [ ] **Step 1: Failing tests:** rice 1500 cap 2000 → exempt 1000.00 / taxable 500.00; hazard 3000 taxable → 0.00 / 3000.00; leave 3 days, 0 prior → 4137.93 / 0.00; leave 3 days, 9 prior → 1379.31 / 2758.62; leave 2 days, 12 prior → 0.00 / 2758.62; loan (1000, 700) → 700.00; loan (1000, 0) → 0.00.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: allowance, leave conversion and loan splits`

### Task 7: Payslip calculator

**Files:** Create `src/Calc/PayInputs.php`, `PayslipResult.php`, `PayslipCalculator.php`; Test `tests/Unit/Calc/PayslipCalculatorTest.php`

**Interfaces:**
- Consumes: Tasks 1–6.
- Produces:
  - `final readonly class PayInputs` (constructor, named args): `BigDecimal $monthlySalary, int $cutoff, RateSettings $rates, bool $minimumWageEarner = false, BigDecimal|string $daysAbsent = '0', int $minutesLate = 0, array $hours = [] /* "DAYTYPE:KIND" => string hours */, array $allowances = [] /* list of ['name'=>string,'amount'=>string,'taxable'=>bool,'monthlyCap'=>?string] */, string $leaveDays = '0', string $leaveDaysAlreadyThisYear = '0', array $loans = [] /* list of ['loanId'=>int,'label'=>string,'amortization'=>string,'balance'=>string] */, string $otherTaxableEarnings = '0', string $otherDeductions = '0'`
  - `final readonly class PayslipResult` with BigDecimal props: `basicPay, absenceDeduction, lateDeduction, premiumsTotal, allowancesExempt, allowancesTaxable, leaveExempt, leaveTaxable, otherTaxableEarnings, grossTaxable, nonTaxable, sssEe, philhealthEe, pagibigEe, sssEr, sssEc, philhealthEr, pagibigEr, taxableIncome, withholdingTax, loansTotal, otherDeductions, netPay`; arrays `premiumLines` (`"DAYTYPE:KIND" => BigDecimal`), `allowanceLines` (`name => [exempt, taxable]`), `loanLines` (`loanId => BigDecimal`); `toArray(): array` (all money as strings) and `static fromArray(array): self`.
  - `PayslipCalculator::compute(PayInputs $in): PayslipResult`

- [ ] **Step 1: Failing tests**
```php
// worked example: 30000, cutoff 1 → basic 15000.00, sss 750.00, ph 375.00, pi 100.00, taxable 13775.00, tax 503.70, net 13271.30
// absence 1 day + 30 min late → 1379.31 and 86.21
// hours ['ORDINARY:ND'=>'8','ORDINARY:OT'=>'2'] → premiumsTotal 568.96
// hours ['REGULAR_HOLIDAY:REGULAR'=>'8'] → grossTaxable 16379.31
// rice allowance 1500 cap 2000 → nonTaxable +1000.00, grossTaxable +500.00
// loan amort 1000 balance 700 → loansTotal 700.00, net reduced by 700.00
// MWE → contributions unchanged, tax 0.00
// otherDeductions 20000 → netPay negative (not clamped)
// fromArray(toArray()) round-trips equal
```
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement per spec "Totals".
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit` → all PASS
- [ ] **Step 5:** Commit `feat: payslip calculator`

### Task 8: Employees and allowances

**Files:** `database/migrations/002_employees_allowances.php`; `src/Repo/EmployeeRepo.php`, `src/Repo/AllowanceRepo.php`; `src/Controller/EmployeeController.php`, `src/Controller/AllowanceController.php`; templates `templates/employees/{index,form,show}.php`, `templates/allowance-types/{index,form}.php`; routes added in `App::routes()`; Tests `tests/Feature/EmployeeTest.php`, `tests/Feature/AllowanceTest.php`

**Interfaces:**
- Consumes: `App`, `Router`, `View`, `AppTestCase` (Task 1).
- Produces:
  - `employees(id, employee_no unique, last_name, first_name, position, department, tin, sss_no, philhealth_no, pagibig_no, monthly_salary DECIMAL(12,2), minimum_wage_earner bool, date_hired date, active bool)`
  - `allowance_types(id, name unique, taxable bool, monthly_exempt_cap DECIMAL(12,2) NULL)` — the migration inserts the spec's four types.
  - `employee_allowances(id, employee_id, allowance_type_id, amount_per_cutoff DECIMAL(12,2), active bool)`
  - `EmployeeRepo`: `find(int): ?array`, `all(bool $includeInactive = false): array`, `active(): array`, `create(array): int`, `update(int, array): void`; `AllowanceRepo`: `types(): array`, `createType(array): int`, `updateType(int, array): void`, `forEmployee(int $employeeId, bool $activeOnly = true): array` (joined with type name/taxable/cap), `attach(int $employeeId, int $typeId, string $amount): int`, `setActive(int $id, bool): void`.
  - Routes: `GET /employees`, `GET/POST /employees/new`, `GET /employees/{id}`, `GET/POST /employees/{id}/edit`, `POST /employees/{id}/allowances`, `POST /employee-allowances/{id}/toggle`, `GET /allowance-types`, `GET/POST /allowance-types/new`, `GET/POST /allowance-types/{id}/edit`.
  - Validation errors re-render the form with messages and HTTP 422.

- [ ] **Step 1: Failing tests:** guest GET `/employees` → 302 `/login`; staff creates employee; `monthly_salary` ≤ 0 → 422 with message; duplicate `employee_no` → 422; index hides inactive unless `?all=1`; attaching "Hazard pay" 3000 shows on the employee page; migration seeded 4 allowance types; output of a name containing `<script>` is escaped.
- [ ] **Step 2:** `vendor/bin/phpunit tests/Feature/EmployeeTest.php tests/Feature/AllowanceTest.php` → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: employees and allowances`

### Task 9: Holidays and loans

**Files:** `database/migrations/003_holidays_loans.php`; `src/Repo/HolidayRepo.php`, `src/Repo/LoanRepo.php`; controllers `HolidayController`, `LoanController`; templates `templates/holidays/*`, `templates/loans/*`; Tests `tests/Feature/HolidayTest.php`, `tests/Feature/LoanTest.php`

**Interfaces:**
- Produces:
  - `holidays(id, date unique, name, type 'regular'|'special')`; `HolidayRepo::datesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array` (`'Y-m-d'` list), `all(int $year): array`, `create(array): int`, `delete(int): void`.
  - `loans(id, employee_id, kind, principal, amortization_per_cutoff, start_date, balance, closed_at NULL)`, kind ∈ `SSS_SALARY, SSS_CALAMITY, PAGIBIG_MPL, PAGIBIG_CALAMITY, COMPANY, CASH_ADVANCE`; `LoanRepo::create(array): int` (sets `balance = principal`), `forEmployee(int): array`, `openOn(int $employeeId, DateTimeImmutable $date): array` (not closed, start_date ≤ date, balance > 0), `reduceBalance(int $loanId, BigDecimal $amount): void` (closes at 0, never below).
  - Routes: `GET /holidays?year=`, `POST /holidays`, `POST /holidays/{id}/delete`, `POST /employees/{id}/loans`.

- [ ] **Step 1: Failing tests:** duplicate holiday date → 422; `datesBetween` returns only in-range dates; new loan has balance = principal; amortization > principal → 422; `openOn` excludes future-start and closed loans; `reduceBalance(700)` on balance 700 sets `closed_at`; employee page lists loans with balances.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: holiday calendar and loans`

### Task 9b: Rates screen (rates are set up once and saved)

**Files:** `database/migrations/004_settings.php`; `src/Repo/SettingsRepo.php`; `src/Controller/RatesController.php`; `templates/rates/edit.php`; Test `tests/Feature/RatesTest.php`

**Interfaces:**
- Consumes: `RateSettings` (Task 1b).
- Produces:
  - `settings(key PRIMARY KEY, value TEXT json, updated_at, updated_by)`.
  - `SettingsRepo::rates(): RateSettings` — the saved row `rates` via `fromArray`, or `RateSettings::defaults()` if none saved yet; `SettingsRepo::saveRates(RateSettings $r, int $userId): void`.
  - Routes `GET /rates`, `POST /rates`. The form shows every field of `RateSettings` grouped (Daily rate & night differential; Holiday/rest-day/OT rates as an 8-row table with "Rate" and "OT rate" columns, entered as percentages e.g. `200` for 200%; SSS; PhilHealth; Pag-IBIG; Withholding tax brackets table; Leave conversion; 13th month). Percent fields convert to decimals on save (`200` → `2.00`, `5` → `0.05`).
  - Every later caller gets rates only through `SettingsRepo::rates()`.

- [ ] **Step 1: Failing tests:** GET `/rates` with nothing saved shows defaults (`200` for regular holiday, `130` for special day, `10` for night differential, `5` for SSS employee); POST changing regular holiday rate to `250` then GET shows `250` and `SettingsRepo::rates()->dayRates['REGULAR_HOLIDAY']['rate']` == 2.50; a new `App` on the same PDO still returns 2.50 (persisted); invalid input (negative, empty, brackets out of order) → 422, nothing saved; `updated_by` is the logged-in user.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: rates screen with saved settings`

### Task 10: Pay periods — create, compute, finalize

**Files:** `database/migrations/005_payroll.php`; `src/Repo/PayPeriodRepo.php`, `src/Repo/PayrollEntryRepo.php`; `src/Service/PayrollService.php`; `src/Exceptions/{PeriodLocked,NegativeNetPay}.php`; Test `tests/Feature/PayrollServiceTest.php`

**Interfaces:**
- Consumes: `PayslipCalculator`, `PayInputs`, `PayDates`, `HolidayRepo::datesBetween`, `LoanRepo::openOn/reduceBalance`, `AllowanceRepo::forEmployee`, `EmployeeRepo::active`, `SettingsRepo::rates`.
- Produces:
  - `pay_periods(id, start date unique, end date, pay_date date, status 'draft'|'finalized', finalized_at, finalized_by)`
  - `payroll_entries(id, pay_period_id, employee_id, days_absent DECIMAL(5,2), minutes_late int, hours TEXT json, leave_days DECIMAL(5,2), skip_loans bool, other_taxable_earnings, other_deductions, result TEXT json NULL, net_pay DECIMAL(12,2) NULL)`, unique (pay_period_id, employee_id)
  - `loan_deductions(id, payroll_entry_id, loan_id, amount)` — written at finalize.
  - `PayrollService::__construct(PDO $pdo)`; `createPeriod(DateTimeImmutable $start): int` (entries for active employees only); `computeEntry(int $entryId): PayslipResult` — builds `PayInputs` with the **current saved rates**, employee, active allowances, open loans (unless `skip_loans`), leave days already converted in finalized entries this year, and a `?callable` 13th-month hook (null until Task 12); stores `result` = `toArray()` + `rates` snapshot (`RateSettings::toArray()`) + employee name/salary; `computePeriod(int $periodId)` — also recomputes `pay_date` with current holidays; `finalizePeriod(int $periodId, int $userId)` — in a transaction: recompute, throw `NegativeNetPay` (employee names) if any net < 0, write `loan_deductions`, reduce balances, set status.
  - `PayrollEntryRepo::update()` and `PayPeriodRepo::update()/delete()` throw `PeriodLocked` when the period is finalized.

- [ ] **Step 1: Failing tests:** `createPeriod(2026-12-16)` → end 2026-12-31, pay_date 2026-12-30, entries only for active employees; add holiday 2026-12-30 then `computePeriod` → pay_date 2026-12-29; compute stores net 13271.30 for the 30,000 employee; saving regular-holiday rate 2.50 then computing 8 h `REGULAR_HOLIDAY:REGULAR` adds 2068.97 and the entry's `result.rates` shows 2.50; changing rates after finalize leaves finalized `result` unchanged; loan balance 700 amortization 1000 → deducts 700, loan closed after finalize; negative net → `NegativeNetPay` naming employee, status stays draft, balances unchanged; `skip_loans` → no loan deduction; update entry after finalize → `PeriodLocked`.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: pay periods, compute and finalize`

### Task 11: Payroll screens

**Files:** `src/Controller/PayrollController.php`; templates `templates/payroll/{index,show,entry}.php`; Test `tests/Feature/PayrollScreensTest.php`

**Interfaces:**
- Consumes: `PayrollService`, repos.
- Produces routes: `GET /payroll`, `POST /payroll` (create period from `start`), `GET /payroll/{id}`, `GET/POST /payroll/entries/{id}`, `POST /payroll/{id}/compute`, `POST /payroll/{id}/finalize`.

- [ ] **Step 1: Failing tests:** guest → `/login`; create period via POST; entry page shows an hours grid (8 day types × 4 hour kinds, inputs named `hours[DAYTYPE:KIND]`), absences, late minutes, leave days, skip-loans checkbox; POST saves and recomputes the entry; ND hours > REGULAR hours of the same day type → 422; ND_OT > OT → 422; negative hours → 422; list and detail display the pay date; detail lists each employee's gross, deductions, net and a totals row; finalize with a negative entry shows an error naming the employee; GET/POST entry of a finalized period → 403.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: payroll screens`

### Task 12: 13th-month pay

**Files:** `src/Calc/ThirteenthMonth.php`; `database/migrations/006_thirteenth.php`; `src/Repo/ThirteenthRepo.php`; methods in `PayrollService`; `src/Controller/ThirteenthController.php`; templates `templates/thirteenth/*`; Tests `tests/Unit/Calc/ThirteenthMonthTest.php`, `tests/Feature/ThirteenthMonthTest.php`

**Interfaces:**
- Produces:
  - `ThirteenthMonth::compute(RateSettings $r, BigDecimal $basicEarnedTotal): array{amount: BigDecimal, taxableExcess: BigDecimal}` (cap = `$r->thirteenthExemptCap`)
  - `thirteenth_month_runs(id, year unique, release_date, status)`; `thirteenth_month_lines(id, run_id, employee_id, basic_earned, projected, amount, taxable_excess)`
  - `PayrollService::createThirteenthRun(int $year): int` — release date = `PayDates::payDate(Dec 1, holidays)`; lines for employees with any entry that year; basic earned from finalized entries (`basicPay − absenceDeduction − lateDeduction`); unfinalized cutoffs projected at monthly / 2. `finalizeThirteenthRun(int $runId, int $userId)`.
  - Wires the Task 10 hook: a finalized run's `taxable_excess` is added to the Dec 16 entry's other taxable earnings; finalizing a Dec 16 cutoff throws if that year's run exists and is still draft.
  - Routes `GET /thirteenth/{year}`, `POST /thirteenth`, `POST /thirteenth/{id}/finalize`, `GET /thirteenth/{id}/csv`, `GET /thirteenth/{id}/slips`.

- [ ] **Step 1: Failing tests:** `compute(defaults, '360000')` → 30000.00 / 0.00; `'358620.69'` → 29885.06 / 0.00; `'1440000'` → 120000.00 / 30000.00; 2026 release date = 2026-12-15 and ≤ 2026-12-24; mid-year hire covers only their cutoffs; Dec 16 entry of a 120,000 employee includes 30000.00 extra taxable; finalized run is read-only.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: 13th-month pay`

### Task 13: Payslips and payroll register

**Files:** `src/Controller/OutputController.php`; templates `templates/payslips/{single,batch}.php` (print CSS, one payslip per page); Test `tests/Feature/OutputsTest.php`

**Interfaces:**
- Consumes: `payroll_entries.result` via `PayslipResult::fromArray` — never recompute for output.
- Produces routes: `GET /payslips/{entryId}`, `GET /payroll/{id}/payslips`, `GET /payroll/{id}/register.csv`.

- [ ] **Step 1: Failing tests:** single and batch payslip pages have a "Print" button (`onclick="window.print()"`) hidden when printing, and `@media print` CSS with `@page { size: A4; margin: 12mm }` and `page-break-after: always` between payslips; the payroll detail page links to "Print all payslips" and each row to "Print payslip"; payslip shows `company_name`, employee, period, pay date, each non-zero premium line labelled `DayType::label() – HourKind::label()`, each allowance, leave conversion, each loan with remaining balance, contributions, tax, net `13,271.30`; register CSV header `employee_no,name,basic,absence,late,premiums,allowances_taxable,leave_taxable,other_earnings,gross_taxable,non_taxable,sss_ee,philhealth_ee,pagibig_ee,tax,loans,other_deductions,net,sss_er,sss_ec,philhealth_er,pagibig_er` and a final `TOTAL` row; entry never computed → 404.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** `vendor/bin/phpunit` (full suite) → all PASS
- [ ] **Step 5:** Commit `feat: payslips and payroll register`
