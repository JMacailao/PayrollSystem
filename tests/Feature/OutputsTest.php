<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\LoanRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Service\PayrollService;
use Payroll\Tests\AppTestCase;

final class OutputsTest extends AppTestCase
{
    private function employee(string $no = 'E-001', string $last = 'Cruz', string $salary = '30000'): int
    {
        return (new EmployeeRepo($this->pdo))->create([
            'employee_no' => $no, 'last_name' => $last, 'first_name' => 'Ana', 'position' => 'Nurse',
            'department' => 'ER', 'tin' => '', 'sss_no' => '', 'philhealth_no' => '', 'pagibig_no' => '',
            'monthly_salary' => $salary, 'minimum_wage_earner' => 0, 'date_hired' => '2024-01-15', 'active' => 1,
        ]);
    }

    private function entryOf(int $periodId, int $empId): int
    {
        $s = $this->pdo->prepare('SELECT id FROM payroll_entries WHERE pay_period_id = ? AND employee_id = ?');
        $s->execute([$periodId, $empId]);

        return (int) $s->fetchColumn();
    }

    /** @return array{0:int,1:int,2:int} period id, employee id, entry id (computed) */
    private function computed(string $start = '2026-12-01', string $no = 'E-001', string $last = 'Cruz'): array
    {
        $svc = new PayrollService($this->pdo);
        $emp = $this->employee($no, $last);
        $period = $svc->createPeriod(new \DateTimeImmutable($start));
        $entry = $this->entryOf($period, $emp);
        $svc->computeEntry($entry);

        return [$period, $emp, $entry];
    }

    public function test_guest_redirected(): void
    {
        foreach (['/payslips/1', '/payroll/1/payslips', '/payroll/1/register.csv'] as $p) {
            $this->assertSame('/login', $this->get($p)->headers['Location']);
        }
    }

    public function test_single_payslip_content_and_print_css(): void
    {
        $this->login();
        [, , $entry] = $this->computed();
        $r = $this->get("/payslips/$entry");
        $this->assertSame(200, $r->status);
        foreach (['Test Hospital', 'PAYSLIP', 'E-001', 'Cruz, Ana', 'Nurse', 'ER', '2026-12-01', '2026-12-15',
            'Basic', 'SSS', 'PhilHealth', 'Pag-IBIG', 'Withholding tax', 'NET PAY', '₱13,271.30', 'Received by',
            'onclick="window.print()"', '@media print', '@page { size: A4; margin: 12mm }', 'page-break-after: always'] as $s) {
            $this->assertStringContainsString($s, $r->body, $s);
        }
        $this->assertMatchesRegularExpression('/@media print\s*\{[^}]*\.no-print\s*\{\s*display:\s*none/s', $r->body);
        $this->assertStringContainsString('class="no-print"', $r->body);
        $this->assertSame(1, substr_count($r->body, 'class="slip"'));
    }

