<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Tests\AppTestCase;

final class AllowanceTest extends AppTestCase
{
    private function makeEmployee(): int
    {
        $this->post('/employees/new', [
            'employee_no' => 'E-001', 'last_name' => 'Cruz', 'first_name' => 'Ana',
            'monthly_salary' => '30000', 'active' => '1',
        ]);

        return (int) $this->pdo->query('SELECT id FROM employees')->fetchColumn();
    }

    private function typeId(string $name): int
    {
        $s = $this->pdo->prepare('SELECT id FROM allowance_types WHERE name = ?');
        $s->execute([$name]);

        return (int) $s->fetchColumn();
    }

    public function test_four_types_seeded(): void
    {
        $rows = $this->pdo->query('SELECT name, taxable, monthly_exempt_cap FROM allowance_types ORDER BY id')->fetchAll();
        $this->assertCount(4, $rows);
        $by = array_column($rows, null, 'name');
        $this->assertSame(1, (int) $by['Hazard pay']['taxable']);
        $this->assertNull($by['Hazard pay']['monthly_exempt_cap']);
        $this->assertSame(0, (int) $by['Rice subsidy']['taxable']);
        $this->assertSame('2000.00', number_format((float) $by['Rice subsidy']['monthly_exempt_cap'], 2, '.', ''));
        $this->assertSame(1, (int) $by['Meal allowance']['taxable']);
        $this->assertSame('500.00', number_format((float) $by['Uniform/clothing']['monthly_exempt_cap'], 2, '.', ''));
    }

    public function test_guest_redirected(): void
    {
        $this->assertSame(302, $this->get('/allowance-types')->status);
    }

    public function test_attach_allowance_shows_on_employee_page_and_toggle(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $res = $this->post("/employees/$emp/allowances", [
            'allowance_type_id' => (string) $this->typeId('Hazard pay'), 'amount_per_cutoff' => '3000',
        ]);
        $this->assertSame(302, $res->status);
        $body = $this->get("/employees/$emp")->body;
        $this->assertStringContainsString('Hazard pay', $body);
        $this->assertStringContainsString('₱3,000.00', $body);

        $aid = (int) $this->pdo->query('SELECT id FROM employee_allowances')->fetchColumn();
        $this->post("/employee-allowances/$aid/toggle");
        $this->assertSame(0, (int) $this->pdo->query('SELECT active FROM employee_allowances')->fetchColumn());
        $this->assertStringContainsString('Activate', $this->get("/employees/$emp")->body);
        $this->post("/employee-allowances/$aid/toggle");
        $this->assertSame(1, (int) $this->pdo->query('SELECT active FROM employee_allowances')->fetchColumn());
    }

    public function test_attach_validates_amount_and_type(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $res = $this->post("/employees/$emp/allowances", [
            'allowance_type_id' => (string) $this->typeId('Hazard pay'), 'amount_per_cutoff' => '-1',
        ]);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('Amount must be zero or more', $res->body);
        $res = $this->post("/employees/$emp/allowances", ['allowance_type_id' => '9999', 'amount_per_cutoff' => '10']);
        $this->assertSame(422, $res->status);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM employee_allowances')->fetchColumn());
    }

    public function test_same_active_type_cannot_be_attached_twice(): void
    {
        $this->login();
        $emp = $this->makeEmployee();
        $rice = (string) $this->typeId('Rice subsidy');
        $this->assertSame(302, $this->post("/employees/$emp/allowances", ['allowance_type_id' => $rice, 'amount_per_cutoff' => '1500'])->status);
        $res = $this->post("/employees/$emp/allowances", ['allowance_type_id' => $rice, 'amount_per_cutoff' => '1500']);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('already has an active Rice subsidy allowance', $res->body);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM employee_allowances')->fetchColumn());

        // Once the first is deactivated, a new one may be attached; re-activating the old one is then 422.
        $first = (int) $this->pdo->query('SELECT id FROM employee_allowances')->fetchColumn();
        $this->post("/employee-allowances/$first/toggle");
        $this->assertSame(302, $this->post("/employees/$emp/allowances", ['allowance_type_id' => $rice, 'amount_per_cutoff' => '1000'])->status);
        $res = $this->post("/employee-allowances/$first/toggle");
        $this->assertSame(422, $res->status);
        $this->assertSame(0, (int) $this->pdo->query("SELECT active FROM employee_allowances WHERE id = $first")->fetchColumn());
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM employee_allowances WHERE active = 1')->fetchColumn());

        // Another employee may have the same type.
        $this->post('/employees/new', ['employee_no' => 'E-002', 'last_name' => 'Reyes', 'first_name' => 'Ben',
            'monthly_salary' => '30000', 'active' => '1']);
        $emp2 = (int) $this->pdo->query("SELECT id FROM employees WHERE employee_no = 'E-002'")->fetchColumn();
        $this->assertSame(302, $this->post("/employees/$emp2/allowances", ['allowance_type_id' => $rice, 'amount_per_cutoff' => '1500'])->status);
    }

    public function test_create_and_edit_type(): void
    {
        $this->login();
        $this->assertSame(302, $this->post('/allowance-types/new', ['name' => 'Transport', 'taxable' => '', 'monthly_exempt_cap' => '1000'])->status);
        $this->assertStringContainsString('Transport', $this->get('/allowance-types')->body);
        $id = $this->typeId('Transport');
        $this->assertSame(302, $this->post("/allowance-types/$id/edit", ['name' => 'Transport2', 'taxable' => '1', 'monthly_exempt_cap' => ''])->status);
        $this->assertStringContainsString('Transport2', $this->get('/allowance-types')->body);
    }

    public function test_type_validation(): void
    {
        $this->login();
        $res = $this->post('/allowance-types/new', ['name' => '', 'monthly_exempt_cap' => '']);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('Name is required', $res->body);
        $res = $this->post('/allowance-types/new', ['name' => 'Hazard pay', 'monthly_exempt_cap' => '']);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('already exists', $res->body);
        $res = $this->post('/allowance-types/new', ['name' => 'X', 'monthly_exempt_cap' => '-3']);
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('Exempt cap must be zero or more', $res->body);
    }

    public function test_type_name_escaped(): void
    {
        $this->login();
        $this->post('/allowance-types/new', ['name' => '<b>x</b>', 'monthly_exempt_cap' => '']);
        $body = $this->get('/allowance-types')->body;
        $this->assertStringNotContainsString('<b>x</b>', $body);
        $this->assertStringContainsString('&lt;b&gt;', $body);
    }
}
