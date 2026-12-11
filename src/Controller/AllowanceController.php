<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use Payroll\Calc\Money;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\AllowanceRepo;
use Payroll\View;

final class AllowanceController
{
    public function __construct(private readonly AllowanceRepo $allowances)
    {
    }

    public function index(): Response
    {
        return Response::html(View::render('allowance-types/index', [
            'title' => 'Allowance types', 'types' => $this->allowances->types(),
        ]));
    }

    public function create(): Response
    {
        return $this->form(['taxable' => '1'], [], null);
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = $this->validate($req->body, null);
        if ($errors) {
            return $this->form($req->body, $errors, null, 422);
        }
        $this->allowances->createType($data);

        return Response::redirect('/allowance-types');
    }

    public function edit(Request $req, array $p): Response
    {
        $t = $this->allowances->findType((int) $p['id']);
        if ($t === null) {
            return Response::html('Not Found', 404);
        }

        return $this->form([
            'name' => $t['name'], 'taxable' => (string) $t['taxable'],
            'monthly_exempt_cap' => $t['monthly_exempt_cap'] === null ? '' : (string) $t['monthly_exempt_cap'],
        ], [], $t);
    }

    public function update(Request $req, array $p): Response
    {
        $t = $this->allowances->findType((int) $p['id']);
        if ($t === null) {
            return Response::html('Not Found', 404);
        }
        [$data, $errors] = $this->validate($req->body, (int) $t['id']);
        if ($errors) {
            return $this->form($req->body, $errors, $t, 422);
        }
        $this->allowances->updateType((int) $t['id'], $data);

        return Response::redirect('/allowance-types');
    }

    private function form(array $values, array $errors, ?array $type, int $status = 200): Response
    {
        return Response::html(View::render('allowance-types/form', [
            'title' => $type === null ? 'New allowance type' : 'Edit allowance type',
            'v' => $values, 'errors' => $errors, 'type' => $type,
        ]), $status);
    }

    /** @return array{0:array,1:list<string>} */
    private function validate(array $in, ?int $selfId): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $errors[] = 'Name is required.';
        } else {
            $other = $this->allowances->findTypeByName($name);
            if ($other !== null && (int) $other['id'] !== $selfId) {
                $errors[] = 'An allowance type with this name already exists.';
            }
        }
        $capIn = trim((string) ($in['monthly_exempt_cap'] ?? ''));
        $cap = null;
        if ($capIn !== '') {
            if (!preg_match('/^-?\d+(\.\d+)?$/', $capIn) || BigDecimal::of($capIn)->isNegative()) {
                $errors[] = 'Exempt cap must be zero or more, or empty.';
            } else {
                $cap = (string) Money::round(BigDecimal::of($capIn));
            }
        }

        return [['name' => $name, 'taxable' => ($in['taxable'] ?? '') === '1' ? 1 : 0, 'monthly_exempt_cap' => $cap], $errors];
    }
}