    public function test_payslip_shows_premium_allowance_leave_loan_lines(): void
    {
        $this->login();
        [, $emp, $entry] = $this->computed('2026-12-16');
        $this->pdo->prepare('INSERT INTO employee_allowances (employee_id, allowance_type_id, amount_per_cutoff, active)
            SELECT ?, id, ?, 1 FROM allowance_types WHERE name = ?')->execute([$emp, '1500', 'Rice subsidy']);
        (new LoanRepo($this->pdo))->create(['employee_id' => $emp, 'kind' => 'SSS_SALARY', 'principal' => '5000',
            'amortization_per_cutoff' => '1000', 'start_date' => '2026-01-01']);
        (new PayrollEntryRepo($this->pdo))->update($entry, ['hours' => ['REGULAR_HOLIDAY:REGULAR' => '8', 'ORDINARY:OT' => '2'],
            'leave_days' => '2']);
        (new PayrollService($this->pdo))->computeEntry($entry);

        $snap = json_decode((string) (new PayrollEntryRepo($this->pdo))->find($entry)['result'], true);
        $label = array_values($snap['loans'])[0]['label'];
        $body = $this->get("/payslips/$entry")->body;
        $this->assertStringContainsString('Regular holiday – Regular hours', $body);
        $this->assertStringContainsString('Ordinary day – Overtime', $body);
        $this->assertStringContainsString('Rice subsidy', $body);
        $this->assertStringContainsString('Leave conversion', $body);
        $this->assertStringContainsString($label, $body);
        $this->assertStringContainsString('Remaining balance', $body);
        $this->assertStringContainsString('₱4,000.00', $body);
        $this->assertStringNotContainsString('Absence', $body);
    }

    public function test_payslip_comes_from_snapshot_not_recomputed(): void
    {
        $this->login();
        [, $emp, $entry] = $this->computed();
        $this->pdo->prepare('UPDATE employees SET monthly_salary = 99999, last_name = ? WHERE id = ?')->execute(['Changed', $emp]);
        $body = $this->get("/payslips/$entry")->body;
        $this->assertStringContainsString('₱13,271.30', $body);
        $this->assertStringContainsString('Cruz, Ana', $body);
        $this->assertStringNotContainsString('Changed', $body);
    }

    public function test_uncomputed_or_missing_entry_is_404(): void
    {
        $this->login();
        $emp = $this->employee();
        $period = (new PayrollService($this->pdo))->createPeriod(new \DateTimeImmutable('2026-12-01'));
        $entry = $this->entryOf($period, $emp);
        $this->assertSame(404, $this->get("/payslips/$entry")->status);
        $this->assertSame(404, $this->get('/payslips/9999')->status);
        $this->assertSame(404, $this->get('/payroll/9999/payslips')->status);
        $this->assertSame(404, $this->get('/payroll/9999/register.csv')->status);
    }

    public function test_batch_payslips_one_per_page_only_computed(): void
    {
        $this->login();
        [$period] = $this->computed();
        $svc = new PayrollService($this->pdo);
        $emp2 = $this->employee('E-002', 'Abad');
        $this->pdo->prepare('INSERT INTO payroll_entries (pay_period_id, employee_id, days_absent, minutes_late, hours,
            leave_days, skip_loans, other_taxable_earnings, other_deductions) VALUES (?, ?, 0, 0, ?, 0, 0, 0, 0)')
            ->execute([$period, $emp2, '{}']);
        $r = $this->get("/payroll/$period/payslips");
        $this->assertSame(200, $r->status);
        $this->assertSame(1, substr_count($r->body, 'class="slip"'));
        $this->assertStringNotContainsString('E-002', $r->body);
        foreach (['onclick="window.print()"', '@media print', '@page { size: A4; margin: 12mm }', 'page-break-after: always'] as $s) {
            $this->assertStringContainsString($s, $r->body);
        }

        $svc->computeEntry($this->entryOf($period, $emp2));
        $body = $this->get("/payroll/$period/payslips")->body;
        $this->assertSame(2, substr_count($body, 'class="slip"'));
        $this->assertMatchesRegularExpression('/\.slip:last-of-type\s*\{[^}]*page-break-after:\s*auto/', $body);
    }

    public function test_batch_with_nothing_computed(): void
    {
        $this->login();
        $this->employee();
        $period = (new PayrollService($this->pdo))->createPeriod(new \DateTimeImmutable('2026-12-01'));
        $r = $this->get("/payroll/$period/payslips");
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('No computed payslips', $r->body);
    }

    public function test_period_page_links(): void
    {
        $this->login();
        [$period, , $entry] = $this->computed();
        $body = $this->get("/payroll/$period")->body;
        $this->assertStringContainsString("href=\"/payroll/$period/payslips\"", $body);
        $this->assertStringContainsString('Print all payslips', $body);
        $this->assertStringContainsString("href=\"/payroll/$period/register.csv\"", $body);
        $this->assertStringContainsString('Download register (CSV)', $body);
        $this->assertStringContainsString("href=\"/payslips/$entry\"", $body);
        $this->assertStringContainsString('Print payslip', $body);
    }

    public function test_register_csv(): void
    {
        $this->login();
        [$period] = $this->computed();
        $this->computed('2026-12-16', '=E-2', '@Evil');
        $r = $this->get("/payroll/$period/register.csv");
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('payroll-register-2026-12-01-DRAFT.csv', $r->headers['Content-Disposition'] ?? '');
        $lines = explode("\r\n", rtrim($r->body, "\r\n"));
        $this->assertSame('employee_no,name,basic,absence,late,premiums,allowances_taxable,leave_taxable,other_earnings,'
            . 'gross_taxable,non_taxable,sss_ee,philhealth_ee,pagibig_ee,tax,loans,other_deductions,net,sss_er,sss_ec,'
            . 'philhealth_er,pagibig_er,thirteenth_taxable_excess', $lines[0]);
        $this->assertCount(3, $lines); // header, one employee, TOTAL
        $row = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame('E-001', $row[0]);
        $this->assertSame('Cruz, Ana', $row[1]);
        $this->assertSame('13271.30', $row[17]);
        $this->assertCount(23, $row);
        $this->assertSame('0.00', $row[22]);
        $total = str_getcsv($lines[2], ',', '"', '');
        $this->assertSame('TOTAL', $total[0]);
        $this->assertSame('', $total[1]);
        $this->assertSame('13271.30', $total[17]);
        $this->assertSame($row[2], $total[2]);
    }

    public function test_draft_payslips_and_register_are_marked_draft(): void
    {
        $this->login();
        [$period, , $entry] = $this->computed();
        $emp2 = $this->employee('E-002', 'Abad');
        (new PayrollService($this->pdo))->addEmployee($period, $emp2); // created and computed

        $single = $this->get("/payslips/$entry")->body;
        $this->assertSame(1, substr_count($single, 'DRAFT – NOT FINAL'));
        $batch = $this->get("/payroll/$period/payslips")->body;
        $this->assertSame(2, substr_count($batch, 'DRAFT – NOT FINAL'), 'one banner per printed slip');
        // The banner is inside the slip, not in a no-print element, and is styled for print.
        $this->assertMatchesRegularExpression('#<div class="slip">\s*<div class="draft-banner">DRAFT – NOT FINAL</div>#', $single);
        $this->assertMatchesRegularExpression('/\.draft-banner\s*\{[^}]*border/', $single);
        $this->assertMatchesRegularExpression('/@media print\s*\{.*\.draft-banner\s*\{[^}]*print-color-adjust:\s*exact/s', $single);
        $draftCsv = $this->get("/payroll/$period/register.csv");
        $this->assertSame('attachment; filename="payroll-register-2026-12-01-DRAFT.csv"', $draftCsv->headers['Content-Disposition']);

        $this->assertSame(302, $this->post("/payroll/$period/finalize")->status);
        $this->assertStringNotContainsString('DRAFT', $this->get("/payslips/$entry")->body);
        $this->assertStringNotContainsString('DRAFT', $this->get("/payroll/$period/payslips")->body);
        $this->assertSame('attachment; filename="payroll-register-2026-12-01.csv"',
            $this->get("/payroll/$period/register.csv")->headers['Content-Disposition']);
    }

    public function test_register_csv_total_sums_and_guards_formulas(): void
    {
        $this->login();
        [$period, $e1] = $this->computed('2026-12-01', '=E-1', '-Dash');
        $emp2 = $this->employee('E-002', 'Abad', '45000.50');
        $this->pdo->prepare('INSERT INTO payroll_entries (pay_period_id, employee_id, days_absent, minutes_late, hours,
            leave_days, skip_loans, other_taxable_earnings, other_deductions) VALUES (?, ?, 0, 0, ?, 0, 0, 0, 0)')
            ->execute([$period, $emp2, '{}']);
        (new PayrollService($this->pdo))->computeEntry($this->entryOf($period, $emp2));
        $lines = explode("\r\n", rtrim($this->get("/payroll/$period/register.csv")->body, "\r\n"));
        $rows = array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), array_slice($lines, 1));
        $this->assertCount(3, $rows);
        $this->assertContains("'=E-1", [$rows[0][0], $rows[1][0]]);
        $names = [$rows[0][1], $rows[1][1]];
        $this->assertContains("'-Dash, Ana", $names);
        $sum = \Brick\Math\BigDecimal::of($rows[0][17])->plus($rows[1][17]);
        $this->assertSame((string) $sum, $rows[2][17]);
        $this->assertSame('TOTAL', $rows[2][0]);
    }
}
