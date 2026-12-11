# Attendance Import (Biometric + Duty Schedule) — Design

Status: approved by owner (2026-12-11), including the reviewer follow-ups below. **[owner]** = decided by the owner in conversation;
**[assumed]** = Claude's call, correct it if wrong.

## Intent

HR at LunaGoco Medical Center today reads biometric punches and the Excel duty
schedule by hand to work out each employee's lateness, absences, overtime and
night hours, then types them into payroll. This feature imports both files,
**connects each punch to the person's scheduled shift** to get a time in and
time out per duty day **[owner]**, lets HR review, fix and approve in one
screen, and fills the payroll entries automatically. It must be **easy to use**
for an HR clerk **[owner]**: few steps, problems shown first, nothing to set up
twice.

## Inputs (from the owner's sample files)

**Biometric file** (`.dat`, ZKTeco-style attendance log): one punch per line,
tab-separated, CRLF:
`<biometric id>\t<M/D/YYYY H:MM>\t1\t255\t1\t0`. Only the first two columns are
used; the punch carries no in/out flag. Sample: 5,005 punches, 247 IDs (6
digits, e.g. `202656`), Nov 26 – Dec 10, 2026; staff tap 2–4 times within
minutes; night shifts cross midnight.

**Duty schedule** (`.xlsx`, one sheet per department per half-month), as in
`Schedule_IT_2026-12-01_to_2026-12-15.xlsx`:
- Rows 1–3: hospital name, department ("IT SCHEDULE"), date range ("DEC 1 – DEC 15, 2026").
- A header row whose first cell is `STAFF`, weekday names across; the next row holds day-of-month numbers; a trailing `DO` column holds a count (ignored).
- One row per staff member: `LAST, FIRST` in column A, then a code per day.
- A `LEGEND:` block below: lines like `9-5 (9-5)`, `YAKAP (6-2)`, `6AM-6PM LIKOD (6-6)`, `Custom assignment (e.g. YAKAP)`, `Day Off (DO)`.

Codes **[owner]**: a shift code (`9-5`, `6-2`, `2-10`, `8-4`, `8-5`, `10-6`,
`12-8`, `6-6`), a custom assignment that maps to a shift (`YAKAP` = 6-2), `DO` day
off, `HO` holiday off, `ABSENT` absent. Also seen: `LEAVE`.

## Goals

1. **Settings** (on the existing Rates screen, saved like the rates):
   - Attendance cutoff **[owner: "depends on cut off"]**: start day for the 15th payday's window (default **26**, i.e. the 26th of the previous month to the 10th) and for the 30th payday's window (default **11**, i.e. the 11th to the 25th). The window ends the day before the other window starts.
   - Lateness grace minutes (default **0**) **[assumed]**.
   - Minimum overtime to offer for approval, in minutes (default **30**) **[assumed]**.
   - Duplicate-tap window, in minutes (default **10**) **[assumed]**.
2. **Shift codes** screen: code → start time, end time (end ≤ start means it ends next day), **break minutes** (unpaid) and **paid hours** **[owner]**, or a special meaning (`DAY_OFF`, `HOLIDAY_OFF`, `ABSENT`, `LEAVE_PAID`, `LEAVE_UNPAID`). Seeded (break minutes / paid hours): `9-5` 09:00–17:00 (0/8), `6-2` 06:00–14:00 (0/8), `2-10` 14:00–22:00 (0/8), `8-4` 08:00–16:00 (0/8), `8-5` 08:00–17:00 (**60/8**), `10-6` 22:00–06:00 (0/8), `12-8` 00:00–08:00 starting at 00:00 of the schedule date (0/8) **[assumed]**, `6-6` LIKOD 06:00–18:00 (**60/11**), `YAKAP` = 06:00–14:00 (0/8), `DO` day off, `HO` holiday off, `ABSENT`, `LEAVE` paid leave, `LWOP` unpaid leave (counts as absent). Breaks on the 8-hour shifts are **[assumed]** none; HR edits them on this screen. **Scheduled hours past 8** (e.g. the 3 h of a `6-6`) are **pre-approved overtime [owner]**, because the schedule assigned them; only time past the shift's end needs approval. A schedule import that meets an unknown code stops and asks HR to define it once, pre-filled from the file's legend (`NAME (a-b)`).
3. **Employee matching**: employees get an optional unique **Biometric ID**; when an employee's number equals a biometric ID, they are linked automatically **[owner]**. Each employee also gets **"Not covered by attendance"** (their payroll entry is never touched by Apply) and an optional **default shift** with working weekdays (e.g. `8-5` Mon–Fri) used on days no imported schedule covers **[owner]**. A biometric ID that is not an employee (consultant doctor, agency staff, student, resigned) can be marked **"Ignore this ID"**, remembered **[owner]**. Schedule rows match employees by name, `LAST, FIRST` compared case-, space- and accent-insensitively. Anything unmatched is shown in one list with a dropdown to link it to an employee; the link is saved (biometric ID on the employee, or a remembered schedule-name alias), so it is asked only once.
4. **Attendance page per cutoff**, three steps on one screen:
   1. **Upload**: one drop zone that accepts both file types, several schedule files at once (one per department). The app recognises each file by content. Re-importing the same file adds nothing twice; punches are unique by (biometric id, timestamp).
   2. **Review**: a grid with one row per employee per day in the window. The **"Needs attention" filter is on by default**, with counts on chips: Missing punch, No schedule, Unmatched, Worked on day off, Overtime to approve, Late. Columns: Employee, Date, Schedule (coloured like the Excel legend), Time in, Time out, Late, Undertime, Overtime (with Approve/Reject), Night hours, Status. Every cell is editable in place: time in, time out, schedule code, and an "absent" toggle. An edit is saved with who changed it and an optional note, and the row is marked "Edited". Bulk actions: "Approve selected overtime", "Mark selected absent".
   3. **Apply to payroll**: fills the matching **draft** pay period's entries. It is blocked while any Missing punch, No schedule or Unmatched item remains for a covered employee (the button says how many). It overwrites days absent, minutes late and the hours grid of each affected entry, after a confirmation that names how many entries change.
