<?php
declare(strict_types=1);

namespace Payroll\Service;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Payroll\Calc\Money;
use Payroll\Calc\PayDates;
use Payroll\Calc\PayInputs;
use Payroll\Calc\PayslipCalculator;
use Payroll\Calc\PayslipResult;
use Payroll\Calc\RateSettings;
use Payroll\Calc\ThirteenthMonth;
use Payroll\Exceptions\NegativeNetPay;
use Payroll\Exceptions\PeriodLocked;
use Payroll\Exceptions\ThirteenthMonthPending;
use Payroll\Repo\AllowanceRepo;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\HolidayRepo;
use Payroll\Repo\LoanRepo;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Repo\SettingsRepo;
use Payroll\Repo\ThirteenthRepo;
use Throwable;

/** Wires the pure payslip calculator to stored pay periods and entries. */
final class PayrollService
{
    private PayPeriodRepo $periods;
    private PayrollEntryRepo $entries;
    private EmployeeRepo $employees;
    private AllowanceRepo $allowances;
    private LoanRepo $loans;
    private HolidayRepo $holidays;
    private SettingsRepo $settings;
    private ThirteenthRepo $thirteenth;
    /** @var (callable(int,int):?string)|null */
    private $thirteenthExcessFor;

    /**
     * @param (callable(int $periodId, int $employeeId): ?string)|null $thirteenthExcessFor
     *        the 13th-month taxable excess for an entry: taxed in that cutoff, never paid again
     */
    public function __construct(private readonly PDO $pdo, ?callable $thirteenthExcessFor = null)
    {
        $this->periods = new PayPeriodRepo($pdo);
        $this->entries = new PayrollEntryRepo($pdo);
        $this->employees = new EmployeeRepo($pdo);
        $this->allowances = new AllowanceRepo($pdo);
        $this->loans = new LoanRepo($pdo);
        $this->holidays = new HolidayRepo($pdo);
        $this->settings = new SettingsRepo($pdo);
        $this->thirteenth = new ThirteenthRepo($pdo);
        $this->thirteenthExcessFor = $thirteenthExcessFor;
    }

    /**
     * The production service: a FINALIZED 13th-month run's taxable excess is added to
     * the December 16–31 entry's taxable income for withholding only (it was already paid
     * on the 13th-month slip, so it is not part of gross or net pay).
     */
    public static function withThirteenthMonth(PDO $pdo): self
    {
        $periods = new PayPeriodRepo($pdo);
        $runs = new ThirteenthRepo($pdo);

        return new self($pdo, static function (int $periodId, int $employeeId) use ($periods, $runs): ?string {
            $p = $periods->find($periodId);
            if ($p === null || substr((string) $p['start_date'], 5) !== '12-16') {
                return null;
            }

            return $runs->finalizedExcess((int) substr((string) $p['start_date'], 0, 4), $employeeId);
        });
    }

    /**
     * Creates a draft period starting on the 1st or 16th, with a zero-input entry
     * for every active employee hired on or before the period end (or with no hire date).
     *
     * @throws InvalidArgumentException bad start day or a period with this start exists
     */
    public function createPeriod(DateTimeImmutable $start): int
    {
        $start = $start->setTime(0, 0);
        $end = PayDates::periodEnd($start);
        $payDate = $this->payDate($start, $end);
        if ($this->periods->findByStart($start->format('Y-m-d')) !== null) {
            throw new InvalidArgumentException('A pay period starting ' . $start->format('Y-m-d') . ' already exists');
        }

        return $this->transaction(function () use ($start, $end, $payDate): int {
            $id = $this->periods->create($start->format('Y-m-d'), $end->format('Y-m-d'), $payDate);
            foreach ($this->employees->active() as $e) {
                $hired = trim((string) ($e['date_hired'] ?? ''));
                if ($hired !== '' && $hired > $end->format('Y-m-d')) {
                    continue;
                }
                $this->entries->create($id, (int) $e['id']);
            }

            return $id;
        });
    }

    /**
     * Adds an active employee who is not yet in a draft period: a zero-input entry, computed.
     *
     * @throws PeriodLocked
     * @throws InvalidArgumentException no such active employee, or already in the period
     */
    public function addEmployee(int $periodId, int $employeeId): int
    {
        return $this->transaction(function () use ($periodId, $employeeId): int {
            $period = $this->draftPeriod($periodId);
            $emp = $this->employees->find($employeeId);
            if ($emp === null || !(bool) $emp['active']) {
                throw new InvalidArgumentException("Employee $employeeId is not an active employee");
            }
            foreach ($this->entries->forPeriod($periodId) as $e) {
                if ((int) $e['employee_id'] === $employeeId) {
                    throw new InvalidArgumentException("Employee $employeeId is already in pay period $periodId");
                }
            }
            $entryId = $this->entries->create($periodId, $employeeId);
            $this->compute($this->entries->find($entryId), $period, $this->settings->rates());

            return $entryId;
        });
    }

