# Hospital Payroll System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A staff-only Django web app that runs semi-monthly payroll for a private Philippine hospital: hours in, payslips and register out.

**Architecture:** All pay math lives in a pure-Python package `payroll/calc/` (no Django imports) so it is unit-tested in isolation. Django apps `employees` and `payroll` store data, call the calc package, and snapshot results into `PayrollEntry` rows that become read-only once the period is finalized.

**Tech Stack:** Python 3.12, Django 5.2 LTS, SQLite, pytest + pytest-django.

**Spec:** `docs/superpowers/specs/2026-12-11-payroll-system-design.md`

## Global Constraints

- Money is `decimal.Decimal` everywhere; never `float`. Round with `ROUND_HALF_UP` to `Decimal("0.01")` per line item via `to_money`.
- Model money fields: `DecimalField(max_digits=12, decimal_places=2)`.
- `payroll/calc/` must not import Django.
- `DAILY_RATE_FACTOR = 261` lives in `config/settings.py` and is passed into calc functions, never imported inside `calc/`.
- Pay dates are the 15th and 30th (Feb: last day); a Saturday/Sunday pay date moves to the Friday before. No pay date is ever a Saturday or Sunday.
- Every view requires login (`LoginRequiredMixin` / `login_required`).
- A finalized `PayPeriod` and its entries cannot be modified; attempts raise `PeriodLocked`.

## Review Focus

1. **Negative net pay** (big loan deduction, many absences) — finalize must be refused with a message naming the employee; covered in Task 7.
2. **Second-cutoff contribution remainder** with odd centavos (e.g. salary 25,555 → PhilHealth EE monthly 638.88: cutoff 1 = 319.44, cutoff 2 = 319.44; salary 25,557 → monthly 638.93: 319.47 + 319.46) — covered in Task 2.
3. **Tax bracket boundaries** (exactly 10,417.00; 16,667.00) — no jump or negative tax; Task 3.
4. **Editing after finalize** via form POST or admin — must be blocked; Tasks 7 and 8.
5. **Inactive employees** must not be added to new periods, but must still show on old finalized payslips; Task 7.

---

### Task 1: Project scaffold and money helper

**Files:**
- Create: `requirements.txt` (`Django>=5.2,<5.3`, `pytest`, `pytest-django`), `pytest.ini` (`DJANGO_SETTINGS_MODULE = config.settings`), `manage.py`, `config/{__init__,settings,urls,wsgi}.py`, `payroll/__init__.py`, `payroll/calc/__init__.py`, `payroll/calc/money.py`, `.gitignore` (`*.sqlite3`, `__pycache__/`, `.venv/`)
- Test: `tests/calc/test_money.py`

**Interfaces:**
- Produces: `to_money(value: Decimal | int | str) -> Decimal`; `CENT = Decimal("0.01")`; settings `DAILY_RATE_FACTOR = 261`, `LANGUAGE_CODE="en-ph"`, `TIME_ZONE="Asia/Manila"`.

- [ ] **Step 1: Write failing tests**
```python
def test_rounds_half_up(): assert to_money(Decimal("862.065")) == Decimal("862.07")
def test_accepts_int_and_str(): assert to_money(5) == Decimal("5.00") and to_money("1.005") == Decimal("1.01")
def test_rejects_float():
    with pytest.raises(TypeError): to_money(1.5)
```
- [ ] **Step 2:** `pip install -r requirements.txt && pytest tests/calc/test_money.py` → FAIL (import error)
- [ ] **Step 3:** Run `django-admin startproject config .`, add settings above, implement `to_money` (raise `TypeError` for `float`).
- [ ] **Step 4:** `pytest` → PASS; `python manage.py check` → "System check identified no issues"
- [ ] **Step 5:** Commit `feat: project scaffold and money helper`

### Task 2: Government contributions

**Files:** Create `payroll/calc/contributions.py`; Test `tests/calc/test_contributions.py`

**Interfaces:**
- Consumes: `to_money`
- Produces:
  - `@dataclass(frozen=True) class Contribution: employee: Decimal; employer: Decimal; ec: Decimal = Decimal("0.00")`
  - `sss(monthly_salary: Decimal) -> Contribution`
  - `philhealth(monthly_salary: Decimal) -> Contribution`
  - `pagibig(monthly_salary: Decimal) -> Contribution`
  - `period_share(monthly_amount: Decimal, cutoff: int) -> Decimal` — cutoff 1 = `to_money(monthly/2)`, cutoff 2 = `monthly − cutoff1`.

