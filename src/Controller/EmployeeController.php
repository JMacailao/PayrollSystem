<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use Payroll\Calc\Money;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\AllowanceRepo;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\LoanRepo;
use Payroll\View;

final class EmployeeController
{
    public function __construct(private readonly EmployeeRepo $employees, private readonly AllowanceRepo $allowances, private readonly LoanRepo $loans)
    {
    }

    public function index(Request $req): Response
    {
        $all = ($req->query['all'] ?? '') === '1';

        return Response::html(View::render('employees/index', [
            'title' => 'Employees', 'employees' => $this->employees->all($all), 'showAll' => $all,
        ]));
    }

    public function create(): Response
    {
        return $this->form(['active' => '1'], [], null);
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = $this->validate($req->body, null);
        if ($errors) {
            return $this->form($req->body, $errors, null, 422);
        }
        $id = $this->employees->create($data);

        return Response::redirect('/employees/' . $id);
    }

    public function show(Request $req, array $p): Response
    {
        $emp = $this->employees->find((int) $p['id']);

        return $emp === null ? $this->notFound() : $this->showPage($emp, [], 200);
    }

    public function edit(Request $req, array $p): Response
    {
        $emp = $this->employees->find((int) $p['id']);

        return $emp === null ? $this->notFound() : $this->form($emp, [], $emp);
    }

    public function update(Request $req, array $p): Response
    {
        $emp = $this->employees->find((int) $p['id']);
        if ($emp === null) {
            return $this->notFound();
        }
        [$data, $errors] = $this->validate($req->body, (int) $emp['id']);
        if ($errors) {
            return $this->form($req->body, $errors, $emp, 422);
        }
        $this->employees->update((int) $emp['id'], $data);

        return Response::redirect('/employees/' . $emp['id']);
    }

    public function attachAllowance(Request $req, array $p): Response
    {
        $emp = $this->employees->find((int) $p['id']);
        if ($emp === null) {
            return $this->notFound();
        }
        $errors = [];
        $typeId = (int) ($req->body['allowance_type_id'] ?? 0);
        $type = $typeId <= 0 ? null : $this->allowances->findType($typeId);
        if ($type === null) {
            $errors[] = 'Choose an allowance type.';
        } elseif ($this->allowances->hasActiveOfType((int) $emp['id'], $typeId)) {
            // The tax-exempt cap applies once per type per cutoff; change or deactivate the existing one.
            $errors[] = self::duplicateMessage((string) $type['name']);
        }
        $amount = $this->decimal((string) ($req->body['amount_per_cutoff'] ?? ''));
        if ($amount === null || $amount->isNegative()) {
            $errors[] = 'Amount must be zero or more.';
        }
        if ($errors) {
            return $this->showPage($emp, $errors, 422, $req->body);
        }
        $this->allowances->attach((int) $emp['id'], $typeId, (string) Money::round($amount));

        return Response::redirect('/employees/' . $emp['id']);
    }

    public function toggleAllowance(Request $req, array $p): Response
    {
        $row = $this->allowances->findAttached((int) $p['id']);
        if ($row === null) {
            return $this->notFound();
        }
        $activate = (int) $row['active'] === 0;
        if ($activate && $this->allowances->hasActiveOfType((int) $row['employee_id'], (int) $row['allowance_type_id'], (int) $row['id'])) {
            $emp = $this->employees->find((int) $row['employee_id']);
            $type = $this->allowances->findType((int) $row['allowance_type_id']);

            return $this->showPage($emp, [self::duplicateMessage((string) ($type['name'] ?? ''))], 422);
        }
        $this->allowances->setActive((int) $row['id'], $activate);

        return Response::redirect('/employees/' . $row['employee_id']);
    }

    public function showPage(array $emp, array $allowErrors, int $status, array $old = [], array $loanErrors = [], array $loanOld = []): Response
    {
        return Response::html(View::render('employees/show', [
            'title' => $emp['last_name'] . ', ' . $emp['first_name'],
            'emp' => $emp,
            'attached' => $this->allowances->forEmployee((int) $emp['id'], false),
            'types' => $this->allowances->types(),
            'errors' => $allowErrors,
            'old' => $old,
            'loans' => $this->loans->forEmployee((int) $emp['id']),
            'loanKinds' => LoanRepo::KINDS,
            'loanErrors' => $loanErrors,
            'loanOld' => $loanOld,
        ]), $status);
    }

    private function form(array $values, array $errors, ?array $emp, int $status = 200): Response
    {
        return Response::html(View::render('employees/form', [
            'title' => $emp === null ? 'New employee' : 'Edit employee',
            'v' => $values, 'errors' => $errors, 'emp' => $emp,
        ]), $status);
    }

    private static function duplicateMessage(string $type): string
    {
        return "This employee already has an active $type allowance. Deactivate it first (the tax-exempt cap applies once per type).";
    }

    private function notFound(): Response
    {
        return Response::html('Not Found', 404);
    }

    private function decimal(string $s): ?BigDecimal
    {
        $s = trim($s);

        return preg_match('/^-?\d+(\.\d+)?$/', $s) ? BigDecimal::of($s) : null;
    }

    /** @return array{0:array,1:list<string>} */
    private function validate(array $in, ?int $selfId): array
    {
        $errors = [];
        $s = fn (string $k): string => trim((string) ($in[$k] ?? ''));

        $no = $s('employee_no');
        if ($no === '') {
            $errors[] = 'Employee no. is required.';
        } else {
            $other = $this->employees->findByNo($no);
            if ($other !== null && (int) $other['id'] !== $selfId) {
                $errors[] = 'Employee no. is already in use.';
            }
        }
        if ($s('last_name') === '') {
            $errors[] = 'Last name is required.';
        }
        if ($s('first_name') === '') {
            $errors[] = 'First name is required.';
        }
        $salary = $this->decimal($s('monthly_salary'));
        if ($salary === null || !$salary->isPositive()) {
            $errors[] = 'Monthly salary must be greater than zero.';
        }
        $hired = $s('date_hired');
        if ($hired !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $hired);
            if ($d === false || $d->format('Y-m-d') !== $hired) {
                $errors[] = 'Date hired must be a valid date (YYYY-MM-DD).';
            }
        }

        $data = [
            'employee_no' => $no, 'last_name' => $s('last_name'), 'first_name' => $s('first_name'),
            'position' => $s('position'), 'department' => $s('department'), 'tin' => $s('tin'),
            'sss_no' => $s('sss_no'), 'philhealth_no' => $s('philhealth_no'), 'pagibig_no' => $s('pagibig_no'),
            'monthly_salary' => $salary !== null && $salary->isPositive() ? (string) Money::round($salary) : '0.00',
            'minimum_wage_earner' => $s('minimum_wage_earner') === '1' ? 1 : 0,
            'date_hired' => $hired === '' ? null : $hired,
            'active' => $s('active') === '1' ? 1 : 0,
        ];

        return [$data, $errors];
    }
}
