# Hospital Payroll System — Design

Status: draft for owner review. Points marked **[assumed]** are Claude's calls;
confirm them with HR / the hospital's accountant before go-live. Points marked
**[owner]** were decided by the owner.

## Intent

A web app for the payroll/HR staff of a **private hospital in the Philippines**
**[owner]**. Hospital staff (nurses, aides, med techs, admin) work 24/7 shifts,
so each cutoff involves night shifts, holiday and rest-day duty and overtime.
Staff enter each employee's hours per cutoff; the app computes pay, premiums,
allowances, government contributions (SSS, PhilHealth, Pag-IBIG), loan
deductions and BIR withholding tax, locks the result, and prints payslips and
a payroll register.

## Goals

- Employee records: employee no., name, position, department, TIN, SSS,
  PhilHealth and Pag-IBIG numbers, monthly basic salary, minimum-wage-earner
  flag, date hired, active flag.
- Holiday calendar maintained by staff (date, name, regular | special), since
  holidays are proclaimed yearly.
- Semi-monthly pay periods: cutoff 1 = 1st–15th, cutoff 2 = 16th–end of month.
- Pay dates **[owner]**: the **15th** and the **30th** (February: last day of
  the month). If the pay date is a Saturday, Sunday **or a holiday in the
  calendar**, pay on the nearest earlier working day. Payroll is never released
  on a weekend or holiday.
- Per employee per cutoff, staff enter: days absent, minutes late, an hours
  grid (day type × hour kind, below), leave days converted to cash, other
  taxable earnings, other deductions.
- Recurring allowances / earnings per employee (hazard pay, rice subsidy, meal,
  etc.) applied automatically each cutoff **[owner]**.
- Loans (SSS, Pag-IBIG, company loan, cash advance) with amortization deducted
  automatically each cutoff until paid **[owner]**.
- 13th-month pay run once a year.
- Finalize a period → read-only. Refuse to finalize while any net pay < 0.
- Printable payslips [owner]: a Print button on each payslip and a "print all" for the whole payroll, one payslip per A4 page (also fits Letter); payroll register CSV.
- Staff-only access (login). **[assumed]**

- All amounts are in Philippine pesos (₱) [owner].

## Non-goals (v1)

Employee self-service, shift scheduling/rostering, biometric import, doctors'
professional fees (handled outside payroll), BIR 2316 / alphalist, bank payment
files, leave balance tracking (only conversion to cash is paid), multi-branch.

## Anti-goals

- Wrong money: arbitrary-precision decimals (`brick/math`), half-up rounding to
  centavos per line item; never PHP floats.
- Silent changes to a finalized payroll.

## Rate settings [owner]

Every rate and limit in this document (daily-rate divisor, night
differential, the holiday / rest-day / OT table, SSS, PhilHealth and Pag-IBIG
rates and limits, the tax table, tax-free leave days, the 13th-month tax-free
cap) is set up once on a **Rates** screen and saved in the database. The
values below are the defaults the app starts with. Changes apply to payroll
computed afterwards; finalized payslips keep a copy of the rates they used.
No code change is needed when the government updates a rate.

## Pay rules

All employees are monthly-rated. **[assumed]**

- Period basic pay = monthly salary / 2.
- Daily rate = monthly × 12 / **261** (setting `DAILY_RATE_FACTOR`, default 261
  **[assumed]**; hospitals sometimes use 313 or 365). Hourly = daily / 8.
- Absence deduction = daily × days absent. Late deduction = hourly / 60 × minutes.

### Premium pay (double pay, 30%, OT, night differential) [owner]

Hours are entered per day type, split into four kinds: `REGULAR` (first 8 h),
`OT`, `ND` (10 pm–6 am within the first 8 h), `ND_OT` (10 pm–6 am during OT).

| Day type | Rate (first 8 h) | OT rate | Rest day? |
|---|---|---|---|
| `ORDINARY` | 100% | 125% | no |
| `REST_DAY` | 130% | 169% | yes |
| `SPECIAL` special non-working day ("30%") | 130% | 169% | no |
| `SPECIAL_REST` | 150% | 195% | yes |
| `REGULAR_HOLIDAY` ("double pay") | 200% | 260% | no |
| `REGULAR_HOLIDAY_REST` | 260% | 338% | yes |
| `DOUBLE_HOLIDAY` | 300% | 390% | no |
| `DOUBLE_HOLIDAY_REST` | 390% | 507% | yes |

- A day is "already in monthly pay" if it is not a rest day, or if
  `DAILY_RATE_FACTOR = 365`. **[assumed]**
- `REGULAR` pay = hourly × (rate − 1.00 if already in monthly pay, else rate) × hours.
  So ordinary hours add nothing, a worked regular holiday adds the extra 100%
  (double pay), a worked special day adds 30%.
- `OT` pay = hourly × OT rate × hours.
- `ND` pay = hourly × 0.10 × rate × hours. `ND_OT` pay = hourly × 0.10 × OT rate × hours.
- Unworked regular holidays need no entry (already in the monthly salary).

### Allowances and recurring earnings [owner]

- `AllowanceType(name, taxable: bool, monthly_exempt_cap: decimal|null)`.
  Seeded: *Hazard pay* (taxable, no cap), *Rice subsidy* (non-taxable, cap
  2,000/month), *Meal allowance* (taxable), *Uniform/clothing* (non-taxable,
  cap 500/month). **[assumed — accountant to confirm current BIR de minimis
  caps; caps are editable data, not code]**