- [ ] **Step 1: Write failing tests** (values from spec)
```python
@pytest.mark.parametrize("salary,ee,er,ec", [
    ("4000", "250.00", "500.00", "10.00"),     # floor MSC 5,000
    ("5250", "275.00", "550.00", "10.00"),     # MSC 5,500
    ("24749", "1225.00", "2450.00", "30.00"),  # MSC 24,500
    ("25000", "1250.00", "2500.00", "30.00"),
    ("14749", "725.00", "1450.00", "10.00"),   # MSC 14,500, EC 10
    ("50000", "1750.00", "3500.00", "30.00"),  # cap MSC 35,000
])
def test_sss(salary, ee, er, ec): ...
# philhealth: 8000 -> 250/250; 30000 -> 750/750; 25555 -> 638.88/638.88; 150000 -> 2500/2500
# pagibig: 1500 -> 15.00/30.00; 30000 -> 200/200; 8000 -> 160/160
# period_share: (1500,1)->750, (1500,2)->750, (638.93,1)->319.47, (638.93,2)->319.46
```
- [ ] **Step 2:** `pytest tests/calc/test_contributions.py` → FAIL
- [ ] **Step 3:** Implement using the spec formulas (MSC = `500 * floor((salary + 250) / 500)` clamped 5,000–35,000).
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: SSS, PhilHealth, Pag-IBIG contributions`

### Task 3: Withholding tax

**Files:** Create `payroll/calc/tax.py`; Test `tests/calc/test_tax.py`

**Interfaces:**
- Produces: `withholding_tax_semimonthly(taxable: Decimal, is_minimum_wage_earner: bool = False) -> Decimal`; brackets as module constant `SEMI_MONTHLY_BRACKETS: list[tuple[Decimal, Decimal, Decimal]]` = (over, base_tax, rate).

- [ ] **Step 1: Failing tests**
```python
@pytest.mark.parametrize("taxable,tax", [
    ("0","0.00"), ("10417","0.00"), ("13775","503.70"), ("16667","937.50"),
    ("20000","1604.10"), ("33333","4270.70"), ("100000","21770.80"),
    ("400000","115104.15"),
])
def test_table(taxable, tax): ...
def test_mwe_exempt(): assert withholding_tax_semimonthly(Decimal("50000"), True) == Decimal("0.00")
def test_negative_taxable_is_zero(): assert withholding_tax_semimonthly(Decimal("-5")) == Decimal("0.00")
```
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement: pick the highest bracket whose `over` < taxable; `tax = base + rate × (taxable − over)`; `to_money`.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: BIR semi-monthly withholding tax`

### Task 4: Rates and premium pay (holiday, rest day, OT, night differential)

**Files:** Create `payroll/calc/rates.py`; Test `tests/calc/test_rates.py`

**Interfaces:**
- Produces:
  - `class DayType(StrEnum)`: `ORDINARY, REST_DAY, SPECIAL, SPECIAL_REST, REGULAR_HOLIDAY, REGULAR_HOLIDAY_REST, DOUBLE_HOLIDAY, DOUBLE_HOLIDAY_REST`
  - `class HourKind(StrEnum)`: `REGULAR, OT, ND, ND_OT`
  - `DAY_RATES: dict[DayType, tuple[Decimal, Decimal, bool]]` = (rate, ot_rate, rest_day) — values from the spec table; `rest_day` True for the four `*REST*`/`REST_DAY` types.
  - `ND_RATE = Decimal("0.10")`
  - `daily_rate(monthly: Decimal, factor: int) -> Decimal`, `hourly_rate(monthly: Decimal, factor: int) -> Decimal` (unrounded)
  - `premium_pay(monthly: Decimal, factor: int, day: DayType, kind: HourKind, hours: Decimal) -> Decimal` (rounded). "In monthly pay" = `not rest_day or factor == 365`.