    /**
     * Removes an entry (and any loan deductions) from a draft period.
     *
     * @throws PeriodLocked
     */
    public function removeEntry(int $entryId): void
    {
        $this->transaction(function () use ($entryId): void {
            $entry = $this->entries->find($entryId) ?? throw new InvalidArgumentException("No payroll entry $entryId");
            $this->draftPeriod((int) $entry['pay_period_id']);
            $this->entries->delete($entryId);
        });
    }

    /**
     * Deletes a draft period with its entries.
     *
     * @throws PeriodLocked
     */
    public function deletePeriod(int $periodId): void
    {
        $this->transaction(function () use ($periodId): void {
            $this->draftPeriod($periodId);
            $this->periods->delete($periodId);
        });
    }

    /**
     * Saves a draft entry's inputs and recomputes it in one transaction: if either step
     * fails (e.g. the period was finalized meanwhile) nothing is changed.
     *
     * @throws PeriodLocked
     */
    public function saveEntry(int $entryId, array $inputs): PayslipResult
    {
        return $this->transaction(function () use ($entryId, $inputs): PayslipResult {
            $this->entries->update($entryId, $inputs);

            return $this->computeEntry($entryId);
        });
    }

    /** @throws PeriodLocked */
    public function computeEntry(int $entryId): PayslipResult
    {
        $entry = $this->entries->find($entryId) ?? throw new InvalidArgumentException("No payroll entry $entryId");
        $period = $this->draftPeriod((int) $entry['pay_period_id']);

        return $this->compute($entry, $period, $this->settings->rates());
    }

    /** Recomputes the pay date with current holidays and every entry with current rates. */
    public function computePeriod(int $periodId): void
    {
        $this->transaction(function () use ($periodId): void {
            $this->recomputeAll($periodId);
        });
    }

    /**
     * Recomputes and locks the period. Writes loan deductions and reduces balances.
     *
     * @throws NegativeNetPay nothing is changed
     * @throws PeriodLocked
     */
    public function finalizePeriod(int $periodId, int $userId): void
    {
        $this->transaction(function () use ($periodId, $userId): void {
            // Claim first: a second, concurrent finalize fails here before any loan write.
            $this->periods->claimForFinalize($periodId);
            $this->assertNoPendingThirteenth($this->periods->find($periodId));
            $results = $this->recomputeAll($periodId);

            $negative = [];
            foreach ($results as $r) {
                if ($r['result']->netPay->isNegative()) {
                    $negative[] = $r['name'];
                }
            }
            if ($negative !== []) {
                throw new NegativeNetPay($negative);
            }

            foreach ($results as $entryId => $r) {
                foreach ($r['result']->loanLines as $loanId => $amount) {
                    if (!$amount->isPositive()) {
                        continue;
                    }
                    $this->entries->addLoanDeduction($entryId, (int) $loanId, (string) $amount);
                    $this->loans->reduceBalance((int) $loanId, $amount);
                }
            }

            $this->periods->markFinalized($periodId, $userId, (string) $this->periods->find($periodId)['pay_date']);
        });
    }

    /**
     * Creates (or, while draft, recomputes) the 13th-month run for $year. Release date =
     * pay date of the December 1–15 cutoff. Lines for every employee with an entry in a
     * period starting that year.
     *
     * @throws PeriodLocked the year's run is already finalized
     */
    public function createThirteenthRun(int $year): int
    {
        return $this->transaction(function () use ($year): int {
            $release = $this->thirteenthReleaseDate($year);
            $run = $this->thirteenth->findByYear($year);
            if ($run === null) {
                $id = $this->thirteenth->create($year, $release);
            } else {
                $id = (int) $run['id'];
                $this->thirteenth->updateReleaseDate($id, $release);
            }
            $this->thirteenth->replaceLines($id, $this->thirteenthLines($year));

            return $id;
        });
    }

    /**
     * Recomputes and locks a 13th-month run.
     *
     * @throws PeriodLocked already finalized
     */
    public function finalizeThirteenthRun(int $runId, int $userId): void
    {
        $this->transaction(function () use ($runId, $userId): void {
            $run = $this->thirteenth->find($runId) ?? throw new InvalidArgumentException("No 13th-month run $runId");
            $this->thirteenth->claimForFinalize($runId);
            $year = (int) $run['year'];
            $this->thirteenth->updateReleaseDate($runId, $this->thirteenthReleaseDate($year));
            $this->thirteenth->replaceLines($runId, $this->thirteenthLines($year));
            $this->thirteenth->markFinalized($runId, $userId);
        });
    }

