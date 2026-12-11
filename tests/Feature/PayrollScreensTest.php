<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Service\PayrollService;
use Payroll\Tests\AppTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PayrollScreensTest extends AppTestCase
{
    private function employee(string $no = 'E-001', string $last = 'Cruz', string $salary = '30000'): int
    {
        return (new EmployeeRepo($this->pdo))->create([
            'employee_no' => $no, 'last_name' => $last, 'first_name' => 'Ana', 'position' => 'Nurse',
            'department' => 'ER', 'tin' => '', 'sss_no' => '', 'philhealth_no' => '', 'pagibig_no' => '',
            'monthly_salary' => $salary, 'minimum_wage_earner' => 0, 'date_hired' => '2024-01-15', 'active' => 1,
        ]);
    }

    private function period(string $start = '2026-03-01'): int
    {
        return (new PayrollService($this->pdo))->createPeriod(new \DateTimeImmutable($start));
    }

    private function entryId(int $periodId): int
    {
        return (int) $this->pdo->query("SELECT id FROM payroll_entries WHERE pay_period_id = $periodId ORDER BY id LIMIT 1")->fetchColumn();
    }

    private function form(array $over = []): array
    {
        return array_merge(['days_absent' => '0', 'minutes_late' => '0', 'leave_days' => '0',
            'other_taxable_earnings' => '0', 'other_deductions' => '0', 'hours' => []], $over);
    }

    public function test_guest_redirected_to_login(): void
    {
        foreach (['/payroll', '/payroll/1', '/payroll/entries/1'] as $p) {
            $r = $this->get($p);
            $this->assertSame(302, $r->status);
            $this->assertSame('/login', $r->headers['Location']);
        }
    }

    public function test_create_period_from_start_and_list_shows_pay_date(): void
    {
        $this->login();
        $this->employee();
        $r = $this->post('/payroll', ['start' => '2026-03-01']);
        $this->assertSame(302, $r->status);
        $period = (new PayPeriodRepo($this->pdo))->findByStart('2026-03-01');
        $this->assertNotNull($period);
        $this->assertSame('/payroll/' . $period['id'], $r->headers['Location']);
        $list = $this->get('/payroll');
        $this->assertStringContainsString('2026-03-01', $list->body);
        $this->assertStringContainsString($period['pay_date'], $list->body);
    }

    public function test_create_period_rejects_bad_start_and_duplicate(): void
    {
        $this->login();
        $this->assertSame(422, $this->post('/payroll', ['start' => '2026-03-05'])->status);
        $this->assertSame(422, $this->post('/payroll', ['start' => 'junk'])->status);
        $this->post('/payroll', ['start' => '2026-03-01']);
        $this->assertSame(422, $this->post('/payroll', ['start' => '2026-03-01'])->status);
    }

    public function test_entry_page_has_grid_and_inputs(): void
    {
        $this->login();
        $this->employee();
        $eid = $this->entryId($this->period());
        $body = $this->get("/payroll/entries/$eid")->body;
        $this->assertStringContainsString('name="hours[ORDINARY:REGULAR]"', $body);
        $this->assertStringContainsString('name="hours[DOUBLE_HOLIDAY_REST:ND_OT]"', $body);
        $this->assertSame(32, substr_count($body, 'name="hours['));
        foreach (['days_absent', 'minutes_late', 'leave_days', 'other_taxable_earnings', 'other_deductions'] as $n) {
            $this->assertStringContainsString('name="' . $n . '"', $body);
        }
        $this->assertStringContainsString('name="skip_loans"', $body);
        $this->assertStringContainsString('_csrf', $body);
    }

    public function test_post_saves_and_recomputes(): void
    {
        $this->login();
        $this->employee();
        $pid = $this->period();
        $eid = $this->entryId($pid);
        $before = (string) (new PayrollEntryRepo($this->pdo))->find($eid)['net_pay'];
        $r = $this->post("/payroll/entries/$eid", $this->form([
            'days_absent' => '1', 'minutes_late' => '30', 'skip_loans' => '1', 'other_deductions' => '100.50',
            'hours' => ['REGULAR_HOLIDAY:REGULAR' => '8', 'ORDINARY:OT' => '2'],
        ]));
        $this->assertSame(302, $r->status);
        $this->assertSame("/payroll/$pid", $r->headers['Location']);
        $row = (new PayrollEntryRepo($this->pdo))->find($eid);
        $this->assertEquals('1', (string) $row['days_absent']);
        $this->assertSame(30, (int) $row['minutes_late']);
        $this->assertSame(1, (int) $row['skip_loans']);
        $hours = json_decode((string) $row['hours'], true);
        $this->assertSame('8', (string) $hours['REGULAR_HOLIDAY:REGULAR']);
        $this->assertNotNull($row['result']);
        $this->assertNotSame($before, (string) $row['net_pay']);
        $res = json_decode((string) $row['result'], true);
        $this->assertSame('100.50', $res['payslip']['otherDeductions']);
        // values shown again on edit page
        $this->assertStringContainsString('value="100.5"', $this->get("/payroll/entries/$eid")->body);
    }

    #[DataProvider('badInputs')]
    public function test_invalid_input_422_keeps_values(array $over): void
    {
        $this->login();
        $this->employee();
        $eid = $this->entryId($this->period());
        $marker = isset($over['leave_days']) ? 'other_deductions' : 'leave_days';
        $r = $this->post("/payroll/entries/$eid", $this->form($over + [$marker => '17']));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('name="' . $marker . '" value="17"', $r->body);
        $this->assertEquals(0, (new PayrollEntryRepo($this->pdo))->find($eid)[$marker]);
    }

    public static function badInputs(): array
    {
        return [
            'nd > regular' => [['hours' => ['ORDINARY:REGULAR' => '4', 'ORDINARY:ND' => '5']]],
            'nd with no regular' => [['hours' => ['REST_DAY:ND' => '1']]],
            'nd_ot > ot' => [['hours' => ['SPECIAL:OT' => '2', 'SPECIAL:ND_OT' => '3']]],
            'negative hours' => [['hours' => ['ORDINARY:OT' => '-1']]],
            'non numeric hours' => [['hours' => ['ORDINARY:OT' => 'abc']]],
            'negative absent' => [['days_absent' => '-1']],
            'fractional minutes' => [['minutes_late' => '1.5']],
            'negative leave' => [['leave_days' => '-2']],
            'negative other' => [['other_taxable_earnings' => '-5']],
            'negative deduction' => [['other_deductions' => '-5']],
        ];
    }

    public function test_nd_equal_to_regular_is_accepted(): void
    {
        $this->login();
        $this->employee();
        $eid = $this->entryId($this->period());
        $r = $this->post("/payroll/entries/$eid", $this->form(['hours' => ['ORDINARY:REGULAR' => '4', 'ORDINARY:ND' => '4', 'ORDINARY:OT' => '2', 'ORDINARY:ND_OT' => '2']]));
        $this->assertSame(302, $r->status);
    }

    public function test_detail_shows_columns_totals_and_buttons(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $this->employee('E-002', 'Reyes', '20000');
        $pid = $this->period();
        $period = (new PayPeriodRepo($this->pdo))->find($pid);
        $body = $this->get("/payroll/$pid")->body;
        $this->assertStringContainsString('Not computed', $body);
        $this->assertStringContainsString('Compute all', $body);
        $this->assertStringContainsString('Finalize', $body);
        $this->assertStringContainsString($period['pay_date'], $body);
        $this->assertStringContainsString('draft', strtolower($body));

        $c = $this->post("/payroll/$pid/compute");
        $this->assertSame(302, $c->status);
        $body = $this->get("/payroll/$pid")->body;
        $this->assertStringNotContainsString('Not computed', $body);
        foreach (['Gross taxable', 'Non-taxable', 'Contributions', 'Tax', 'Loans', 'Other deductions', 'Net', 'Total', 'Cruz', 'Reyes'] as $h) {
            $this->assertStringContainsString($h, $body);
        }
        $sum = (string) $this->pdo->query('SELECT SUM(net_pay) FROM payroll_entries')->fetchColumn();
        $this->assertStringContainsString(peso($sum), $body);
        $this->assertStringContainsString("/payroll/entries/{$this->entryId($pid)}", $body);
    }

    public function test_finalize_locks_period_and_blocks_entry_access(): void
    {
        $this->login();
        $this->employee();
        $pid = $this->period();
        $eid = $this->entryId($pid);
        $r = $this->post("/payroll/$pid/finalize");
        $this->assertSame(302, $r->status);
        $this->assertSame("/payroll/$pid", $r->headers['Location']);
        $body = $this->get("/payroll/$pid")->body;
        $this->assertStringContainsString('finalized', strtolower($body));
        $this->assertStringNotContainsString("/payroll/entries/$eid", $body);
        $this->assertStringNotContainsString('Compute all', $body);
        $this->assertSame(403, $this->get("/payroll/entries/$eid")->status);
        $this->assertSame(403, $this->post("/payroll/entries/$eid", $this->form())->status);
        $this->assertSame(409, $this->post("/payroll/$pid/finalize")->status);
        $this->assertSame(409, $this->post("/payroll/$pid/compute")->status);
    }

    public function test_finalize_negative_net_pay_names_employee(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $pid = $this->period();
        $eid = $this->entryId($pid);
        $this->post("/payroll/entries/$eid", $this->form(['other_deductions' => '999999']));
        $r = $this->post("/payroll/$pid/finalize");
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('Cannot finalize: negative net pay for Cruz, Ana', $r->body);
        $this->assertFalse((new PayPeriodRepo($this->pdo))->isFinalized($pid));
    }

    public function test_missing_records_404_and_nav_link(): void
    {
        $this->login();
        $this->assertSame(404, $this->get('/payroll/999')->status);
        $this->assertSame(404, $this->get('/payroll/entries/999')->status);
        $this->assertStringContainsString('href="/payroll"', $this->get('/')->body);
    }
}