- [ ] **Step 1: Failing tests** (monthly 30,000, factor 261; values from spec worked example)
```python
@pytest.mark.parametrize("day,kind,hours,pay", [
    ("ORDINARY","REGULAR","8","0.00"),
    ("ORDINARY","OT","2","431.03"),
    ("REST_DAY","REGULAR","8","1793.10"),
    ("REST_DAY","OT","2","582.76"),
    ("SPECIAL","REGULAR","8","413.79"),
    ("SPECIAL_REST","REGULAR","8","2068.97"),
    ("REGULAR_HOLIDAY","REGULAR","8","1379.31"),
    ("REGULAR_HOLIDAY","OT","2","896.55"),
    ("REGULAR_HOLIDAY_REST","REGULAR","8","3586.21"),
    ("DOUBLE_HOLIDAY","REGULAR","8","2758.62"),
    ("DOUBLE_HOLIDAY_REST","REGULAR","8","5379.31"),
    ("ORDINARY","ND","8","137.93"),
    ("REGULAR_HOLIDAY","ND","8","275.86"),
    ("ORDINARY","ND_OT","2","43.10"),
])
def test_premium_pay(day, kind, hours, pay): ...
def test_factor_365_pays_rest_day_premium_only():  # REST_DAY REGULAR 8h at factor 365 -> hourly*0.30*8
def test_negative_hours_rejected():  # ValueError
def test_regular_hours_over_8_per_entry_not_validated_here()  # validation lives in the form (Task 8)
```
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement per spec "Premium pay"; round only in `premium_pay`.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: holiday, rest-day, OT and night-differential pay`

### Task 4b: Pay dates

**Files:** Create `payroll/calc/paydates.py`; Test `tests/calc/test_paydates.py`

**Interfaces:**
- Produces: `pay_date(period_start: date) -> date` — start day 1 → nominal 15th; start day 16 → nominal 30th, or last day of month when the month has fewer than 30 days; if nominal is Saturday subtract 1 day, Sunday subtract 2. Start day not 1 or 16 → `ValueError`.

- [ ] **Step 1: Failing tests**
```python
@pytest.mark.parametrize("start,expected", [
    ("2026-12-01", "2026-12-15"),  # Tue, unchanged
    ("2026-11-01", "2026-11-13"),  # 15th is Sun -> Fri
    ("2026-08-01", "2026-08-14"),  # 15th is Sat -> Fri
    ("2026-11-16", "2026-11-30"),  # Mon, unchanged
    ("2026-05-16", "2026-05-29"),  # 30th is Sat -> Fri
    ("2027-02-16", "2027-02-26"),  # Feb 28 is Sun -> Fri
    ("2028-02-16", "2028-02-29"),  # leap year, Tue
])
def test_pay_date(start, expected): ...
def test_never_weekend():  # every period start 2026-01..2030-12: pay_date(s).weekday() < 5
def test_bad_start(): pytest.raises(ValueError, pay_date, date(2026, 12, 5))
```
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement with `calendar.monthrange`.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: pay date with weekend rollback`

### Task 5: Payslip calculation

**Files:** Create `payroll/calc/payslip.py`; Test `tests/calc/test_payslip.py`

**Interfaces:**
- Consumes: Tasks 2–4.
- Produces:
  - `@dataclass(frozen=True) class PayInputs: monthly_salary: Decimal; cutoff: int; is_minimum_wage_earner: bool = False; days_absent: Decimal = 0; minutes_late: int = 0; hours: Mapping[tuple[DayType, HourKind], Decimal] = {}; other_taxable_earnings: Decimal = 0; nontaxable_allowances: Decimal = 0; other_deductions: Decimal = 0; daily_rate_factor: int = 261`
  - `@dataclass(frozen=True) class PayslipResult:` `basic_pay, premiums: dict[tuple[DayType, HourKind], Decimal], premiums_total, absence_deduction, late_deduction, other_taxable_earnings, gross_taxable, nontaxable_allowances, sss_ee, philhealth_ee, pagibig_ee, sss_er, sss_ec, philhealth_er, pagibig_er, taxable_income, withholding_tax, other_deductions, net_pay` (all `Decimal`)
  - `compute_payslip(inputs: PayInputs) -> PayslipResult`

- [ ] **Step 1: Failing tests**
```python
def test_worked_example():
    r = compute_payslip(PayInputs(monthly_salary=D("30000"), cutoff=1))
    assert (r.basic_pay, r.sss_ee, r.philhealth_ee, r.pagibig_ee) == (D("15000.00"), D("750.00"), D("375.00"), D("100.00"))
    assert (r.taxable_income, r.withholding_tax, r.net_pay) == (D("13775.00"), D("503.70"), D("13271.30"))
def test_absence_and_late():  # 1 day absent, 30 min late -> 1379.31 and 86.21
def test_premiums_sum_into_gross():  # (ORDINARY,ND) 8h + (ORDINARY,OT) 2h -> premiums_total 568.96
def test_holiday_double_pay_in_gross():  # (REGULAR_HOLIDAY,REGULAR) 8h -> gross 16379.31
def test_nontaxable_not_taxed():  # 2000 allowance: net +2000, tax unchanged
def test_mwe_has_contributions_but_no_tax()
def test_net_can_be_negative():  # other_deductions 20000 -> net_pay < 0 (not clamped; Task 7 blocks finalize)
```
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement per spec "Pay rules"; contributions via `period_share(..., inputs.cutoff)`.
- [ ] **Step 4:** `pytest tests/calc` → all PASS
- [ ] **Step 5:** Commit `feat: payslip computation`

