# Hospital Payroll System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A staff-only Laravel web app that runs semi-monthly payroll for a private Philippine hospital: hours in, payslips and register out.

**Architecture:** All pay math lives in pure PHP classes under `app/Payroll/Calc/` (no Laravel facades, no Eloquent) so it is unit-tested with plain PHPUnit. Eloquent models and `App\Services\PayrollService` store data, call the calculator, and snapshot results into `payroll_entries.result` (JSON), which becomes read-only once the period is finalized.

**Tech Stack:** PHP 8.3, Laravel 12, Laravel Breeze (Blade) for login, MySQL 8 in production / SQLite in-memory for tests, `brick/math` for decimals, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-12-11-payroll-system-design.md`

## Global Constraints

- Money is `Brick\Math\BigDecimal` in PHP and `DECIMAL(12,2)` in the database; never `float`. Round only via `Money::round()` (scale 2, `RoundingMode::HALF_UP`) once per line item.
- `app/Payroll/Calc/` must not use Laravel facades, `config()`, Eloquent or Carbon; settings and holidays are passed in as arguments. Dates are `DateTimeImmutable`.
- `config/payroll.php`: `'daily_rate_factor' => env('PAYROLL_DAILY_RATE_FACTOR', 261)`, `'company_name' => env('PAYROLL_COMPANY_NAME', 'Hospital')`. Timezone `Asia/Manila`.
- Pay dates are the 15th and 30th (February: last day); a weekend or calendar-holiday pay date moves to the nearest earlier working day. No pay date is ever a Saturday, Sunday or holiday.
- Every route except login sits in the `auth` middleware group.
- A finalized `PayPeriod` / `ThirteenthMonthRun` and their child rows cannot be updated or deleted; attempts throw `App\Exceptions\PeriodLocked`.
- Unit tests: `tests/Unit/Calc/*` extend `PHPUnit\Framework\TestCase`. Feature tests: `tests/Feature/*` extend `Tests\TestCase` with `RefreshDatabase`. Run with `php artisan test`.

## Review Focus

1. **Negative net pay** (big loan amortization plus absences) — finalize refused with a message naming the employee; staff can tick "skip loans" and recompute. Task 10.
2. **Holiday added after a draft period was created** — pay date must be recalculated on compute while draft and frozen at finalize. Task 10.
3. **Last loan payment smaller than amortization** (balance 700, amortization 1,000 → deduct 700, loan closed; never a negative balance). Tasks 7 and 10.
4. **Second-cutoff contribution remainder** with odd centavos (salary 25,557 → PhilHealth EE monthly 638.93: cutoff 1 = 319.47, cutoff 2 = 319.46). Task 2.
5. **Editing after finalize** through any form, route or tinker — blocked by model events, not just hidden buttons. Tasks 10 and 11.

---

### Task 1: Laravel scaffold and Money helper

**Files:**
- Create (via installer): Laravel 12 app in repo root, Breeze Blade auth, `config/payroll.php`, `app/Payroll/Calc/Money.php`
- Modify: `.env.example` (`DB_CONNECTION=mysql`, `APP_TIMEZONE=Asia/Manila`), `phpunit.xml` (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`)
- Test: `tests/Unit/Calc/MoneyTest.php`

**Interfaces:**
- Produces: `Money::of(BigDecimal|int|string $v): BigDecimal` (unrounded, throws `\TypeError` on float); `Money::round(BigDecimal|int|string $v): BigDecimal` (scale 2 half-up); `Money::zero(): BigDecimal`.

- [ ] **Step 1:** `composer create-project laravel/laravel:^12.0 /tmp/app`, copy into repo root (keep `docs/`), `composer require laravel/breeze brick/math --dev=false && php artisan breeze:install blade --no-interaction`. Verify `php artisan test` → Breeze tests PASS.
- [ ] **Step 2: Write failing tests**
```php
public function test_rounds_half_up(): void { $this->assertSame('862.07', (string) Money::round('862.065')); }
public function test_accepts_int_and_string(): void { $this->assertSame('5.00', (string) Money::round(5)); $this->assertSame('1.01', (string) Money::round('1.005')); }
public function test_rejects_float(): void { $this->expectException(\TypeError::class); Money::of(1.5); }
```
- [ ] **Step 3:** `php artisan test --filter=MoneyTest` → FAIL (class not found)
- [ ] **Step 4:** Implement `Money`; add `config/payroll.php`.
- [ ] **Step 5:** `php artisan test` → all PASS
- [ ] **Step 6:** Commit `feat: Laravel scaffold, auth and Money helper`

### Task 2: Government contributions

**Files:** Create `app/Payroll/Calc/Contribution.php`, `app/Payroll/Calc/Contributions.php`; Test `tests/Unit/Calc/ContributionsTest.php`

**Interfaces:**
- Produces:
  - `final readonly class Contribution { public function __construct(public BigDecimal $employee, public BigDecimal $employer, public BigDecimal $ec) }`
  - `Contributions::sss(BigDecimal $monthly): Contribution`, `::philhealth(...)`, `::pagibig(...)` — monthly amounts, rounded.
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
```
- [ ] **Step 2:** `php artisan test --filter=ContributionsTest` → FAIL
- [ ] **Step 3:** Implement per spec (MSC = `500 × floor((salary + 250) / 500)` clamped 5,000–35,000).
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: SSS, PhilHealth, Pag-IBIG contributions`

### Task 3: Withholding tax

**Files:** Create `app/Payroll/Calc/WithholdingTax.php`; Test `tests/Unit/Calc/WithholdingTaxTest.php`

**Interfaces:**
- Produces: `WithholdingTax::semiMonthly(BigDecimal $taxable, bool $minimumWageEarner = false): BigDecimal`; brackets in `private const BRACKETS = [[over, baseTax, rate], ...]` as strings.

- [ ] **Step 1: Failing tests:** `0→0.00, 10417→0.00, 13775→503.70, 16667→937.50, 20000→1604.10, 33333→4270.70, 100000→21770.80, 400000→115104.15`; MWE with 50000 → 0.00; −5 → 0.00.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement: highest bracket with `over < taxable`; `base + rate × (taxable − over)`; round.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: BIR semi-monthly withholding tax`

### Task 4: Premium pay (double pay, 30%, OT, night differential)

**Files:** Create `app/Payroll/Calc/DayType.php`, `HourKind.php`, `Rates.php`; Test `tests/Unit/Calc/RatesTest.php`

**Interfaces:**
- Produces:
  - `enum DayType: string { ORDINARY, REST_DAY, SPECIAL, SPECIAL_REST, REGULAR_HOLIDAY, REGULAR_HOLIDAY_REST, DOUBLE_HOLIDAY, DOUBLE_HOLIDAY_REST }` with `rate(): BigDecimal`, `otRate(): BigDecimal`, `isRestDay(): bool`, `label(): string` — values from spec table.
  - `enum HourKind: string { REGULAR, OT, ND, ND_OT }` with `label(): string` ("Regular hours", "Overtime", "Night differential", "Night differential – OT").
  - `Rates::daily(BigDecimal $monthly, int $factor): BigDecimal`, `Rates::hourly(...)` (unrounded, scale ≥ 10)
  - `Rates::premiumPay(BigDecimal $monthly, int $factor, DayType $day, HourKind $kind, BigDecimal $hours): BigDecimal` (rounded; negative hours → `\InvalidArgumentException`)

- [ ] **Step 1: Failing tests** (monthly 30000, factor 261, data provider `[day, kind, hours, expected]`):
  `ORDINARY REGULAR 8 0.00`, `ORDINARY OT 2 431.03`, `REST_DAY REGULAR 8 1793.10`, `REST_DAY OT 2 582.76`, `SPECIAL REGULAR 8 413.79`, `SPECIAL_REST REGULAR 8 2068.97`, `REGULAR_HOLIDAY REGULAR 8 1379.31`, `REGULAR_HOLIDAY OT 2 896.55`, `REGULAR_HOLIDAY_REST REGULAR 8 3586.21`, `DOUBLE_HOLIDAY REGULAR 8 2758.62`, `DOUBLE_HOLIDAY_REST REGULAR 8 5379.31`, `ORDINARY ND 8 137.93`, `REGULAR_HOLIDAY ND 8 275.86`, `ORDINARY ND_OT 2 43.10`. Plus: factor 365 `REST_DAY REGULAR 8` = round(hourly₃₆₅ × 0.30 × 8); negative hours throws.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement per spec "Premium pay".
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: holiday, rest-day, OT and night-differential pay`

### Task 5: Pay dates

**Files:** Create `app/Payroll/Calc/PayDates.php`; Test `tests/Unit/Calc/PayDatesTest.php`

**Interfaces:**
- Produces: `PayDates::payDate(DateTimeImmutable $periodStart, array $holidays): DateTimeImmutable` — `$holidays` is a list of `'Y-m-d'` strings. Start day 1 → nominal 15th; day 16 → 30th or last day of month if shorter; step back one day while Saturday, Sunday or in `$holidays`. Start day not 1 or 16 → `\InvalidArgumentException`.
- `PayDates::periodEnd(DateTimeImmutable $periodStart): DateTimeImmutable` — 15th or last day of month.

- [ ] **Step 1: Failing tests:** `2026-12-01 → 2026-12-15`; `2026-11-01 → 2026-11-13`; `2026-08-01 → 2026-08-14`; `2026-11-16 → 2026-11-30`; `2026-05-16 → 2026-05-29`; `2027-02-16 → 2027-02-26`; `2028-02-16 → 2028-02-29`; `2026-12-16` with holidays `['2026-12-30']` → `2026-12-29`; holidays `['2026-11-13']` with start `2026-11-01` → `2026-11-12`; every period start 2026-01..2030-12 with no holidays → weekday Mon–Fri; start `2026-12-05` throws.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: pay dates avoiding weekends and holidays`

### Task 6: Allowance, leave-conversion and loan splits

**Files:** Create `app/Payroll/Calc/Splits.php`; Test `tests/Unit/Calc/SplitsTest.php`

**Interfaces:**
- Produces (each returns `array{exempt: BigDecimal, taxable: BigDecimal}` unless noted):
  - `Splits::allowance(BigDecimal $amountPerCutoff, bool $taxable, ?BigDecimal $monthlyExemptCap)` — taxable type → all taxable; else exempt = min(amount, cap/2), rest taxable; null cap on non-taxable type → all exempt.
  - `Splits::leaveConversion(BigDecimal $monthly, int $factor, BigDecimal $days, BigDecimal $daysAlreadyConvertedThisYear)` — first 10 days/year exempt.
  - `Splits::loanDeduction(BigDecimal $amortization, BigDecimal $balance): BigDecimal` — min, never negative.

- [ ] **Step 1: Failing tests:** rice 1500 cap 2000 → exempt 1000.00 / taxable 500.00; hazard 3000 taxable → 0.00 / 3000.00; leave 3 days, 0 prior → 4137.93 / 0.00; leave 3 days, 9 prior → 1379.31 / 2758.62; leave 2 days, 12 prior → 0.00 / 2758.62; loan (1000, 700) → 700.00; loan (1000, 0) → 0.00.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: allowance, leave conversion and loan splits`

### Task 7: Payslip calculator

**Files:** Create `app/Payroll/Calc/PayInputs.php`, `PayslipResult.php`, `PayslipCalculator.php`; Test `tests/Unit/Calc/PayslipCalculatorTest.php`

**Interfaces:**
- Consumes: Tasks 1–6.
- Produces:
  - `final readonly class PayInputs` (constructor, named args): `BigDecimal $monthlySalary, int $cutoff, int $dailyRateFactor = 261, bool $minimumWageEarner = false, BigDecimal|string $daysAbsent = '0', int $minutesLate = 0, array $hours = [] /* "DAYTYPE:KIND" => string hours */, array $allowances = [] /* list of ['name'=>string,'amount'=>string,'taxable'=>bool,'monthlyCap'=>?string] */, string $leaveDays = '0', string $leaveDaysAlreadyThisYear = '0', array $loans = [] /* list of ['loanId'=>int,'label'=>string,'amortization'=>string,'balance'=>string] */, string $otherTaxableEarnings = '0', string $otherDeductions = '0'`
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
- [ ] **Step 4:** `php artisan test tests/Unit` → all PASS
- [ ] **Step 5:** Commit `feat: payslip calculator`

### Task 8: Employees and allowances

**Files:** Migrations + models `Employee`, `AllowanceType`, `EmployeeAllowance`; seeder `AllowanceTypeSeeder` (spec's four types); controllers `EmployeeController`, `EmployeeAllowanceController`, `AllowanceTypeController` (resource); Blade views under `resources/views/employees/`, `allowance-types/`; Test `tests/Feature/EmployeeTest.php`, `AllowanceTest.php`

**Interfaces:**
- Produces: `employees(id, employee_no unique, last_name, first_name, position, department, tin, sss_no, philhealth_no, pagibig_no, monthly_salary decimal(12,2), minimum_wage_earner bool, date_hired date, active bool)`; `Employee::scopeActive()`; `allowance_types(id, name unique, taxable bool, monthly_exempt_cap decimal nullable)`; `employee_allowances(id, employee_id, allowance_type_id, amount_per_cutoff decimal, active bool)`; routes `employees.*`, `allowance-types.*`, `employees.allowances.*`.

- [ ] **Step 1: Failing tests:** guest GET `/employees` → redirect `/login`; staff creates employee; `monthly_salary` ≤ 0 → validation error; duplicate `employee_no` → validation error; index hides inactive unless `?all=1`; attach "Hazard pay 3000" to an employee and list it on the employee page; seeder creates 4 types.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement with Form Requests for validation.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: employees and allowances`

