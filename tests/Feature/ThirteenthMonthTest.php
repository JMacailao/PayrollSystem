<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use DateTimeImmutable;
use Payroll\Exceptions\PeriodLocked;
use Payroll\Exceptions\ThirteenthMonthPending;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\HolidayRepo;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Repo\ThirteenthRepo;
use Payroll\Service\PayrollService;
use Payroll\Tests\AppTestCase;

final class ThirteenthMonthTest extends AppTestCase
{
    private PayrollService $svc;
    private ThirteenthRepo $runs;
    private PayrollEntryRepo $entries;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createUser();
        $this->userId = (int) $this->pdo->query('SELECT id FROM users')->fetchColumn();
        $this->svc = PayrollService::withThirteenthMonth($this->pdo);
        $this->runs = new ThirteenthRepo($this->pdo);
        $this->entries = new PayrollEntryRepo($this->pdo);
    }

    private function employee(string $no, string $last, string $salary = '30000', ?string $hired = '2024-01-15'): int
    {
        return (new EmployeeRepo($this->pdo))->create([
            'employee_no' => $no, 'last_name' => $last, 'first_name' => 'Ana', 'position' => 'Nurse',
            'department' => 'ER', 'tin' => '', 'sss_no' => '', 'philhealth_no' => '', 'pagibig_no' => '',
            'monthly_salary' => $salary, 'minimum_wage_earner' => 0, 'date_hired' => $hired, 'active' => 1,
        ]);
    }

    private function entryId(int $periodId, int $employeeId): int
    {
        $s = $this->pdo->prepare('SELECT id FROM payroll_entries WHERE pay_period_id = ? AND employee_id = ?');
        $s->execute([$periodId, $employeeId]);

        return (int) $s->fetchColumn();
    }

    private function line(int $runId, int $employeeId): ?array
    {
        foreach ($this->runs->lines($runId) as $l) {
            if ((int) $l['employee_id'] === $employeeId) {
                return $l;
            }
        }

        return null;
    }

    private function period(string $start): int
    {
        return $this->svc->createPeriod(new DateTimeImmutable($start));
    }

    public function test_release_date_is_dec_1_15_pay_date_and_not_after_dec_24(): void
    {
        $this->employee('E-001', 'Cruz');
        $this->period('2026-12-01');
        $run = $this->runs->find($this->svc->createThirteenthRun(2026));
        $this->assertSame(2026, (int) $run['year']);
        $this->assertSame('2026-12-15', $run['release_date']);
        $this->assertLessThanOrEqual('2026-12-24', $run['release_date']);
        $this->assertSame('draft', $run['status']);

        // Recreating a draft run refreshes the release date with current holidays and replaces lines.
        (new HolidayRepo($this->pdo))->create(['date' => '2026-12-15', 'name' => 'Test', 'type' => 'special']);
        $again = $this->svc->createThirteenthRun(2026);
        $this->assertSame((int) $run['id'], $again);
        $this->assertSame('2026-12-14', $this->runs->find($again)['release_date']);
        $this->assertCount(1, $this->runs->lines($again));
    }

    public function test_full_year_projection_and_finalized_basic_earned(): void
    {
        $full = $this->employee('E-001', 'Cruz', '30000');
        $absent = $this->employee('E-002', 'Reyes', '30000');
        $rich = $this->employee('E-003', 'Santos', '120000');
        $pid = $this->period('2026-01-01');
        $this->entries->update($this->entryId($pid, $absent), ['days_absent' => '1']);
        $this->svc->finalizePeriod($pid, $this->userId);

        $runId = $this->svc->createThirteenthRun(2026);
        $l = $this->line($runId, $full);
        $this->assertSame('15000.00', $l['basic_earned']);
        $this->assertSame('345000.00', $l['projected']);
        $this->assertSame('30000.00', $l['amount']);
        $this->assertSame('0.00', $l['taxable_excess']);

        $l = $this->line($runId, $absent);
        $this->assertSame('13620.69', $l['basic_earned']);
        $this->assertSame('29885.06', $l['amount']);
        $this->assertSame('0.00', $l['taxable_excess']);

        $l = $this->line($runId, $rich);
        $this->assertSame('120000.00', $l['amount']);
        $this->assertSame('30000.00', $l['taxable_excess']);
    }

    public function test_go_live_year_counts_cutoffs_before_the_first_entry(): void
    {
        // The app goes live in December: the only period of the year is Dec 16–31.
        $veteran = $this->employee('E-001', 'Santos', '120000', '2020-03-01');
        $hire = $this->employee('E-002', 'Reyes', '30000', '2026-07-01');
        $this->period('2026-12-16');

        $runId = $this->svc->createThirteenthRun(2026);
        $l = $this->line($runId, $veteran);
        $this->assertSame('0.00', $l['basic_earned']);
        $this->assertSame('1440000.00', $l['projected']);
        $this->assertSame('120000.00', $l['amount']);

        // A mid-year hire is still prorated from the hire date: July 1 to Dec 31 = 12 cutoffs.
        $l = $this->line($runId, $hire);
        $this->assertSame('180000.00', $l['projected']);
        $this->assertSame('15000.00', $l['amount']);
    }

    public function test_mid_year_hire_and_late_first_entry_are_prorated_by_hire_date_only(): void
    {
        $veteran = $this->employee('E-001', 'Cruz', '30000');
        $hire = $this->employee('E-002', 'Reyes', '30000', '2026-07-01');
        $this->period('2026-01-01'); // draft: the new hire has an entry here but was not hired yet
        $late = $this->employee('E-003', 'Santos', '30000'); // first entry only in July
        $july = $this->period('2026-07-01');
        $this->entries->update($this->entryId($july, $hire), ['days_absent' => '1']);
        $this->svc->finalizePeriod($july, $this->userId);
        $noEntries = $this->employee('E-004', 'Lim', '30000');

        $runId = $this->svc->createThirteenthRun(2026);
        $this->assertSame('30000.00', $this->line($runId, $veteran)['amount']);

        $l = $this->line($runId, $hire);
        $this->assertSame('13620.69', $l['basic_earned']);
        $this->assertSame('165000.00', $l['projected']);
        $this->assertSame('14885.06', $l['amount']);

        // Hired in 2024: every cutoff not covered by a finalized period is projected,
        // including those before their first entry in the app (Jan 1 is still draft).
        $l = $this->line($runId, $late);
        $this->assertSame('15000.00', $l['basic_earned']);
        $this->assertSame('345000.00', $l['projected']);
        $this->assertSame('30000.00', $l['amount']);

        $this->assertNull($this->line($runId, $noEntries));
    }

    public function test_employee_deactivated_mid_year_is_not_projected_for_cutoffs_without_them(): void
    {
        $left = $this->employee('E-001', 'Cruz', '30000');
        for ($m = 1; $m <= 6; $m++) {
            foreach (['01', '16'] as $d) {
                $this->svc->finalizePeriod($this->period(sprintf('2026-%02d-%s', $m, $d)), $this->userId);
            }
        }
        $this->pdo->prepare('UPDATE employees SET active = 0 WHERE id = ?')->execute([$left]);
        for ($m = 7; $m <= 12; $m++) {
            foreach ($m === 12 ? ['01'] : ['01', '16'] as $d) {
                $this->svc->finalizePeriod($this->period(sprintf('2026-%02d-%s', $m, $d)), $this->userId);
            }
        }

        $l = $this->line($this->svc->createThirteenthRun(2026), $left);
        $this->assertSame('180000.00', $l['basic_earned']);
        $this->assertSame('0.00', $l['projected']);
        $this->assertSame('15000.00', $l['amount']);
    }

    public function test_dec_16_cannot_be_finalized_without_a_finalized_run(): void
    {
        $this->employee('E-001', 'Cruz');
        $dec16 = $this->period('2026-12-16');
        try {
            $this->svc->finalizePeriod($dec16, $this->userId);
            $this->fail('Dec 16 finalized with no 13th-month run');
        } catch (ThirteenthMonthPending $e) {
            $this->assertStringContainsString('Finalize the 2026 13th-month run before finalizing the December 16–31 payroll', $e->getMessage());
        }
        $this->assertSame('draft', (new PayPeriodRepo($this->pdo))->find($dec16)['status']);
        // Other cutoffs are unaffected.
        $this->svc->finalizePeriod($this->period('2026-12-01'), $this->userId);
    }

    public function test_dec_16_entry_includes_finalized_taxable_excess(): void
    {
        $rich = $this->employee('E-001', 'Santos', '120000');
        $other = $this->employee('E-002', 'Cruz', '30000');
        $this->period('2026-01-01');
        $runId = $this->svc->createThirteenthRun(2026);
        $dec16 = $this->period('2026-12-16');
        $eid = $this->entryId($dec16, $rich);

        // Draft run: nothing extra yet, and the Dec 16 cutoff cannot be finalized.
        $this->assertSame('0.00', (string) $this->svc->computeEntry($eid)->thirteenthTaxableExcess);
        try {
            $this->svc->finalizePeriod($dec16, $this->userId);
            $this->fail('Dec 16 finalized while the 13th-month run is draft');
        } catch (ThirteenthMonthPending) {
        }
        $this->assertSame('draft', (new PayPeriodRepo($this->pdo))->find($dec16)['status']);

        $this->svc->finalizeThirteenthRun($runId, $this->userId);
        $this->assertSame('30000.00', (string) $this->svc->computeEntry($eid)->thirteenthTaxableExcess);
        $this->assertSame('0.00', (string) $this->svc->computeEntry($eid)->otherTaxableEarnings);
        $this->assertSame('0.00', (string) $this->svc->computeEntry($this->entryId($dec16, $other))->thirteenthTaxableExcess);

        // Not added to other cutoffs.
        $nov = $this->period('2026-11-16');
        $this->assertSame('0.00', (string) $this->svc->computeEntry($this->entryId($nov, $rich))->thirteenthTaxableExcess);

        $this->svc->finalizePeriod($dec16, $this->userId);
        $snap = json_decode((string) $this->entries->find($eid)['result'], true);
        $this->assertSame('30000.00', $snap['payslip']['thirteenthTaxableExcess']);
        $this->assertSame('0.00', $snap['payslip']['otherTaxableEarnings']);
    }

    public function test_dec_16_excess_is_taxed_but_not_paid_again(): void
    {
        $this->login();
        $rich = $this->employee('E-001', 'Santos', '120000');
        $this->period('2026-01-01');
        $runId = $this->svc->createThirteenthRun(2026);
        $dec16 = $this->period('2026-12-16');
        $eid = $this->entryId($dec16, $rich);

        $without = $this->svc->computeEntry($eid); // run still draft: no excess
        $this->svc->finalizeThirteenthRun($runId, $this->userId);
        $with = $this->svc->computeEntry($eid);

        $this->assertSame('30000.00', (string) $with->thirteenthTaxableExcess);
        $this->assertSame((string) $without->grossTaxable, (string) $with->grossTaxable);
        $this->assertSame((string) $without->taxableIncome->plus('30000'), (string) $with->taxableIncome);
        $extraTax = $with->withholdingTax->minus($without->withholdingTax);
        $this->assertTrue($extraTax->isPositive());
        $this->assertSame((string) $without->netPay->minus($extraTax), (string) $with->netPay);

        $html = $this->get("/payslips/$eid")->body;
        $this->assertStringContainsString('13th-month pay over tax-free cap (already paid) – taxable only', $html);
        $this->assertStringContainsString('30,000.00', $html);
        $this->assertStringNotContainsString('Other earnings', $html);

        $csv = $this->get("/payroll/$dec16/register.csv")->body;
        $lines = array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), preg_split('/\r\n/', trim($csv)));
        $this->assertSame('thirteenth_taxable_excess', end($lines[0]));
        $this->assertSame('30000.00', end($lines[1]));
        $this->assertSame('TOTAL', $lines[2][0]);
        $this->assertSame('30000.00', end($lines[2]));
    }

    public function test_finalized_run_is_read_only(): void
    {
        $emp = $this->employee('E-001', 'Cruz');
        $this->period('2026-01-01');
        $runId = $this->svc->createThirteenthRun(2026);
        $this->svc->finalizeThirteenthRun($runId, $this->userId);
        $run = $this->runs->find($runId);
        $this->assertSame('finalized', $run['status']);
        $this->assertNotNull($run['finalized_at']);

        foreach ([
            fn () => $this->svc->createThirteenthRun(2026),
            fn () => $this->svc->finalizeThirteenthRun($runId, $this->userId),
            fn () => $this->runs->replaceLines($runId, []),
            fn () => $this->runs->updateReleaseDate($runId, '2026-12-01'),
            fn () => $this->runs->claimForFinalize($runId),
            fn () => $this->runs->markFinalized($runId, $this->userId),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("write #$i on a finalized run did not throw");
            } catch (PeriodLocked) {
            }
        }
        $this->assertSame('30000.00', $this->line($runId, $emp)['amount']);
    }

    // --- Screens ---

    public function test_screens_create_show_finalize(): void
    {
        $this->login();
        $this->employee('E-001', 'Santos', '120000');
        $this->employee('E-002', 'Cruz', '30000');
        $this->period('2026-01-01');

        $empty = $this->get('/thirteenth/2026');
        $this->assertSame(200, $empty->status);
        $this->assertStringContainsString('action="/thirteenth"', $empty->body);

        $r = $this->post('/thirteenth', ['year' => '2026']);
        $this->assertSame(302, $r->status);
        $this->assertSame('/thirteenth/2026', $r->headers['Location']);
        $run = $this->runs->findByYear(2026);

        $body = $this->get('/thirteenth/2026')->body;
        foreach (['Santos', 'Cruz', '₱120,000.00', '₱30,000.00', '₱150,000.00', '2026-12-15', 'Recompute', 'Finalize',
            "/thirteenth/{$run['id']}/csv", "/thirteenth/{$run['id']}/slips"] as $s) {
            $this->assertStringContainsString($s, $body);
        }

        $f = $this->post("/thirteenth/{$run['id']}/finalize");
        $this->assertSame(302, $f->status);
        $this->assertSame('/thirteenth/2026', $f->headers['Location']);
        $body = $this->get('/thirteenth/2026')->body;
        $this->assertStringContainsString('Finalized', $body);
        $this->assertStringNotContainsString('Recompute', $body);
        $this->assertSame(409, $this->post("/thirteenth/{$run['id']}/finalize")->status);
        $this->assertSame(409, $this->post('/thirteenth', ['year' => '2026'])->status);
    }

    public function test_screens_validation_404_guest_and_nav(): void
    {
        foreach (['/thirteenth/2026', '/thirteenth/1/csv', '/thirteenth/1/slips'] as $p) {
            $this->assertSame('/login', $this->get($p)->headers['Location'] ?? null);
        }
        $this->login();
        $this->assertSame(422, $this->post('/thirteenth', ['year' => 'abc'])->status);
        $this->assertSame(404, $this->get('/thirteenth/abc')->status);
        $this->assertSame(404, $this->get('/thirteenth/99/csv')->status);
        $this->assertSame(404, $this->get('/thirteenth/99/slips')->status);
        $this->assertSame(404, $this->post('/thirteenth/99/finalize')->status);
        $this->assertStringContainsString('13th month', $this->get('/')->body);
        $this->assertStringContainsString('href="/thirteenth/', $this->get('/')->body);
    }

    public function test_csv_has_plain_numbers_and_total(): void
    {
        $this->login();
        $this->employee('E-001', 'Santos', '120000');
        $this->employee('E-002', 'Cruz', '30000');
        $this->period('2026-01-01');
        $runId = $this->svc->createThirteenthRun(2026);
        $r = $this->get("/thirteenth/$runId/csv");
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('text/csv', $r->headers['Content-Type']);
        $this->assertStringEndsWith("\r\n", $r->body);
        $lines = explode("\r\n", substr($r->body, 0, -2));
        $this->assertSame('employee_no,name,basic_earned,projected,amount,taxable_excess', $lines[0]);
        $this->assertSame('E-002,"Cruz, Ana",0.00,360000.00,30000.00,0.00', $lines[1]);
        $this->assertSame('E-001,"Santos, Ana",0.00,1440000.00,120000.00,30000.00', $lines[2]);
        $this->assertSame('TOTAL,,0.00,1800000.00,150000.00,30000.00', $lines[3]);
        $this->assertStringNotContainsString('₱', $r->body);
    }

    public function test_csv_neutralises_formula_injection(): void
    {
        $this->login();
        (new EmployeeRepo($this->pdo))->create([
            'employee_no' => '+E-9', 'last_name' => '=SUM(1)', 'first_name' => '', 'position' => '', 'department' => '',
            'tin' => '', 'sss_no' => '', 'philhealth_no' => '', 'pagibig_no' => '', 'monthly_salary' => '30000',
            'minimum_wage_earner' => 0, 'date_hired' => null, 'active' => 1,
        ]);
        $this->period('2026-01-01');
        $runId = $this->svc->createThirteenthRun(2026);
        $lines = explode("\r\n", $this->get("/thirteenth/$runId/csv")->body);
        $this->assertSame("'+E-9,'=SUM(1),0.00,360000.00,30000.00,0.00", $lines[1]);
    }

    public function test_printable_slips(): void
    {
        $this->login();
        $this->employee('E-001', 'Santos', '120000');
        $this->employee('E-002', 'Cruz', '30000');
        $this->period('2026-01-01');
        $runId = $this->svc->createThirteenthRun(2026);
        $r = $this->get("/thirteenth/$runId/slips");
        $this->assertSame(200, $r->status);
        foreach (['Test Hospital', 'Santos, Ana', 'Cruz, Ana', '2026', '2026-12-15', '₱120,000.00', '₱90,000.00',
            '₱30,000.00', 'Tax-free', 'Taxable', '@page', 'A4', 'page-break-after', 'window.print()', '@media print'] as $s) {
            $this->assertStringContainsString($s, $r->body);
        }
        $this->assertSame(2, substr_count($r->body, 'class="slip"'));
        $this->assertSame(2, substr_count($r->body, 'DRAFT – NOT FINAL'), 'draft run slips are marked');
        $this->assertStringContainsString('taxed in the December 16–31 payroll, not paid again', $r->body);

        $this->svc->finalizeThirteenthRun($runId, $this->userId);
        $this->assertStringNotContainsString('DRAFT', $this->get("/thirteenth/$runId/slips")->body);
    }

    public function test_finalize_dec_16_with_draft_run_is_422(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $this->period('2026-01-01');
        $this->svc->createThirteenthRun(2026);
        $dec16 = $this->period('2026-12-16');
        $r = $this->post("/payroll/$dec16/finalize");
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('13th-month', $r->body);
        $this->assertFalse((new PayPeriodRepo($this->pdo))->isFinalized($dec16));
    }

    public function test_finalize_dec_16_with_no_run_is_422(): void
    {
        $this->login();
        $this->employee('E-001', 'Cruz');
        $dec16 = $this->period('2026-12-16');
        $r = $this->post("/payroll/$dec16/finalize");
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('Finalize the 2026 13th-month run before finalizing the December 16–31 payroll', $r->body);
        $this->assertFalse((new PayPeriodRepo($this->pdo))->isFinalized($dec16));
    }

    public function test_payroll_screen_compute_uses_finalized_excess(): void
    {
        $this->login();
        $rich = $this->employee('E-001', 'Santos', '120000');
        $this->period('2026-01-01');
        $this->svc->finalizeThirteenthRun($this->svc->createThirteenthRun(2026), $this->userId);
        $dec16 = $this->period('2026-12-16');
        $this->assertSame(302, $this->post("/payroll/$dec16/compute")->status);
        $snap = json_decode((string) $this->entries->find($this->entryId($dec16, $rich))['result'], true);
        $this->assertSame('30000.00', $snap['payslip']['thirteenthTaxableExcess']);
    }
}