### Task 6: Employee records

**Files:** Create `employees/` app (`models.py`, `admin.py`, `forms.py`, `views.py`, `urls.py`, `templates/employees/{list,form}.html`), `templates/base.html`, login URLs in `config/urls.py`; Test `tests/test_employees.py`

**Interfaces:**
- Produces: `Employee(employee_no: CharField unique, last_name, first_name, position, department, tin, sss_no, philhealth_no, pagibig_no, monthly_salary: DecimalField, is_minimum_wage_earner: bool=False, is_active: bool=True)`; `Meta.ordering = ["last_name", "first_name"]`; URLs `employees:list`, `employees:create`, `employees:edit`.

- [ ] **Step 1: Failing tests:** anonymous GET `employees:list` → 302 to login; staff creates employee via POST → row exists; `monthly_salary` ≤ 0 → form error; duplicate `employee_no` → form error; list hides inactive unless `?all=1`.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement model, `makemigrations`, ModelForm with `clean_monthly_salary`, class-based views with `LoginRequiredMixin`.
- [ ] **Step 4:** `pytest tests/test_employees.py` → PASS
- [ ] **Step 5:** Commit `feat: employee records`

### Task 7: Pay periods, entries, compute and finalize

**Files:** Modify `payroll/` into a Django app (`apps.py`, `models.py`, `services.py`, `admin.py`); Test `tests/test_payroll_services.py`

**Interfaces:**
- Consumes: `Employee`, `compute_payslip`, `PayInputs`, `DayType`, `HourKind`.
- Produces:
  - `PayPeriod(start: DateField, end: DateField, pay_date: DateField (set by `create_period` via `pay_date()`), status: "draft"|"finalized", finalized_at, finalized_by)`; unique `start`; property `cutoff -> 1 if start.day == 1 else 2`.
  - `PayrollEntry(period FK, employee FK PROTECT, days_absent, minutes_late, other_taxable_earnings, nontaxable_allowances, other_deductions, hours: JSONField {"DAYTYPE:KIND": "str decimal"}, result: JSONField | null, net_pay: DecimalField | null)`; unique (`period`, `employee`).
  - `class PeriodLocked(Exception)`, `class NegativeNetPay(Exception)` (carries employee list).
  - `create_period(start: date) -> PayPeriod` — start must be day 1 or 16; end = 15 or last day of month; adds one entry per **active** employee.
  - `compute_entry(entry) -> PayslipResult` — snapshots `result` (all fields as strings, plus employee name/salary at time of compute) and `net_pay`.
  - `compute_period(period) -> None`
  - `finalize_period(period, user) -> None` — recomputes all, raises `NegativeNetPay` if any `net_pay < 0`, else sets status.
  - `PayrollEntry.save()` / `PayPeriod.save()` raise `PeriodLocked` when period is finalized (except the finalize transition itself).

- [ ] **Step 1: Failing tests:** `create_period(date(2026,12,16))` → end 2026-12-31, pay_date 2026-12-30, entries only for active employees; start on day 5 → `ValueError`; compute stores net 13271.30 for the 30,000 employee; finalize with a negative entry → `NegativeNetPay` naming that employee, status stays draft; after finalize, editing an entry → `PeriodLocked`; deactivating an employee after finalize leaves their entry and snapshot intact.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement models, migration, services (wrap finalize in `transaction.atomic`). Admin: entries read-only when period finalized.
- [ ] **Step 4:** `pytest tests/test_payroll_services.py` → PASS
- [ ] **Step 5:** Commit `feat: pay periods, compute and finalize`

### Task 8: Payroll screens

**Files:** Create `payroll/{forms,views,urls}.py`, `payroll/templates/payroll/{period_list,period_detail,entry_form}.html`; Test `tests/test_payroll_views.py`

