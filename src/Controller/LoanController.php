<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use Payroll\Calc\Money;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\LoanRepo;
use Payroll\View;

final class LoanController
{
    private const LOCKED = 'This loan is closed or already has payroll deductions, so it cannot be edited. Close it and add a new loan instead.';

    public function __construct(
        private readonly LoanRepo $loans,
        private readonly EmployeeRepo $employees,
        private readonly EmployeeController $employeePage,
    ) {
    }

    public function store(Request $req, array $p): Response
    {
        $emp = $this->employees->find((int) $p['id']);
        if ($emp === null) {
            return Response::html('Not Found', 404);
        }
        [$data, $errors] = $this->validate($req->body);
        if ($errors) {
            return $this->employeePage->showPage($emp, [], 422, [], $errors, $req->body);
        }
        $this->loans->create(['employee_id' => (int) $emp['id']] + $data);

        return Response::redirect('/employees/' . $emp['id']);
    }

    public function edit(Request $req, array $p): Response
    {
        $loan = $this->loans->find((int) $p['id']);
        if ($loan === null) {
            return Response::html('Not Found', 404);
        }
        if (!$this->loans->isEditable((int) $loan['id'])) {
            return $this->form($loan, $loan, [self::LOCKED], 409);
        }

        return $this->form($loan, $loan, [], 200);
    }

    public function update(Request $req, array $p): Response
    {
        $loan = $this->loans->find((int) $p['id']);
        if ($loan === null) {
            return Response::html('Not Found', 404);
        }
        if (!$this->loans->isEditable((int) $loan['id'])) {
            return $this->form($loan, $req->body, [self::LOCKED], 409);
        }
        [$data, $errors] = $this->validate($req->body);
        if ($errors) {
            return $this->form($loan, $req->body, $errors, 422);
        }
        if (!$this->loans->update((int) $loan['id'], $data)) {
            return $this->form($loan, $req->body, [self::LOCKED], 409);
        }

        return Response::redirect('/employees/' . $loan['employee_id']);
    }

    public function close(Request $req, array $p): Response
    {
        $loan = $this->loans->find((int) $p['id']);
        if ($loan === null) {
            return Response::html('Not Found', 404);
        }
        $this->loans->close((int) $loan['id']);

        return Response::redirect('/employees/' . $loan['employee_id']);
    }

    /** @param list<string> $errors */
    private function form(array $loan, array $values, array $errors, int $status): Response
    {
        $emp = $this->employees->find((int) $loan['employee_id']);

        return Response::html(View::render('loans/edit', [
            'title' => 'Edit loan', 'loan' => $loan, 'emp' => $emp, 'v' => $values, 'errors' => $errors,
            'loanKinds' => LoanRepo::KINDS, 'locked' => $status === 409,
        ]), $status);
    }

    private function decimal(string $s): ?BigDecimal
    {
        return preg_match('/^-?\d+(\.\d+)?$/', $s) ? BigDecimal::of($s) : null;
    }

    /** @return array{0:array,1:list<string>} */
    private function validate(array $in): array
    {
        $errors = [];
        $str = static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '';
        $kind = $str($in['kind'] ?? '');
        if (!array_key_exists($kind, LoanRepo::KINDS)) {
            $errors[] = 'Choose a loan kind.';
        }
        $principal = $this->decimal($str($in['principal'] ?? ''));
        if ($principal === null || !$principal->isPositive()) {
            $errors[] = 'Principal must be greater than zero.';
            $principal = null;
        }
        $amort = $this->decimal($str($in['amortization_per_cutoff'] ?? ''));
        if ($amort === null || !$amort->isPositive()) {
            $errors[] = 'Amortization per cutoff must be greater than zero.';
        } elseif ($principal !== null && Money::round($amort)->isGreaterThan(Money::round($principal))) {
            $errors[] = 'Amortization per cutoff cannot exceed the principal.';
        }
        $start = $str($in['start_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        if ($d === false || $d->format('Y-m-d') !== $start) {
            $errors[] = 'Start date must be a valid date (YYYY-MM-DD).';
        }

        $data = [
            'kind' => $kind,
            'principal' => $principal !== null ? (string) Money::round($principal) : '0.00',
            'amortization_per_cutoff' => $amort !== null && $amort->isPositive() ? (string) Money::round($amort) : '0.00',
            'start_date' => $start,
        ];

        return [$data, $errors];
    }
}