### Task 9: Holidays and loans

**Files:** Migrations + models `Holiday`, `Loan`; controllers `HolidayController`, `LoanController`; views; Tests `tests/Feature/HolidayTest.php`, `LoanTest.php`

**Interfaces:**
- Produces: `holidays(id, date unique, name, type enum regular|special)`; `Holiday::datesBetween(DateTimeImmutable $from, DateTimeImmutable $to): array` (`'Y-m-d'` list); `loans(id, employee_id, kind enum SSS_SALARY|SSS_CALAMITY|PAGIBIG_MPL|PAGIBIG_CALAMITY|COMPANY|CASH_ADVANCE, principal, amortization_per_cutoff, start_date, balance, closed_at nullable)`; `Loan::scopeOpenOn(date)` (not closed, start_date ≤ date, balance > 0); routes `holidays.*`, `employees.loans.*`.

- [ ] **Step 1: Failing tests:** duplicate holiday date rejected; `datesBetween` returns only in-range dates; new loan sets `balance = principal`; amortization > principal rejected; `openOn` excludes future-start and closed loans; loan list on employee page shows balance.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: holiday calendar and loans`

### Task 10: Pay periods — create, compute, finalize

**Files:** Migrations + models `PayPeriod`, `PayrollEntry`, `LoanDeduction`; `app/Services/PayrollService.php`; `app/Exceptions/PeriodLocked.php`, `NegativeNetPay.php`; Test `tests/Feature/PayrollServiceTest.php`

**Interfaces:**
- Consumes: `PayslipCalculator`, `PayDates`, `Holiday::datesBetween`, `Loan::openOn`, `EmployeeAllowance`.
- Produces:
  - `pay_periods(id, start date unique, end date, pay_date date, status enum draft|finalized, finalized_at, finalized_by)`; `PayPeriod::cutoff(): int`.
  - `payroll_entries(id, pay_period_id, employee_id, days_absent decimal(5,2), minutes_late int, hours json, leave_days decimal(5,2), skip_loans bool, other_taxable_earnings, other_deductions, result json nullable, net_pay decimal nullable)`, unique (pay_period_id, employee_id).
  - `loan_deductions(id, payroll_entry_id, loan_id, amount)` — written at finalize.
  - `PayrollService::createPeriod(DateTimeImmutable $start): PayPeriod` — entries for active employees only.
  - `PayrollService::computeEntry(PayrollEntry $e): PayslipResult` — builds `PayInputs` from employee, active allowances, open loans (unless `skip_loans`), leave days already converted in finalized entries this year, and (for Dec 16 cutoff) the 13th-month taxable excess (Task 12); stores `result` = `toArray()` + employee name/salary snapshot.
  - `PayrollService::computePeriod(PayPeriod $p): void` — also recomputes `pay_date` with current holidays.
  - `PayrollService::finalizePeriod(PayPeriod $p, User $u): void` — in a DB transaction: recompute; throw `NegativeNetPay` (with employee names) if any net < 0; write `loan_deductions`, reduce loan balances, close paid loans; set status.
  - Model `updating`/`deleting` listeners on `PayPeriod` (except the finalize transition), `PayrollEntry`, `LoanDeduction` throw `PeriodLocked` when the period is finalized.

- [ ] **Step 1: Failing tests:** `createPeriod(2026-12-16)` → end 2026-12-31, pay_date 2026-12-30, entries only for active employees; add holiday 2026-12-30 then `computePeriod` → pay_date 2026-12-29; compute stores net 13271.30 for the 30,000 employee; loan balance 700 amortization 1000 → deducts 700 and loan closed after finalize; negative net → `NegativeNetPay` naming employee, status stays draft, loan balances unchanged; `skip_loans` → no loan deduction; after finalize, updating an entry → `PeriodLocked`; deactivating an employee after finalize keeps their entry and snapshot.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: pay periods, compute and finalize`