- `EmployeeAllowance(employee, type, amount_per_cutoff, active)`.
- Per cutoff, for a non-taxable type: exempt portion = min(amount, cap / 2);
  the excess is taxable. Taxable types are fully taxable.

### Loans [owner]

- `Loan(employee, kind: SSS_SALARY | SSS_CALAMITY | PAGIBIG_MPL |
  PAGIBIG_CALAMITY | COMPANY | CASH_ADVANCE, principal, amortization_per_cutoff,
  start_date, balance)`.
- Each cutoff whose start ≥ loan start deducts min(amortization, balance).
  Staff can tick "skip loans this cutoff" on an entry. Finalizing the period
  reduces balances; a loan with balance 0 is closed.

### Leave conversion [owner]

- Pay = daily rate × leave days converted.
- The first **10 days per calendar year** per employee are non-taxable; days
  beyond 10 are taxable. **[assumed — confirm with accountant]**

### Totals

- Gross taxable = basic + premiums + taxable allowance portion + taxable leave
  conversion + other taxable earnings − absence − late.
- Non-taxable = non-taxable allowance portion + non-taxable leave conversion.
- Contributions on the **monthly basic salary**; monthly shares rounded to
  centavos, cutoff 1 deducts half (rounded), cutoff 2 deducts the remainder.
  **[assumed]**
  - SSS (2025 rates): MSC = 500 × floor((salary + 250) / 500), clamped to
    5,000–35,000. Employee 5% of MSC; employer 10% of MSC; EC (employer) 10 if
    MSC < 15,000 else 30.
  - PhilHealth: 5% of salary clamped to 10,000–100,000, split 50/50.
  - Pag-IBIG: employee 1% if salary ≤ 1,500 else 2%; employer 2%; both on
    salary capped at 10,000.
- Taxable income = max(0, gross taxable − employee contributions).
- Withholding tax = 0 for minimum wage earners; otherwise BIR TRAIN
  semi-monthly table (2023 onward):

  | Over | Not over | Tax |
  |---|---|---|
  | 0 | 10,417 | 0 |
  | 10,417 | 16,667 | 15% of excess over 10,417 |
  | 16,667 | 33,333 | 937.50 + 20% over 16,667 |
  | 33,333 | 83,333 | 4,270.70 + 25% over 33,333 |
  | 83,333 | 333,333 | 16,770.70 + 30% over 83,333 |
  | 333,333 | — | 91,770.70 + 35% over 333,333 |

- Net pay = gross taxable + non-taxable − employee contributions − tax − loan
  deductions − other deductions.

## 13th-month pay

- Amount = basic salary earned in the calendar year ÷ 12, where basic earned
  per cutoff = basic − absence − late (excludes premiums, allowances, leave
  conversion, other earnings).
- Separate yearly run. Release date = pay date of the December 1–15 cutoff
  (same weekend/holiday rule), must be ≤ Dec 24. Cutoffs not yet finalized at
  release are projected at monthly / 2. **[assumed]**
- First ₱90,000 tax-exempt; the excess is added to the December 16–31 cutoff's
  taxable earnings. No contributions on 13th-month pay.

## Worked examples (pin tests)

- Monthly 30,000, cutoff 1, no adjustments → basic 15,000; SSS 750;
  PhilHealth 375; Pag-IBIG 100; taxable 13,775; tax 503.70; **net 13,271.30**.
- Hourly 172.4137931…, 8 regular hours unless stated: ordinary OT 2 h = 431.03;
  rest day = 1,793.10; rest-day OT 2 h = 582.76; special day = 413.79; special
  on rest day = 2,068.97; regular holiday = 1,379.31; regular holiday OT 2 h =
  896.55; regular holiday on rest day = 3,586.21; double holiday = 2,758.62;
  double holiday on rest day = 5,379.31; ND ordinary 8 h = 137.93; ND regular
  holiday 8 h = 275.86; ND on ordinary OT 2 h = 43.10.
- Pay dates: Nov 15 2026 (Sun) → Fri Nov 13; May 30 2026 (Sat) → Fri May 29;
  Feb 28 2027 (Sun) → Fri Feb 26; Dec 30 2026 (Rizal Day, Wed) → Tue Dec 29.
- 13th month: 30,000/month full year = 30,000.00; one day absent = 29,885.06;
  120,000/month → 120,000.00 with 30,000.00 taxable excess.
- Leave conversion: 30,000/month, 3 days = 4,137.93 non-taxable; if 9 days were
  already converted this year, 3 days → 1,379.31 non-taxable + 2,758.62 taxable.
- Rice subsidy 1,500/cutoff with 2,000/month cap → 1,000 non-taxable + 500 taxable.

## Approaches considered

1. **Plain PHP, no framework (chosen; owner asked for native PHP).** A small
   hand-written core (front controller, router, PDO, session login, CSRF,
   plain-PHP templates); Composer only for autoloading, `brick/math` and
   PHPUnit. Runs on any PHP host, XAMPP included.
2. Laravel 12: less code to write (auth, migrations, validation built in);
   proposed earlier, replaced at the owner's request.
3. Python/Django: first proposal; replaced at the owner's request for PHP.

## Left to the builder

Styling, route names beyond those in the plan, form layout.
