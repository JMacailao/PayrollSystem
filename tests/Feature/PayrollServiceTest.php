<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use InvalidArgumentException;
use Payroll\Exceptions\NegativeNetPay;
use Payroll\Exceptions\PeriodLocked;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\HolidayRepo;
use Payroll\Repo\LoanRepo;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Repo\SettingsRepo;
use Payroll\Service\PayrollService;
use Payroll\Tests\AppTestCase;

final class PayrollServiceTest extends AppTestCase
{
    private PayrollService $svc;
    private PayPeriodRepo $periods;
    private PayrollEntryRepo $entries;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createUser();
        $this->userId = (int) $this->pdo->query('SELECT id FROM users')->fetchColumn();
        $this->svc = new PayrollService($this->pdo);
        $this->periods = new PayPeriodRepo($this->pdo);
        $this->entries = new PayrollEntryRepo($this->pdo);
    }

    private function employee(string $no = 'E-001', string $last = 'Cruz', string $salary = '30000', bool $active = true): int
    {
        return (new EmployeeRepo($this->pdo))->create([
            'employee_no' => $no, 'last_name' => $last, 'first_name' => 'Ana', 'position' => 'Nurse',
            'department' => 'ER', 'tin' => '', 'sss_no' => '', 'philhealth_no' => '', 'pagibig_no' => '',
            'monthly_salary' => $salary, 'minimum_wage_earner' => 0, 'date_hired' => '2024-01-15',
            'active' => $active ? 1 : 0,
        ]);
    }

    private function entryId(int $periodId, int $employeeId): int
    {
        $s = $this->pdo->prepare('SELECT id FROM payroll_entries WHERE pay_period_id = ? AND employee_id = ?');
        $s->execute([$periodId, $employeeId]);

        return (int) $s->fetchColumn();
    }

    private function snapshot(int $entryId): array
    {
        return json_decode((string) $this->entries->find($entryId)['result'], true, 512, JSON_THROW_ON_ERROR);
    }

    private function loan(int $emp, string $principal, string $amort): int
    {
        return (new LoanRepo($this->pdo))->create([
            'employee_id' => $emp, 'kind' => 'SSS_SALARY', 'principal' => $principal,
            'amortization_per_cutoff' => $amort, 'start_date' => '2026-01-01',
        ]);
    }

    public function test_create_period_sets_dates_and_entries_for_active_employees_only(): void
    {
        $active = $this->employee('E-001');
        $inactive = $this->employee('E-002', 'Reyes', '20000', false);
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-16'));

        $p = $this->periods->find($id);
        $this->assertSame('2026-12-16', $p['start_date']);
        $this->assertSame('2026-12-31', $p['end_date']);
        $this->assertSame('2026-12-30', $p['pay_date']);
        $this->assertSame('draft', $p['status']);
        $this->assertNotSame(0, $this->entryId($id, $active));
        $this->assertSame(0, $this->entryId($id, $inactive));
        $this->assertCount(1, $this->entries->forPeriod($id));
    }

    public function test_create_period_rejects_bad_start_and_duplicates(): void
    {
        $this->svc->createPeriod(new DateTimeImmutable('2026-12-16'));
        try {
            $this->svc->createPeriod(new DateTimeImmutable('2026-12-16'));
            $this->fail('duplicate start accepted');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(InvalidArgumentException::class);
        $this->svc->createPeriod(new DateTimeImmutable('2026-12-10'));
    }

    public function test_compute_period_recomputes_pay_date_with_current_holidays(): void
    {
        $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-16'));
        (new HolidayRepo($this->pdo))->create(['date' => '2026-12-30', 'name' => 'Rizal Day', 'type' => 'regular']);
        $this->svc->computePeriod($id);
        $this->assertSame('2026-12-29', $this->periods->find($id)['pay_date']);
    }

    public function test_compute_stores_worked_example_net_and_snapshot(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $r = $this->svc->computeEntry($entry);
        $this->assertSame('13271.30', (string) $r->netPay);

        $row = $this->entries->find($entry);
        $this->assertTrue(BigDecimal::of((string) $row['net_pay'])->isEqualTo('13271.30'));
        $res = $this->snapshot($entry);
        $this->assertSame('13271.30', $res['payslip']['netPay']);
        $this->assertSame('2.00', $res['rates']['dayRates']['REGULAR_HOLIDAY']['rate']);
        $this->assertSame('E-001', $res['employee']['employee_no']);
        $this->assertStringContainsString('Cruz', $res['employee']['name']);
        $this->assertSame('Nurse', $res['employee']['position']);
        $this->assertSame('ER', $res['employee']['department']);
        $this->assertSame('2026-12-01', $res['period']['start']);
        $this->assertSame('2026-12-15', $res['period']['end']);
        $this->assertSame('2026-12-15', $res['period']['pay_date']);
    }

    public function test_compute_uses_current_saved_rates(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $base = $this->svc->computeEntry($entry);

        $settings = new SettingsRepo($this->pdo);
        $settings->saveRates($settings->rates()->with(['dayRates.REGULAR_HOLIDAY.rate' => '2.50']), $this->userId);
        $this->entries->update($entry, ['hours' => ['REGULAR_HOLIDAY:REGULAR' => '8']]);
        $r = $this->svc->computeEntry($entry);

        $this->assertSame('2068.97', (string) $r->premiumsTotal);
        $this->assertSame('2068.97', (string) $r->grossTaxable->minus($base->grossTaxable));
        $this->assertSame('2.50', $this->snapshot($entry)['rates']['dayRates']['REGULAR_HOLIDAY']['rate']);
    }

    public function test_finalized_result_unchanged_by_later_rate_changes(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $this->entries->update($entry, ['hours' => ['REGULAR_HOLIDAY:REGULAR' => '8']]);
        $this->svc->finalizePeriod($id, $this->userId);
        $before = $this->entries->find($entry)['result'];

        $p = $this->periods->find($id);
        $this->assertSame('finalized', $p['status']);
        $this->assertNotNull($p['finalized_at']);
        $this->assertSame($this->userId, (int) $p['finalized_by']);

        $settings = new SettingsRepo($this->pdo);
        $settings->saveRates($settings->rates()->with(['dayRates.REGULAR_HOLIDAY.rate' => '2.50']), $this->userId);
        $this->assertSame($before, $this->entries->find($entry)['result']);

        try {
            $this->svc->computeEntry($entry);
            $this->fail('computeEntry on finalized period');
        } catch (PeriodLocked) {
        }
        $this->expectException(PeriodLocked::class);
        $this->svc->computePeriod($id);
    }

    public function test_loan_capped_at_balance_and_closed_after_finalize(): void
    {
        $emp = $this->employee();
        $loan = $this->loan($emp, '700', '1000');
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $r = $this->svc->computeEntry($entry);
        $this->assertSame('700.00', (string) $r->loanLines[$loan]);
        $this->assertSame('12571.30', (string) $r->netPay);

        $this->svc->finalizePeriod($id, $this->userId);
        $l = (new LoanRepo($this->pdo))->find($loan);
        $this->assertTrue(BigDecimal::of((string) $l['balance'])->isZero());
        $this->assertNotNull($l['closed_at']);
        $ded = $this->pdo->query('SELECT * FROM loan_deductions')->fetchAll();
        $this->assertCount(1, $ded);
        $this->assertSame($entry, (int) $ded[0]['payroll_entry_id']);
        $this->assertSame($loan, (int) $ded[0]['loan_id']);
        $this->assertTrue(BigDecimal::of((string) $ded[0]['amount'])->isEqualTo('700'));
    }

    public function test_negative_net_blocks_finalize(): void
    {
        $emp = $this->employee('E-001', 'Cruz');
        $this->employee('E-002', 'Reyes');
        $loan = $this->loan($emp, '5000', '1000');
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $this->entries->update($this->entryId($id, $emp), ['other_deductions' => '20000']);

        try {
            $this->svc->finalizePeriod($id, $this->userId);
            $this->fail('NegativeNetPay not thrown');
        } catch (NegativeNetPay $e) {
            $this->assertCount(1, $e->getEmployeeNames());
            $this->assertStringContainsString('Cruz', $e->getEmployeeNames()[0]);
            $this->assertStringContainsString('Cruz', $e->getMessage());
            $this->assertStringNotContainsString('Reyes', $e->getMessage());
        }
        $this->assertSame('draft', $this->periods->find($id)['status']);
        $this->assertTrue(BigDecimal::of((string) (new LoanRepo($this->pdo))->find($loan)['balance'])->isEqualTo('5000'));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM loan_deductions')->fetchColumn());
    }

    public function test_skip_loans_deducts_nothing(): void
    {
        $emp = $this->employee();
        $loan = $this->loan($emp, '5000', '1000');
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $this->entries->update($entry, ['skip_loans' => true]);
        $r = $this->svc->computeEntry($entry);
        $this->assertSame([], $r->loanLines);
        $this->assertSame('13271.30', (string) $r->netPay);

        $this->svc->finalizePeriod($id, $this->userId);
        $this->assertTrue(BigDecimal::of((string) (new LoanRepo($this->pdo))->find($loan)['balance'])->isEqualTo('5000'));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM loan_deductions')->fetchColumn());
    }

    public function test_writes_after_finalize_throw_period_locked(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $this->svc->finalizePeriod($id, $this->userId);

        foreach ([
            fn () => $this->entries->update($entry, ['days_absent' => '1']),
            fn () => $this->periods->update($id, ['pay_date' => '2026-12-14']),
            fn () => $this->periods->delete($id),
            fn () => $this->periods->markFinalized($id, $this->userId, '2026-12-15'),
            fn () => $this->svc->finalizePeriod($id, $this->userId),
        ] as $i => $write) {
            try {
                $write();
                $this->fail("write #$i allowed on finalized period");
            } catch (PeriodLocked) {
            }
        }
        $this->assertSame('finalized', $this->periods->find($id)['status']);
    }

    public function test_draft_period_can_be_updated_and_deleted(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $this->entries->update($entry, ['days_absent' => '1.5', 'minutes_late' => 30, 'leave_days' => '2']);
        $row = $this->entries->find($entry);
        $this->assertTrue(BigDecimal::of((string) $row['days_absent'])->isEqualTo('1.5'));
        $this->assertSame(30, (int) $row['minutes_late']);
        $this->periods->delete($id);
        $this->assertNull($this->periods->find($id));
        $this->assertNull($this->entries->find($entry));
    }

    public function test_leave_days_already_converted_this_year_come_from_finalized_entries(): void
    {
        $emp = $this->employee();
        $first = $this->svc->createPeriod(new DateTimeImmutable('2026-11-16'));
        $this->entries->update($this->entryId($first, $emp), ['leave_days' => '9']);
        $this->svc->finalizePeriod($first, $this->userId);

        // A draft period's leave days do not count.
        $draft = $this->svc->createPeriod(new DateTimeImmutable('2026-11-01'));
        $this->entries->update($this->entryId($draft, $emp), ['leave_days' => '5']);

        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $this->entries->update($entry, ['leave_days' => '3']);
        $r = $this->svc->computeEntry($entry);
        $this->assertSame('1379.31', (string) $r->leaveExempt);
        $this->assertSame('2758.62', (string) $r->leaveTaxable);
    }

    public function test_extra_taxable_hook_and_active_allowances(): void
    {
        $emp = $this->employee();
        $this->pdo->prepare('INSERT INTO employee_allowances (employee_id, allowance_type_id, amount_per_cutoff, active)
            SELECT ?, id, ?, ? FROM allowance_types WHERE name = ?')->execute([$emp, '1500', 1, 'Rice subsidy']);
        $this->pdo->prepare('INSERT INTO employee_allowances (employee_id, allowance_type_id, amount_per_cutoff, active)
            SELECT ?, id, ?, ? FROM allowance_types WHERE name = ?')->execute([$emp, '999', 0, 'Hazard pay']);

        $svc = new PayrollService($this->pdo, fn (int $periodId, int $employeeId): ?string => $employeeId === $emp ? '30000' : null);
        $id = $svc->createPeriod(new DateTimeImmutable('2026-12-16'));
        $entry = $this->entryId($id, $emp);
        $this->entries->update($entry, ['other_taxable_earnings' => '100']);
        $r = $svc->computeEntry($entry);

        $this->assertSame('100.00', (string) $r->otherTaxableEarnings);
        $this->assertSame('30000.00', (string) $r->thirteenthTaxableExcess);
        $this->assertSame(['Rice subsidy'], array_keys($r->allowanceLines));
        $this->assertSame('1000.00', (string) $r->allowancesExempt);
        $this->assertSame('500.00', (string) $r->allowancesTaxable);
    }

    public function test_concurrent_finalize_cannot_double_reduce_loans(): void
    {
        $emp = $this->employee();
        $loan = $this->loan($emp, '5000', '1000');
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));

        // Another request has already claimed (or finished) finalizing this period.
        foreach (['finalizing', 'finalized'] as $status) {
            $this->pdo->prepare('UPDATE pay_periods SET status = ? WHERE id = ?')->execute([$status, $id]);
            try {
                $this->svc->finalizePeriod($id, $this->userId);
                $this->fail("second finalize proceeded while status = $status");
            } catch (PeriodLocked) {
            }
            $this->assertSame($status, $this->periods->find($id)['status']);
            $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM loan_deductions')->fetchColumn());
            $this->assertTrue(BigDecimal::of((string) (new LoanRepo($this->pdo))->find($loan)['balance'])->isEqualTo('5000'));
        }
    }

    public function test_claim_and_mark_finalized_are_conditional_updates(): void
    {
        $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        // Status flipped by another connection after any earlier SELECT: only the UPDATE's row count can tell.
        $this->pdo->prepare('UPDATE pay_periods SET status = ? WHERE id = ?')->execute(['finalized', $id]);
        foreach ([
            fn () => $this->periods->claimForFinalize($id),
            fn () => $this->periods->markFinalized($id, $this->userId, '2026-12-15'),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("call #$i did not throw");
            } catch (PeriodLocked) {
            }
        }
        $this->assertNull($this->periods->find($id)['finalized_at']);
    }

    public function test_entry_update_is_conditional_on_a_draft_period(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);
        $this->entries->update($entry, ['days_absent' => '1']);

        // A concurrent finalize claimed the period after this request's earlier SELECTs:
        // only a conditional UPDATE can see it.
        foreach (['finalizing', 'finalized'] as $status) {
            $this->pdo->prepare('UPDATE pay_periods SET status = ? WHERE id = ?')->execute([$status, $id]);
            try {
                $this->entries->update($entry, ['days_absent' => '3', 'minutes_late' => 15]);
                $this->fail("entry inputs rewritten while period is $status");
            } catch (PeriodLocked) {
            }
            $row = $this->entries->find($entry);
            $this->assertTrue(BigDecimal::of((string) $row['days_absent'])->isEqualTo('1'), $status);
            $this->assertSame(0, (int) $row['minutes_late'], $status);
        }

        // Back to draft: saving identical values is not mistaken for a locked period.
        $this->pdo->prepare('UPDATE pay_periods SET status = ? WHERE id = ?')->execute(['draft', $id]);
        $this->entries->update($entry, ['days_absent' => '1']);
        $this->entries->update($entry, ['days_absent' => '1']);
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Repo/PayrollEntryRepo.php');
        $this->assertMatchesRegularExpression("/UPDATE payroll_entries SET ' \\. implode.*pay_period_id IN \\(SELECT id FROM pay_periods WHERE id = \\? AND status = \\?\\)/s", $src);
    }

    public function test_save_entry_updates_and_computes_in_one_transaction(): void
    {
        $emp = $this->employee();
        $id = $this->svc->createPeriod(new DateTimeImmutable('2026-12-01'));
        $entry = $this->entryId($id, $emp);

        $r = $this->svc->saveEntry($entry, ['days_absent' => '1']);
        $this->assertSame('1379.31', (string) $r->absenceDeduction);
        $this->assertSame('1379.31', $this->snapshot($entry)['payslip']['absenceDeduction']);

        // The compute fails (bad salary): the input update is rolled back with it.
        $this->pdo->prepare('UPDATE employees SET monthly_salary = 0 WHERE id = ?')->execute([$emp]);
        try {
            $this->svc->saveEntry($entry, ['days_absent' => '4']);
            $this->fail('compute with zero salary succeeded');
        } catch (InvalidArgumentException) {
        }
        $this->assertTrue(BigDecimal::of((string) $this->entries->find($entry)['days_absent'])->isEqualTo('1'));
        $this->assertFalse($this->pdo->inTransaction());

        $this->pdo->prepare('UPDATE pay_periods SET status = ? WHERE id = ?')->execute(['finalizing', $id]);
        $this->expectException(PeriodLocked::class);
        $this->svc->saveEntry($entry, ['days_absent' => '2']);
    }
}