    private function thirteenthReleaseDate(int $year): string
    {
        return $this->payDate(new DateTimeImmutable(sprintf('%04d-12-01', $year)), new DateTimeImmutable(sprintf('%04d-12-15', $year)));
    }

    /**
     * Basic earned (basic − absence − late) from finalized entries' snapshots, plus
     * monthly / 2 for each of the year's 24 cutoffs whose pay period is not finalized and
     * that starts on/after max(Jan 1, hire date). Cutoffs before the employee's first entry
     * in the app still count (the go-live year: work before go-live was paid outside it).
     * A cutoff in a finalized period the employee had no entry in is never projected
     * (e.g. after deactivation). An inactive employee is projected only for cutoffs in
     * which they still have a (draft) entry.
     *
     * @return list<array{employee_id:int, basic_earned:string, projected:string, amount:string, taxable_excess:string}>
     */
    private function thirteenthLines(int $year): array
    {
        $byEmployee = [];
        foreach ($this->entries->forYear($year) as $row) {
            $byEmployee[(int) $row['employee_id']][] = $row;
        }
        $cutoffs = [];
        for ($m = 1; $m <= 12; $m++) {
            $cutoffs[] = sprintf('%04d-%02d-01', $year, $m);
            $cutoffs[] = sprintf('%04d-%02d-16', $year, $m);
        }
        $rates = $this->settings->rates();
        $finalizedPeriods = $this->periods->finalizedStarts($year);

        $lines = [];
        foreach ($byEmployee as $employeeId => $rows) {
            $emp = $this->employees->find($employeeId) ?? throw new InvalidArgumentException("No employee $employeeId");
            $earned = BigDecimal::zero();
            $entryStarts = [];
            foreach ($rows as $row) {
                $start = (string) $row['start_date'];
                $entryStarts[$start] = true;
                if ($row['status'] !== PayPeriodRepo::FINALIZED) {
                    continue;
                }
                if ($row['result'] === null) {
                    continue;
                }
                $slip = PayslipResult::fromArray(json_decode((string) $row['result'], true, 512, JSON_THROW_ON_ERROR)['payslip']);
                $earned = $earned->plus($slip->basicPay)->minus($slip->absenceDeduction)->minus($slip->lateDeduction);
            }

            $hired = trim((string) ($emp['date_hired'] ?? ''));
            $active = (bool) $emp['active'];
            $count = 0;
            foreach ($cutoffs as $c) {
                if (!isset($finalizedPeriods[$c]) && ($hired === '' || $c >= $hired)
                    && ($active || isset($entryStarts[$c]))) {
                    $count++;
                }
            }
            $half = Money::round(BigDecimal::of((string) $emp['monthly_salary'])->dividedBy(2, 10, RoundingMode::HALF_UP));
            $projected = $half->multipliedBy($count);
            $r = ThirteenthMonth::compute($rates, $earned->plus($projected));

            $lines[] = [
                'employee_id' => $employeeId,
                'basic_earned' => (string) Money::round($earned),
                'projected' => (string) Money::round($projected),
                'amount' => (string) $r['amount'],
                'taxable_excess' => (string) $r['taxableExcess'],
            ];
        }

        return $lines;
    }

    /** @throws ThirteenthMonthPending finalizing a Dec 16 cutoff while that year has no finalized run */
    private function assertNoPendingThirteenth(?array $period): void
    {
        $start = (string) ($period['start_date'] ?? '');
        if (substr($start, 5) !== '12-16') {
            return;
        }
        $year = (int) substr($start, 0, 4);
        $run = $this->thirteenth->findByYear($year);
        if ($run === null || $run['status'] !== ThirteenthRepo::FINALIZED) {
            throw ThirteenthMonthPending::forYear($year);
        }
    }

    /**
     * Refreshes the pay date and recomputes every entry (caller holds the transaction).
     *
     * @return array<int, array{name:string, result:PayslipResult}> keyed by entry id
     */
    private function recomputeAll(int $periodId): array
    {
        $period = $this->draftPeriod($periodId);
        $payDate = $this->payDate(new DateTimeImmutable($period['start_date']), new DateTimeImmutable($period['end_date']));
        $this->periods->update($periodId, ['pay_date' => $payDate]);
        $period['pay_date'] = $payDate;

        $rates = $this->settings->rates();
        $out = [];
        foreach ($this->entries->forPeriod($periodId) as $entry) {
            $out[(int) $entry['id']] = [
                'name' => self::employeeName($entry),
                'result' => $this->compute($entry, $period, $rates),
            ];
        }

        return $out;
    }

