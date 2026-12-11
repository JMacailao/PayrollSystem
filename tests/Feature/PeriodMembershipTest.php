<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use DateTimeImmutable;
use Payroll\Exceptions\PeriodLocked;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\LoanRepo;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Service\PayrollService;
use Payroll\Tests\AppTestCase;

/** C3: a clerk can fix the membership of a draft pay period. */
final class PeriodMembershipTest extends AppTestCase
{
    private function employee(string $no, string $last, ?string $hired = '2024-01-15', bool $active = true): int
    {
        return (new EmployeeRepo($this->pdo))->create([
            'employee_no' => $no, 'last_name' => $last, 'first_name' => 'Ana', 'position' => 'Nurse',
            'department' => 'ER', 'tin' => '', 'sss_no' => '', 'philhealth_no' => '', 'pagibig_no' => '',
            'monthly_salary' => '30000', 'minimum_wage_earner' => 0, 'date_hired' => $hired, 'active' => $active ? 1 : 0,
        ]);
    }

    private function period(string $start = '2026-03-01'): int
    {
        return (new PayrollService($this->pdo))->createPeriod(new DateTimeImmutable($start));
    }

    private function entryOf(int $periodId, int $employeeId): ?int
    {
        $s = $this->pdo->prepare('SELECT id FROM payroll_entries WHERE pay_period_id = ? AND employee_id = ?');
        $s->execute([$periodId, $employeeId]);
        $id = $s->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    private function finalize(int $periodId): void
    {
        $this->assertSame(302, $this->post("/payroll/$periodId/finalize")->status);
    }

    public function test_create_period_skips_employees_hired_after_period_end(): void
    {
        $old = $this->employee('E-001', 'Cruz');
        $midPeriod = $this->employee('E-002', 'Reyes', '2026-03-15');
        $endDay = $this->employee('E-003', 'Santos', '2026-03-31');
        $later = $this->employee('E-004', 'Lim', '2026-04-01');
        $noDate = $this->employee('E-005', 'Tan', null);
        $pid = $this->period('2026-03-16');

        $this->assertNotNull($this->entryOf($pid, $old));
        $this->assertNotNull($this->entryOf($pid, $midPeriod));
        $this->assertNotNull($this->entryOf($pid, $endDay));
        $this->assertNull($this->entryOf($pid, $later));
        $this->assertNotNull($this->entryOf($pid, $noDate));
    }

    public function test_add_employee_to_draft_period(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $pid = $this->period();
        $late = $this->employee('E-002', 'Reyes');
        $gone = $this->employee('E-003', 'Gone', '2024-01-15', false);

        $body = $this->get("/payroll/$pid")->body;
        $this->assertStringContainsString('action="/payroll/' . $pid . '/employees"', $body);
        $this->assertMatchesRegularExpression('#<option value="' . $late . '">[^<]*Reyes#', $body);
        $this->assertStringNotContainsString('<option value="' . $gone . '">', $body);
        $this->assertStringNotContainsString('Cruz, Ana</option>', $body); // already in the period

        $r = $this->post("/payroll/$pid/employees", ['employee_id' => (string) $late]);
        $this->assertSame(302, $r->status);
        $this->assertSame("/payroll/$pid", $r->headers['Location']);
        $eid = $this->entryOf($pid, $late);
        $this->assertNotNull($eid);
        $entry = (new PayrollEntryRepo($this->pdo))->find($eid);
        $this->assertNotNull($entry['result'], 'added entry is computed');
        $this->assertSame('13271.30', (string) \Brick\Math\BigDecimal::of((string) $entry['net_pay'])->toScale(2));

        // Already in the period, inactive, unknown: 422 and nothing added.
        foreach ([(string) $late, (string) $gone, '999', 'abc'] as $bad) {
            $r = $this->post("/payroll/$pid/employees", ['employee_id' => $bad]);
            $this->assertSame(422, $r->status, "employee_id $bad");
            $this->assertStringContainsString('Choose an active employee who is not yet in this pay period.', $r->body);
        }
        $this->assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM payroll_entries WHERE pay_period_id = $pid")->fetchColumn());
    }

    public function test_remove_entry_from_draft_period_deletes_its_loan_deductions(): void
    {
        $this->login();
        $keep = $this->employee('E-001', 'Cruz');
        $drop = $this->employee('E-002', 'Reyes');
        $pid = $this->period();
        $eid = $this->entryOf($pid, $drop);
        $loan = (new LoanRepo($this->pdo))->create(['employee_id' => $drop, 'kind' => 'COMPANY', 'principal' => '1000',
            'amortization_per_cutoff' => '100', 'start_date' => '2026-01-01']);
        (new PayrollEntryRepo($this->pdo))->addLoanDeduction($eid, $loan, '100.00');

        $body = $this->get("/payroll/$pid")->body;
        $this->assertStringContainsString('action="/payroll/entries/' . $eid . '/remove"', $body);

        $r = $this->post("/payroll/entries/$eid/remove");
        $this->assertSame(302, $r->status);
        $this->assertSame("/payroll/$pid", $r->headers['Location']);
        $this->assertNull($this->entryOf($pid, $drop));
        $this->assertNotNull($this->entryOf($pid, $keep));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM loan_deductions')->fetchColumn());
        $this->assertSame(404, $this->post("/payroll/entries/$eid/remove")->status);
    }

    public function test_delete_draft_period(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $pid = $this->period();
        $this->assertStringContainsString('action="/payroll/' . $pid . '/delete"', $this->get("/payroll/$pid")->body);

        $r = $this->post("/payroll/$pid/delete");
        $this->assertSame(302, $r->status);
        $this->assertSame('/payroll', $r->headers['Location']);
        $this->assertNull((new PayPeriodRepo($this->pdo))->find($pid));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM payroll_entries')->fetchColumn());
        $this->assertSame(404, $this->post("/payroll/$pid/delete")->status);
        // The start date is free again.
        $this->assertSame(302, $this->post('/payroll', ['start' => '2026-03-01'])->status);
    }

    public function test_membership_actions_on_finalized_period_are_409_and_change_nothing(): void
    {
        $this->login();
        $in = $this->employee('E-001', 'Cruz');
        $pid = $this->period();
        $eid = $this->entryOf($pid, $in);
        $this->finalize($pid);
        $out = $this->employee('E-002', 'Reyes');

        $body = $this->get("/payroll/$pid")->body;
        $this->assertStringNotContainsString("/payroll/$pid/employees", $body);
        $this->assertStringNotContainsString("/payroll/entries/$eid/remove", $body);
        $this->assertStringNotContainsString("/payroll/$pid/delete", $body);

        $this->assertSame(409, $this->post("/payroll/$pid/employees", ['employee_id' => (string) $out])->status);
        $this->assertSame(409, $this->post("/payroll/entries/$eid/remove")->status);
        $this->assertSame(409, $this->post("/payroll/$pid/delete")->status);
        $this->assertNull($this->entryOf($pid, $out));
        $this->assertSame($eid, $this->entryOf($pid, $in));
        $this->assertSame('finalized', (new PayPeriodRepo($this->pdo))->find($pid)['status']);
    }

    public function test_membership_posts_need_csrf(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $pid = $this->period();
        foreach (["/payroll/$pid/employees", "/payroll/$pid/delete", '/payroll/entries/1/remove'] as $path) {
            $this->assertSame(419, $this->post($path, ['_csrf' => 'bad'])->status, $path);
        }
    }

    public function test_repo_and_service_writes_on_finalized_period_throw_period_locked(): void
    {
        $this->createUser();
        $emp = $this->employee('E-001', 'Cruz');
        $svc = new PayrollService($this->pdo);
        $pid = $this->period();
        $eid = $this->entryOf($pid, $emp);
        $svc->finalizePeriod($pid, (int) $this->pdo->query('SELECT id FROM users')->fetchColumn());
        $other = $this->employee('E-002', 'Reyes');
        foreach ([
            fn () => (new PayrollEntryRepo($this->pdo))->delete($eid),
            fn () => $svc->addEmployee($pid, $other),
            fn () => $svc->removeEntry($eid),
            fn () => $svc->deletePeriod($pid),
        ] as $i => $write) {
            try {
                $write();
                $this->fail("write #$i allowed on a finalized period");
            } catch (PeriodLocked) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
