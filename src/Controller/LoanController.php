<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use Payroll\Calc\Money;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\LoanRepo;

final class LoanController
{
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

    private function decimal(string $s): ?BigDecimal
    {
        return preg_match('/^-?\d+(\.\d+)?$/', $s) ? BigDecimal::of($s) : null;
    }

    /** @return array{0:array,1:list<string>} */
    private function validate(array $in): array
    {
        $errors = [];
        $kind = (string) ($in['kind'] ?? '');
        if (!array_key_exists($kind, LoanRepo::KINDS)) {
            $errors[] = 'Choose a loan kind.';
        }
        $principal = $this->decimal(trim((string) ($in['principal'] ?? '')));
        if ($principal === null || !$principal->isPositive()) {
            $errors[] = 'Principal must be greater than zero.';
            $principal = null;
        }
        $amort = $this->decimal(trim((string) ($in['amortization_per_cutoff'] ?? '')));
        if ($amort === null || !$amort->isPositive()) {
            $errors[] = 'Amortization per cutoff must be greater than zero.';
        } elseif ($principal !== null && Money::round($amort)->isGreaterThan(Money::round($principal))) {
            $errors[] = 'Amortization per cutoff cannot exceed the principal.';
        }
        $start = trim((string) ($in['start_date'] ?? ''));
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