5. **Printable DTR** (daily time record) per employee per cutoff, A4, with schedule, in/out, late, undertime, approved OT, and signature lines.

## Rules

**Window → pay period**: the 15th payday's period (salary 1–15) takes attendance
from (previous month, start day 26) to (this month, the 10th). The 30th
payday's period (salary 16–end) takes the 11th–25th.

**Pairing (schedule-anchored) [owner]**. Punches are deduplicated per person:
a tap within the duplicate window of the previous kept tap is dropped. For a
scheduled shift S→E (E on the next day when E ≤ S):
- **Time in** = the earliest punch in [S − 4 h, E − 1 h].
- **Time out** = the latest punch in [time in + 1 h, E + 6 h], excluding punches that belong to the next scheduled shift's time-in window.
- A punch used by one shift is never reused by another. Punches used by no shift are listed per day as "Unused punches" (visible, not counted).
- Neither punch → **No punches**: treated as absent unless HR marks it otherwise; on a holiday it is flagged for HR instead of deducted **[assumed]**. One punch → **Missing punch** (time in or out shown blank for HR to fill).
- `DO` or `HO` day with punches → **Worked on day off**. HR picks the shift actually worked; that work then counts as rest day (DO) or holiday (HO) work and needs approval like overtime.

**Computed per day** (minutes; all from in/out clamped to the shift):
- Late = max(0, in − S − grace). Undertime = max(0, E − out). Both go into the payroll entry's **minutes late** (same deduction rate) **[assumed]**.
- Paid time = worked minutes inside the shift minus its break minutes, capped at the shift's paid hours. Of that, minutes past 8 h are **pre-approved overtime**.
- Extra overtime = out − E when ≥ the minimum; counted only if **approved [owner]**. Early arrival is never overtime **[assumed]**.
- Night hours = worked minutes between 22:00 and 06:00 inside [max(in, S), min(out, E)] → `ND`; approved overtime minutes between 22:00 and 06:00 → `ND_OT`.
- Day type is decided **per calendar date of each hour worked [assumed, DOLE reading]**: hours after midnight on a night shift take the next date's holiday status (Dec 24→25, Dec 31→Jan 1), combined with rest day when the schedule says `DO` and the person worked → the existing 8 day types.
- Regular hours on a holiday or rest day = worked minutes inside the shift (capped at 8 h) → `REGULAR` on that day type; ordinary days add nothing to `REGULAR` (already in salary).
- `ABSENT` or `LWOP` code, or **No punches** on a working day not cleared by HR → 1 day absent. `HO`, `DO`, `LEAVE` → 0.
- Absence before a holiday does not forfeit holiday pay in this version **[assumed]**.

**Apply to payroll** skips employees marked "Not covered by attendance" and writes per employee: `days_absent` = absent days;
`minutes_late` = late + undertime; `hours[DAYTYPE:KIND]` = summed hours (2
decimals) of REGULAR, OT, ND and ND_OT by day type. Other entry fields
(leave conversion, other earnings and deductions, skip loans) are untouched.
The entry is recomputed. A finalized period cannot be applied to.

## Non-goals

A live connection to the biometric device; building or editing schedules
inside the app (they still come from Excel); leave balances; per-department
user roles.

## Anti-goals

- Guessing silently: every punch the rules can't place is shown, never dropped.
- Paying unapproved overtime or day-off work.
- Losing HR's manual edits when a file is re-imported: imports add punches; a re-imported (corrected) schedule replaces earlier codes for the same person and date **[assumed]**, except days HR edited by hand, which keep HR's values. An attendance window normally spans two half-month schedule files per department; days neither covers fall back to the default shift, else show "No schedule".

## Approaches considered

1. **Built into the payroll app (chosen [owner: "make easy to use"])**: one
   login and one screen to review, approve and apply, reusing the existing
   payroll calculation.
2. A separate converter producing a summary spreadsheet to import: quicker,
   but two tools, no approval screen, and corrections made in Excel.
3. A live device connection: no file exports, but tied to the device model and
   the hospital network. Later add-on.

## Constraints

Same stack and rules as the payroll system: plain PHP 8.3, no framework,
Composer only for `brick/math` and PHPUnit, so the `.xlsx` is read with PHP's
built-in `ZipArchive` + `SimpleXML` (shared strings, inline strings, merged
cells), with no spreadsheet library **[assumed]**. MySQL 8 and SQLite, prepared
statements, CSRF, escaping, strict types, no floats for money (minutes are
integers; hours are decimals), finalized payroll locked. File uploads limited
to 10 MB, only `.dat`/`.txt` and `.xlsx`.

## Left to the builder

Table design, exact screen styling (follow the mockup canvas look), pagination
of the review grid, and the wording of statuses.
