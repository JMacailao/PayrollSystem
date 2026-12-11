<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use Payroll\Repo\LoanRepo;
use Payroll\Tests\AppTestCase;

final class LoanTest extends AppTestCase
{
    private function makeEmployee(): int
    {
        $this->post('/employees/new', [
            'employee_no' => 'E-001', 'last_name' => 'Cruz', 'first_name' => 'Ana',
            'monthly_salary' => '30000', 'active' => '1',
        ]);

        return (int) $this->pdo->query('SELECT id FROM employees')->fetchColumn();
    }

    private function loan(array $o = []): array
    {
        return $o + ['kind' => 'COMPANY', 'principal' => '7000', 'amortization_per_cutoff' => '700', 'start_date' => '2026-05-01'];
    }

    public function test_new_loan_balance_equals_principal_and_listed(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $res = $this->post("/employees/$emp/loans", $this->loan(['kind' => 'PAGIBIG_MPL']));
        $this->assertSame(302, $res->status);
        $row = $this->pdo->query('SELECT * FROM loans')->fetch();
        $this->assertTrue(BigDecimal::of((string) $row['balance'])->isEqualTo('7000'));
        $this->assertNull($row['closed_at']);
        $body = $this->get("/employees/$emp")->body;
        $this->assertStringContainsString('Pag-IBIG multi-purpose loan', $body);
        $this->assertStringContainsString('₱7,000.00', $body);
        $this->assertStringContainsString('₱700.00', $body);
    }

    public function test_amortization_greater_than_principal_is_422(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $res = $this->post("/employees/$emp/loans", $this->loan(['amortization_per_cutoff' => '7000.01']));
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('cannot exceed', $res->body);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM loans')->fetchColumn());
    }

    public function test_validation(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        foreach ([
            ['kind' => 'BOGUS'], ['principal' => '0'], ['principal' => 'abc'], ['amortization_per_cutoff' => '0'],
            ['start_date' => '2026-13-01'], ['start_date' => ''],
        ] as $bad) {
            $this->assertSame(422, $this->post("/employees/$emp/loans", $this->loan($bad))->status, json_encode($bad));
        }
        $this->assertSame(404, $this->post('/employees/9999/loans', $this->loan())->status);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM loans')->fetchColumn());
    }

    public function test_open_on_excludes_future_and_closed(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $repo = new LoanRepo($this->pdo);
        $open = $repo->create($this->loan(['employee_id' => $emp, 'start_date' => '2026-05-01']));
        $repo->create($this->loan(['employee_id' => $emp, 'start_date' => '2026-07-01']));
        $closed = $repo->create($this->loan(['employee_id' => $emp, 'start_date' => '2026-01-01']));
        $repo->reduceBalance($closed, BigDecimal::of('7000'));

        $ids = array_map(fn (array $l) => (int) $l['id'], $repo->openOn($emp, new DateTimeImmutable('2026-05-15')));
        $this->assertSame([$open], $ids);
        $this->assertCount(3, $repo->forEmployee($emp));
        $this->assertSame([], $repo->openOn($emp + 1, new DateTimeImmutable('2026-05-15')));
    }

    public function test_reduce_balance_closes_at_zero_and_never_negative(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $repo = new LoanRepo($this->pdo);
        $id = $repo->create($this->loan(['employee_id' => $emp, 'principal' => '700', 'amortization_per_cutoff' => '700']));
        $repo->reduceBalance($id, BigDecimal::of('300'));
        $row = $this->pdo->query("SELECT * FROM loans WHERE id = $id")->fetch();
        $this->assertTrue(BigDecimal::of((string) $row['balance'])->isEqualTo('400'));
        $this->assertNull($row['closed_at']);

        $repo->reduceBalance($id, BigDecimal::of('700'));
        $row = $this->pdo->query("SELECT * FROM loans WHERE id = $id")->fetch();
        $this->assertTrue(BigDecimal::of((string) $row['balance'])->isZero());
        $this->assertNotNull($row['closed_at']);
    }

    public function test_reduce_exact_balance_closes(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $repo = new LoanRepo($this->pdo);
        $id = $repo->create($this->loan(['employee_id' => $emp, 'principal' => '700', 'amortization_per_cutoff' => '700']));
        $repo->reduceBalance($id, BigDecimal::of('700'));
        $this->assertNotNull($this->pdo->query("SELECT closed_at FROM loans WHERE id = $id")->fetchColumn());
    }

    public function test_reduce_more_than_balance_floors_at_zero(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $repo = new LoanRepo($this->pdo);
        $id = $repo->create($this->loan(['employee_id' => $emp, 'principal' => '700', 'amortization_per_cutoff' => '700']));
        $repo->reduceBalance($id, BigDecimal::of('900'));
        $row = $this->pdo->query("SELECT * FROM loans WHERE id = $id")->fetch();
        $this->assertTrue(BigDecimal::of((string) $row['balance'])->isZero());
        $this->assertNotNull($row['closed_at']);
    }
}