### Task 11: Payroll screens

**Files:** `app/Http/Controllers/PayPeriodController.php`, `PayrollEntryController.php`, `app/Http/Requests/PayrollEntryRequest.php`; views `resources/views/payroll/{index,show,entry}.blade.php`; Test `tests/Feature/PayrollScreensTest.php`

**Interfaces:**
- Consumes: `PayrollService`.
- Produces routes: `payroll.index`, `payroll.store`, `payroll.show {period}`, `payroll.entry.edit {entry}`, `payroll.entry.update {entry}`, `payroll.compute {period}` (POST), `payroll.finalize {period}` (POST).

- [ ] **Step 1: Failing tests:** guest → login redirect; create period via POST; entry page shows an hours grid (8 day types × 4 hour kinds, inputs named `hours[DAYTYPE:KIND]`), absences, late minutes, leave days, skip-loans checkbox; update saves and recomputes the entry; ND hours > REGULAR hours of the same day type → validation error; ND_OT > OT → validation error; negative hours → validation error; index and show display the pay date; show lists each employee's gross, deductions, net and a totals row; finalize with a negative entry shows error naming the employee; edit/update on finalized period → 403.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: payroll screens`

### Task 12: 13th-month pay

**Files:** `app/Payroll/Calc/ThirteenthMonth.php`; migrations + models `ThirteenthMonthRun`, `ThirteenthMonthLine`; service methods in `PayrollService`; controller + views `resources/views/thirteenth/*`; Tests `tests/Unit/Calc/ThirteenthMonthTest.php`, `tests/Feature/ThirteenthMonthTest.php`