    private function compute(array $entry, array $period, RateSettings $rates): PayslipResult
    {
        $entryId = (int) $entry['id'];
        $employeeId = (int) $entry['employee_id'];
        $periodId = (int) $period['id'];
        $start = new DateTimeImmutable($period['start_date']);
        $emp = $this->employees->find($employeeId) ?? throw new InvalidArgumentException("No employee $employeeId");

        $allowances = array_map(static fn (array $a): array => [
            'name' => (string) $a['name'],
            'amount' => (string) $a['amount_per_cutoff'],
            'taxable' => (bool) $a['taxable'],
            'monthlyCap' => $a['monthly_exempt_cap'] === null ? null : (string) $a['monthly_exempt_cap'],
        ], $this->allowances->forEmployee($employeeId));

        $loans = [];
        if (!(bool) $entry['skip_loans']) {
            foreach ($this->loans->openOn($employeeId, $start) as $l) {
                $loans[] = [
                    'loanId' => (int) $l['id'],
                    'label' => LoanRepo::KINDS[$l['kind']] ?? (string) $l['kind'],
                    'amortization' => (string) $l['amortization_per_cutoff'],
                    'balance' => (string) $l['balance'],
                ];
            }
        }

        $thirteenthExcess = '0';
        if ($this->thirteenthExcessFor !== null) {
            $extra = ($this->thirteenthExcessFor)($periodId, $employeeId);
            if ($extra !== null && $extra !== '') {
                $thirteenthExcess = $extra;
            }
        }

        $hours = array_map('strval', json_decode((string) $entry['hours'], true, 512, JSON_THROW_ON_ERROR) ?: []);

        $result = PayslipCalculator::compute(new PayInputs(
            monthlySalary: BigDecimal::of((string) $emp['monthly_salary']),
            cutoff: (int) $start->format('j') === 1 ? 1 : 2,
            rates: $rates,
            minimumWageEarner: (bool) $emp['minimum_wage_earner'],
            daysAbsent: (string) $entry['days_absent'],
            minutesLate: (int) $entry['minutes_late'],
            hours: $hours,
            allowances: $allowances,
            leaveDays: (string) $entry['leave_days'],
            leaveDaysAlreadyThisYear: $this->entries->finalizedLeaveDays($employeeId, (int) $start->format('Y'), $entryId),
            loans: $loans,
            otherTaxableEarnings: (string) $entry['other_taxable_earnings'],
            otherDeductions: (string) $entry['other_deductions'],
            thirteenthTaxableExcess: $thirteenthExcess,
        ));

        $loanInfo = [];
        foreach ($loans as $l) {
            $loanInfo[$l['loanId']] = ['label' => $l['label'], 'balance' => $l['balance']];
        }
        $snapshot = [
            'payslip' => $result->toArray(),
            'rates' => $rates->toArray(),
            'employee' => [
                'employee_no' => (string) $emp['employee_no'],
                'name' => self::employeeName($emp),
                'position' => (string) $emp['position'],
                'department' => (string) $emp['department'],
                'monthly_salary' => (string) $emp['monthly_salary'],
            ],
            'period' => [
                'start' => (string) $period['start_date'],
                'end' => (string) $period['end_date'],
                'pay_date' => (string) $period['pay_date'],
            ],
            // Loan label and balance before this cutoff's deduction, keyed by loan id.
            'loans' => $loanInfo,
        ];
        $this->entries->saveResult($entryId, json_encode($snapshot, JSON_THROW_ON_ERROR), (string) $result->netPay);

        return $result;
    }

    /** @throws PeriodLocked */
    private function draftPeriod(int $periodId): array
    {
        $period = $this->periods->find($periodId) ?? throw new InvalidArgumentException("No pay period $periodId");
        if ($period['status'] === PayPeriodRepo::FINALIZED) {
            throw PeriodLocked::period($periodId);
        }

        return $period;
    }

    private function payDate(DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        return PayDates::payDate($start, $this->holidays->datesBetween($start, $end))->format('Y-m-d');
    }

    private static function employeeName(array $row): string
    {
        return trim($row['last_name'] . ', ' . $row['first_name'], ', ');
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $out = $fn();
            $this->pdo->commit();

            return $out;
        } catch (Throwable $t) {
            $this->pdo->rollBack();
            throw $t;
        }
    }
}
