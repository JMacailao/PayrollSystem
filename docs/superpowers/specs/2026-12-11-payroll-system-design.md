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
- Staff-only access (Django login). **[assumed]**

## Non-goals (v1)

Employee self-service, shift scheduling/rostering, biometric import, doctors'
professional fees (handled outside payroll), 13th-month pay, BIR 2316 /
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
- Premium hours: pay = hourly × factor × hours. Factors are the **additional**
  pay on top of the monthly salary (261 factor already pays regular holidays
  and special days, but not rest days): **[assumed — confirm with accountant]**

  | Premium type | Factor |
  |---|---|
  | `REGULAR_OT` overtime on a regular day | 1.25 |
  | `REST_DAY` work on rest day (first 8 h) | 1.30 |
  | `REST_DAY_OT` | 1.69 |
  | `SPECIAL_DAY` work on special non-working day (first 8 h) | 0.30 |
  | `SPECIAL_DAY_OT` | 1.69 |
  | `REGULAR_HOLIDAY` work on regular holiday (first 8 h) | 1.00 |
  | `REGULAR_HOLIDAY_OT` | 2.60 |
  | `NIGHT_DIFF` hours worked 10 pm–6 am | 0.10 |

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

### Worked example (pins tests)

Monthly 30,000, first cutoff, no adjustments → basic 15,000; SSS 750;
PhilHealth 375; Pag-IBIG 100; taxable 13,775; tax 503.70; **net 13,271.30**.
Hourly rate 172.4137931…: 8 h `NIGHT_DIFF` = 137.93; 2 h `REGULAR_OT` = 431.03;
8 h `REGULAR_HOLIDAY` = 1,379.31; 8 h `REST_DAY` = 1,793.10.

## Approaches considered

1. **Django + SQLite, server-rendered pages (chosen).** Built-in login, admin,
   forms and migrations; one deployable; right size for an internal staff tool.
   SQLite → PostgreSQL later is a settings change.
2. FastAPI + React: nicer UI, but two codebases and hand-rolled auth with no
   v1 benefit.
3. Spreadsheet: quickest start, but no locking, audit or multi-user safety.

## Left to the builder

Styling, URL names, form layout, admin registration details.