**Interfaces:**
- Produces:
  - `ThirteenthMonth::TAX_EXEMPT_CAP = '90000'`; `ThirteenthMonth::compute(BigDecimal $basicEarnedTotal): array{amount: BigDecimal, taxableExcess: BigDecimal}`
  - `thirteenth_month_runs(id, year unique, release_date, status draft|finalized)`; `thirteenth_month_lines(id, run_id, employee_id, basic_earned, projected, amount, taxable_excess)`
  - `PayrollService::createThirteenthRun(int $year): ThirteenthMonthRun` — release date = `PayDates::payDate(Dec 1, holidays)`; lines for employees with any entry that year; basic earned from finalized entries (`basicPay − absenceDeduction − lateDeduction`); unfinalized cutoffs projected at monthly / 2.
  - `PayrollService::finalizeThirteenthRun(ThirteenthMonthRun $r, User $u): void`
  - `computeEntry` (Task 10) adds a finalized run's `taxable_excess` to the Dec 16 entry's other taxable earnings; `finalizePeriod` of a Dec 16 cutoff throws if that year's run exists and is still draft.
  - Routes `thirteenth.show {year}`, `thirteenth.store`, `thirteenth.finalize {run}`, `thirteenth.csv {run}`; printable 13th-month slip.

- [ ] **Step 1: Failing tests:** `compute('360000')` → 30000.00 / 0.00; `compute('358620.69')` → 29885.06 / 0.00; `compute('1440000')` → 120000.00 / 30000.00; 2026 release date = 2026-12-15 and ≤ 2026-12-24; mid-year hire covers only their cutoffs; Dec 16 entry of a 120,000 employee includes 30000.00 extra taxable; finalized run is read-only.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: 13th-month pay`

### Task 13: Payslips and payroll register

**Files:** `app/Http/Controllers/PayslipController.php`, `RegisterController.php`; views `resources/views/payslips/{single,batch}.blade.php` (print CSS, one payslip per page); Test `tests/Feature/OutputsTest.php`

**Interfaces:**
- Consumes: `PayrollEntry.result` via `PayslipResult::fromArray` — never recompute for output.
- Produces routes: `payslips.show {entry}`, `payslips.batch {period}`, `register.csv {period}`.

- [ ] **Step 1: Failing tests:** payslip shows `config('payroll.company_name')`, employee, period, pay date, each non-zero premium line labelled `DayType::label() – HourKind::label()`, each allowance, leave conversion, each loan with remaining balance, contributions, tax, net `13,271.30`; register CSV header `employee_no,name,basic,absence,late,premiums,allowances_taxable,leave_taxable,other_earnings,gross_taxable,non_taxable,sss_ee,philhealth_ee,pagibig_ee,tax,loans,other_deductions,net,sss_er,sss_ec,philhealth_er,pagibig_er` and a final `TOTAL` row; entry never computed → 404.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** `php artisan test` (full suite) → all PASS
- [ ] **Step 5:** Commit `feat: payslips and payroll register`
