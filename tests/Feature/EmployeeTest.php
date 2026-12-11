<?php
declare(strict_types=1);

namespace Payroll\Tests\Feature;

use Payroll\Tests\AppTestCase;

final class EmployeeTest extends AppTestCase
{
    private function valid(array $o = []): array
    {
        return $o + [
            'employee_no' => 'E-001', 'last_name' => 'Cruz', 'first_name' => 'Ana',
            'position' => 'Nurse', 'department' => 'ER', 'tin' => '', 'sss_no' => '',
            'philhealth_no' => '', 'pagibig_no' => '', 'monthly_salary' => '30000.00',
            'minimum_wage_earner' => '', 'date_hired' => '2024-01-15', 'active' => '1',
        ];
    }

    public function test_guest_redirected(): void
    {
        $res = $this->get('/employees');
        $this->assertSame(302, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
    }

    public function test_staff_creates_employee(): void
    {
        $this->login();
        $res = $this->post('/employees/new', $this->valid());
        $this->assertSame(302, $res->status);
        $list = $this->get('/employees');
        $this->assertStringContainsString('E-001', $list->body);
        $this->assertStringContainsString('Cruz', $list->body);
        $this->assertStringContainsString('₱30,000.00', $list->body);
    }

    public function test_salary_must_be_positive(): void
    {
        $this->login();
        foreach (['0', '-5', 'abc', ''] as $bad) {
            $res = $this->post('/employees/new', $this->valid(['monthly_salary' => $bad]));
            $this->assertSame(422, $res->status);
            $this->assertStringContainsString('Monthly salary must be greater than zero', $res->body);
            $this->assertStringContainsString('value="E-001"', $res->body);
        }
    }

    public function test_duplicate_employee_no_rejected(): void
    {
        $this->login();
        $this->post('/employees/new', $this->valid());
        $res = $this->post('/employees/new', $this->valid());
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('already in use', $res->body);
    }

    public function test_index_hides_inactive_unless_all(): void
    {
        $this->login();
        $this->post('/employees/new', $this->valid());
        $this->post('/employees/new', $this->valid(['employee_no' => 'E-002', 'last_name' => 'Gone', 'active' => '']));
        $this->assertStringNotContainsString('Gone', $this->get('/employees')->body);
        $this->assertStringContainsString('Gone', $this->get('/employees?all=1')->body);
    }

    public function test_edit_updates_employee(): void
    {
        $this->login();
        $this->post('/employees/new', $this->valid());
        $id = (int) $this->pdo->query('SELECT id FROM employees')->fetchColumn();
        $res = $this->post("/employees/$id/edit", $this->valid(['last_name' => 'Reyes', 'monthly_salary' => '31000']));
        $this->assertSame(302, $res->status);
        $this->assertStringContainsString('Reyes', $this->get("/employees/$id")->body);
        $this->assertSame(422, $this->post("/employees/$id/edit", $this->valid(['monthly_salary' => '0']))->status);
    }

    public function test_output_is_escaped(): void
    {
        $this->login();
        $this->post('/employees/new', $this->valid(['last_name' => '<script>alert(1)</script>']));
        $id = (int) $this->pdo->query('SELECT id FROM employees')->fetchColumn();
        foreach (['/employees', "/employees/$id", "/employees/$id/edit"] as $p) {
            $body = $this->get($p)->body;
            $this->assertStringNotContainsString('<script>alert', $body);
            $this->assertStringContainsString('&lt;script&gt;', $body);
        }
    }

    public function test_unknown_employee_404(): void
    {
        $this->login();
        $this->assertSame(404, $this->get('/employees/999')->status);
    }
}