**Interfaces:**
- Consumes: Task 7 services.
- Produces URLs: `payroll:periods`, `payroll:period_create`, `payroll:period_detail <pk>`, `payroll:entry_edit <pk>`, `payroll:period_compute <pk>` (POST), `payroll:period_finalize <pk>` (POST).

- [ ] **Step 1: Failing tests:** anonymous → login redirect; create period via POST; entry form shows an hours grid (rows = 8 `DayType`, columns = 4 `HourKind`), saves absences, late minutes and the grid, then recomputes that entry; ND hours > regular hours on the same day type → form error; ND_OT hours > OT hours → form error; period list and detail show the pay date; detail page lists each employee's gross, deductions, net and totals row; finalize POST with a negative entry shows error message with the employee name; entry_edit on finalized period → 403.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement; entry form = ModelForm + 32 `DecimalField(min_value=0, required=False)` named `h_<DAYTYPE>_<KIND>`, stored into `hours` JSON (zeros omitted).
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: payroll screens`

### Task 8b: 13th-month pay

**Files:** Create `payroll/calc/thirteenth.py`, models/services/views in `payroll/` (`ThirteenthMonthRun`, `ThirteenthMonthLine`), template `payroll/templates/payroll/thirteenth.html`; Tests `tests/calc/test_thirteenth.py`, `tests/test_thirteenth_run.py`

**Interfaces:**
- Consumes: finalized `PayrollEntry.result` (`basic_pay`, `absence_deduction`, `late_deduction`), `pay_date`, `period_share`-style rounding via `to_money`.
- Produces:
  - `TAX_EXEMPT_CAP = Decimal("90000")`
  - `thirteenth_month(basic_earned_total: Decimal) -> tuple[Decimal, Decimal]` → (amount, taxable_excess)
  - `ThirteenthMonthRun(year unique, release_date, status draft|finalized)`; `ThirteenthMonthLine(run FK, employee FK, basic_earned, projected, amount, taxable_excess)`
  - `create_thirteenth_run(year: int) -> ThirteenthMonthRun` — release_date = `pay_date(date(year,12,1))`; lines for employees with any entry that year; projects unfinalized cutoffs at monthly/2.
  - `compute_period` (Task 7) adds the finalized run's `taxable_excess` to the Dec 16 cutoff's other taxable earnings; Dec 16 period cannot finalize before that year's run is finalized if one exists in draft.
  - URLs `payroll:thirteenth <year>`, `payroll:thirteenth_csv <year>`; printable 13th-month slip.

- [ ] **Step 1: Failing tests:** `thirteenth_month(D("360000"))` → (30000.00, 0.00); `(D("358620.69"))` → (29885.06, 0.00); `(D("1440000"))` → (120000.00, 30000.00); run for a mid-year hire covers only their cutoffs; release_date for 2026 = 2026-12-15 (Tue) and ≤ Dec 24; Dec 16 entry of a 120,000 employee includes 30,000.00 extra taxable; finalized run is read-only (`PeriodLocked`).
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** → PASS
- [ ] **Step 5:** Commit `feat: 13th-month pay`

### Task 9: Payslip print and payroll register

**Files:** Create `payroll/templates/payroll/payslip.html` (print CSS, one per page), view functions in `payroll/views.py`; Test `tests/test_outputs.py`

**Interfaces:**
- Consumes: `PayrollEntry.result` snapshot.
- Produces URLs: `payroll:payslip <entry_pk>`, `payroll:payslips <period_pk>` (all, page-broken), `payroll:register_csv <period_pk>`.

- [ ] **Step 1: Failing tests:** payslip shows hospital name (`settings.COMPANY_NAME`), employee, period, pay date, every non-zero premium line labelled in words (e.g. "Regular holiday – overtime"), contributions, tax, net `13,271.30`; register CSV header `employee_no,name,basic,premiums,absence,late,other_earnings,gross_taxable,nontaxable,sss_ee,philhealth_ee,pagibig_ee,tax,other_deductions,net,sss_er,sss_ec,philhealth_er,pagibig_er` and a final `TOTAL` row; payslip for an entry never computed → 404.
- [ ] **Step 2:** → FAIL
- [ ] **Step 3:** Implement from the snapshot only (never recompute for output).
- [ ] **Step 4:** `pytest` (full suite) → PASS; `python manage.py check` clean
- [ ] **Step 5:** Commit `feat: payslips and payroll register`
