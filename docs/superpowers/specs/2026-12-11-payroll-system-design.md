# Hospital Payroll System — Design

Status: draft for owner review. Points marked **[assumed]** are Claude's calls
made without a requirements conversation; confirm them with HR / the
hospital's accountant before go-live.

## Intent

A web app for the payroll/HR staff of a **private hospital in the
Philippines**. Hospital staff (nurses, aides, med techs, admin) work 24/7
shifts, so each cutoff involves night shifts, holiday and rest-day duty and
overtime. Staff enter each employee's hours per cutoff; the app computes pay,
government contributions (SSS, PhilHealth, Pag-IBIG) and BIR withholding tax,
locks the result, and prints payslips and a payroll register.

## Goals

- Employee records: employee no., name, position, department, TIN, SSS,
  PhilHealth and Pag-IBIG numbers, monthly basic salary, minimum-wage-earner
  flag, active flag.
- Semi-monthly pay periods: cutoff 1 = 1st–15th, cutoff 2 = 16th–end of month.
- Pay dates (owner-confirmed): the **15th** and the **30th**. In February the
  second pay date is the last day of the month (28th/29th). If a pay date falls
  on a Saturday or Sunday, pay on the **Friday before**. Payroll is never
  released on a weekend. The pay date is shown on the period and payslip.
- Per employee per period, staff enter: days absent, minutes late, hours per
  premium type (table below), other taxable earnings, non-taxable allowances
  (rice, uniform, meal — entered as amounts), other deductions (loans, cash
  advances).
- Compute every line, show employee and employer contribution shares.
- Finalize a period → read-only. Refuse to finalize while any net pay < 0.
- Printable payslip per employee; payroll register as CSV.
- 13th-month pay (PD 851) for every rank-and-file employee who worked at least
  one month in the year, released on or before December 24.
- Staff-only access (Django login). **[assumed]**

## Non-goals (v1)

Employee self-service, shift scheduling/rostering, biometric import, doctors'
professional fees (handled outside payroll), BIR 2316 /
alphalist, bank payment files, leave balances, multi-branch.

## Anti-goals

- Wrong money: all amounts `Decimal`, half-up rounding to centavos per line
  item; never floats.
- Silent changes to a finalized payroll.

## Pay rules

All employees are monthly-rated. **[assumed]**

- Period basic pay = monthly salary / 2.
- Daily rate = monthly × 12 / **261** (company setting `DAILY_RATE_FACTOR`,
  default 261 **[assumed]**; hospitals sometimes use 313 or 365).
  Hourly = daily / 8.
- Absence deduction = daily × days absent. Late deduction = hourly / 60 × minutes.
- **Premium pay (DOLE holiday/rest-day/OT/ND rules).** Staff enter hours per
  day type, split into four kinds: regular hours (first 8 h), overtime hours,
  night-differential hours (10 pm–6 am within the first 8 h), and
  night-differential overtime hours.

  | Day type | Rate (first 8 h) | OT rate | In monthly pay? (261) |
  |---|---|---|---|
  | `ORDINARY` ordinary working day | 100% | 125% | yes |
  | `REST_DAY` | 130% | 169% | no |
  | `SPECIAL` special non-working day (the "30%") | 130% | 169% | yes |
  | `SPECIAL_REST` special day on rest day | 150% | 195% | no |
  | `REGULAR_HOLIDAY` (the "double pay") | 200% | 260% | yes |
  | `REGULAR_HOLIDAY_REST` regular holiday on rest day | 260% | 338% | no |
  | `DOUBLE_HOLIDAY` two regular holidays on one day | 300% | 390% | yes |
  | `DOUBLE_HOLIDAY_REST` double holiday on rest day | 390% | 507% | no |

  - Regular hours pay = hourly × (rate − 1.00 if the day is already in the
    monthly pay, else rate) × hours. So ordinary-day hours add nothing; a
    worked regular holiday adds the extra 100% (double pay); a worked special
    day adds 30%. With `DAILY_RATE_FACTOR = 365` rest days are also "in monthly
    pay". **[assumed]**
  - OT pay = hourly × OT rate × hours.
  - Night differential = hourly × 10% × that day's rate × ND hours.
  - Night differential on OT = hourly × 10% × that day's OT rate × hours.
  - Unworked regular holidays need no entry: the monthly salary already pays them.

- Gross taxable = basic + premiums + other taxable earnings − absence − late.
- Contributions computed on the **monthly basic salary**; monthly shares are
  rounded to centavos, the first cutoff deducts half (rounded), the second
  cutoff deducts the remainder so the month totals exactly. **[assumed]**
  - SSS (2025 rates): MSC = 500 × floor((salary + 250) / 500), clamped to
    5,000–35,000. Employee 5% of MSC; employer 10% of MSC; EC (employer) 10 if
    MSC < 15,000 else 30.
  - PhilHealth: 5% of salary clamped to 10,000–100,000, split 50/50.
  - Pag-IBIG: employee 1% if salary ≤ 1,500 else 2%; employer 2%; both on
    salary capped at 10,000.
- Taxable income = max(0, gross taxable − employee contributions for the period).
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

- Net pay = gross taxable + non-taxable allowances − employee contributions −
  withholding tax − other deductions.

## 13th-month pay

- Amount = total basic salary earned in the calendar year ÷ 12. Basic earned
  per cutoff = basic pay − absence − late deductions. It excludes OT,
  premiums, night differential, allowances and other earnings.
- Released as a separate 13th-month run with its own release date (default the
  December 15 pay date, moved to Friday if on a weekend; must be ≤ Dec 24).
  Cutoffs of the year not yet finalized at release are projected at full
  basic (monthly ÷ 2). **[assumed]**
- Up to ₱90,000 is tax-exempt. Any excess is added automatically to the
  December 16–31 cutoff's other taxable earnings, so it is taxed there.
- No SSS/PhilHealth/Pag-IBIG deductions on 13th-month pay.

### Worked example (pins tests)

Monthly 30,000, first cutoff, no adjustments → basic 15,000; SSS 750;
PhilHealth 375; Pag-IBIG 100; taxable 13,775; tax 503.70; **net 13,271.30**.
Hourly rate 172.4137931…, 8 regular hours unless stated: ordinary OT 2 h =
431.03; rest day = 1,793.10; rest-day OT 2 h = 582.76; special day = 413.79;
special on rest day = 2,068.97; regular holiday = 1,379.31; regular holiday OT
2 h = 896.55; regular holiday on rest day = 3,586.21; double holiday =
2,758.62; double holiday on rest day = 5,379.31; ND on ordinary day 8 h =
137.93; ND on regular holiday 8 h = 275.86; ND on ordinary OT 2 h = 43.10.
13th month: 30,000/month, full year, no absences = 30,000.00; with one day
absent = 29,885.06; 120,000/month → 120,000.00 with 30,000.00 taxable excess.

## Approaches considered

1. **Django + SQLite, server-rendered pages (chosen).** Built-in login, admin,
   forms and migrations; one deployable; right size for an internal staff tool.
   SQLite → PostgreSQL later is a settings change.
2. FastAPI + React: nicer UI, but two codebases and hand-rolled auth with no
   v1 benefit.
3. Spreadsheet: quickest start, but no locking, audit or multi-user safety.

## Left to the builder

Styling, URL names, form layout, admin registration details.
