<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Payroll\Calc\DayType;
use Payroll\Calc\HourKind;
use Payroll\Exceptions\NegativeNetPay;
use Payroll\Exceptions\PeriodLocked;
use Payroll\Exceptions\ThirteenthMonthPending;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\EmployeeRepo;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\Service\PayrollService;
use Payroll\View;

final class PayrollController
{
    private const TOTAL_FIELDS = ['grossTaxable', 'nonTaxable', 'contributions', 'withholdingTax', 'loansTotal', 'otherDeductions', 'netPay'];

    private PayPeriodRepo $periods;
    private PayrollEntryRepo $entries;
    private EmployeeRepo $employees;

    /** @param callable():int $userId id of the logged-in user */
    public function __construct(private readonly PDO $pdo, private $userId)
    {
        $this->periods = new PayPeriodRepo($pdo);
        $this->entries = new PayrollEntryRepo($pdo);
        $this->employees = new EmployeeRepo($pdo);
    }

    /** The single place the service is built, with the 13th-month taxable-excess hook. */
    private function service(): PayrollService
    {
        return PayrollService::withThirteenthMonth($this->pdo);
    }

    public function index(): Response
    {
        return $this->indexPage([], 200, '');
    }

    public function create(Request $req): Response
    {
        $start = trim((string) ($req->body['start'] ?? ''));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        if ($date === false || $date->format('Y-m-d') !== $start) {
            return $this->indexPage(['Start date must be a valid date (YYYY-MM-DD).'], 422, $start);
        }
        try {
            $id = $this->service()->createPeriod($date);
        } catch (InvalidArgumentException $e) {
            return $this->indexPage([$e->getMessage()], 422, $start);
        }

        return Response::redirect('/payroll/' . $id);
    }

    public function show(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);

        return $period === null ? $this->notFound() : $this->showPage($period, [], 200);
    }

    public function compute(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);
        if ($period === null) {
            return $this->notFound();
        }
        try {
            $this->service()->computePeriod((int) $period['id']);
        } catch (PeriodLocked) {
            return $this->showPage($period, ['This pay period is finalized and cannot be changed.'], 409);
        }

        return Response::redirect('/payroll/' . $period['id']);
    }

    public function finalize(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);
        if ($period === null) {
            return $this->notFound();
        }
        try {
            $this->service()->finalizePeriod((int) $period['id'], ($this->userId)());
        } catch (NegativeNetPay $e) {
            return $this->showPage($period, ['Cannot finalize: negative net pay for ' . implode('; ', $e->getEmployeeNames())], 422);
        } catch (ThirteenthMonthPending $e) {
            return $this->showPage($period, ['Cannot finalize: ' . $e->getMessage()], 422);
        } catch (PeriodLocked) {
            return $this->showPage($period, ['This pay period is already finalized.'], 409);
        }

        return Response::redirect('/payroll/' . $period['id']);
    }

    public function addEmployee(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);
        if ($period === null) {
            return $this->notFound();
        }
        $raw = $req->body['employee_id'] ?? '';
        $employeeId = is_string($raw) && preg_match('/^\d+$/', $raw) ? (int) $raw : 0;
        try {
            $this->service()->addEmployee((int) $period['id'], $employeeId);
        } catch (PeriodLocked) {
            return $this->showPage($period, ['This pay period is finalized and cannot be changed.'], 409);
        } catch (InvalidArgumentException) {
            return $this->showPage($period, ['Choose an active employee who is not yet in this pay period.'], 422);
        }

        return Response::redirect('/payroll/' . $period['id']);
    }

    public function removeEntry(Request $req, array $p): Response
    {
        [$entry, $period] = $this->load((int) $p['id']);
        if ($entry === null) {
            return $this->notFound();
        }
        try {
            $this->service()->removeEntry((int) $entry['id']);
        } catch (PeriodLocked) {
            return $this->showPage($period, ['This pay period is finalized and cannot be changed.'], 409);
        }

        return Response::redirect('/payroll/' . $period['id']);
    }

    public function deletePeriod(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);
        if ($period === null) {
            return $this->notFound();
        }
        try {
            $this->service()->deletePeriod((int) $period['id']);
        } catch (PeriodLocked) {
            return $this->showPage($period, ['This pay period is finalized and cannot be deleted.'], 409);
        }

        return Response::redirect('/payroll');
    }

    public function entry(Request $req, array $p): Response
    {
        [$entry, $period] = $this->load((int) $p['id']);
        if ($entry === null) {
            return $this->notFound();
        }
        if ($period['status'] !== PayPeriodRepo::DRAFT) {
            return $this->forbidden();
        }

        return $this->entryPage($entry, $period, $this->valuesFromEntry($entry), [], 200);
    }

    public function saveEntry(Request $req, array $p): Response
    {
        [$entry, $period] = $this->load((int) $p['id']);
        if ($entry === null) {
            return $this->notFound();
        }
        if ($period['status'] !== PayPeriodRepo::DRAFT) {
            return $this->forbidden();
        }
        [$data, $errors] = $this->validate($req->body);
        if ($errors) {
            return $this->entryPage($entry, $period, $this->valuesFromInput($req->body), $errors, 422);
        }
        try {
            $this->entries->update((int) $entry['id'], $data);
            $this->service()->computeEntry((int) $entry['id']);
        } catch (PeriodLocked) {
            return $this->forbidden();
        }

        return Response::redirect('/payroll/' . $period['id']);
    }

    /** @return array{0:?array,1:?array} entry and its period */
    private function load(int $entryId): array
    {
        $entry = $this->entries->find($entryId);
        $period = $entry === null ? null : $this->periods->find((int) $entry['pay_period_id']);

        return $period === null ? [null, null] : [$entry, $period];
    }

    private function decimal(string $s): ?BigDecimal
    {
        $s = trim($s);
        if ($s === '') {
            return BigDecimal::zero();
        }

        return preg_match('/^\d+(\.\d+)?$/', $s) ? BigDecimal::of($s) : null;
    }

    /** @return array{0:array,1:list<string>} */
    private function validate(array $in): array
    {
        $errors = [];
        $data = [];
        $str = static fn (mixed $v): string => is_scalar($v) ? (string) $v : '';

        $labels = ['days_absent' => 'Days absent', 'leave_days' => 'Leave days converted',
            'other_taxable_earnings' => 'Other taxable earnings', 'other_deductions' => 'Other deductions'];
        foreach ($labels as $f => $label) {
            $d = $this->decimal($str($in[$f] ?? ''));
            if ($d === null) {
                $errors[] = "$label must be a number, zero or more.";
            } else {
                $data[$f] = (string) $d;
            }
        }
        $late = trim($str($in['minutes_late'] ?? ''));
        if ($late === '') {
            $late = '0';
        }
        if (!preg_match('/^\d+$/', $late)) {
            $errors[] = 'Minutes late must be a whole number, zero or more.';
        } else {
            $data['minutes_late'] = (int) $late;
        }
        $data['skip_loans'] = !empty($in['skip_loans']);

        $raw = is_array($in['hours'] ?? null) ? $in['hours'] : [];
        $hours = [];
        $parsed = [];
        foreach (DayType::cases() as $dt) {
            foreach (HourKind::cases() as $k) {
                $key = $dt->value . ':' . $k->value;
                $d = $this->decimal($str($raw[$key] ?? ''));
                if ($d === null) {
                    $errors[] = $dt->label() . ' – ' . $k->label() . ' hours must be a number, zero or more.';
                    $d = BigDecimal::zero();
                }
                $parsed[$key] = $d;
                if ($d->isPositive()) {
                    $hours[$key] = (string) $d;
                }
            }
            $p = fn (HourKind $k): BigDecimal => $parsed[$dt->value . ':' . $k->value];
            if ($p(HourKind::ND)->isGreaterThan($p(HourKind::REGULAR))) {
                $errors[] = $dt->label() . ': night differential hours cannot exceed regular hours.';
            }
            if ($p(HourKind::ND_OT)->isGreaterThan($p(HourKind::OT))) {
                $errors[] = $dt->label() . ': night differential OT hours cannot exceed overtime hours.';
            }
        }
        $data['hours'] = $hours;

        return [$data, $errors];
    }

    private function valuesFromEntry(array $e): array
    {
        $hours = json_decode((string) $e['hours'], true) ?: [];

        return [
            'days_absent' => (string) $e['days_absent'], 'minutes_late' => (string) $e['minutes_late'],
            'leave_days' => (string) $e['leave_days'], 'skip_loans' => (int) $e['skip_loans'] === 1,
            'other_taxable_earnings' => (string) $e['other_taxable_earnings'],
            'other_deductions' => (string) $e['other_deductions'],
            'hours' => array_map('strval', $hours),
        ];
    }

    private function valuesFromInput(array $in): array
    {
        $out = ['skip_loans' => !empty($in['skip_loans']), 'hours' => []];
        foreach (['days_absent', 'minutes_late', 'leave_days', 'other_taxable_earnings', 'other_deductions'] as $f) {
            $out[$f] = is_scalar($in[$f] ?? null) ? (string) $in[$f] : '';
        }
        foreach (is_array($in['hours'] ?? null) ? $in['hours'] : [] as $k => $v) {
            $out['hours'][(string) $k] = is_scalar($v) ? (string) $v : '';
        }

        return $out;
    }

    private function entryPage(array $entry, array $period, array $values, array $errors, int $status): Response
    {
        $emp = $this->employees->find((int) $entry['employee_id']);
        $name = $emp === null ? '' : trim($emp['last_name'] . ', ' . $emp['first_name'], ', ');

        return Response::html(View::render('payroll/entry', [
            'title' => 'Payroll entry', 'entry' => $entry, 'period' => $period, 'employeeName' => $name,
            'v' => $values, 'errors' => $errors,
        ]), $status);
    }

    /** @param list<string> $errors */
    private function showPage(array $period, array $errors, int $status): Response
    {
        $rows = [];
        $totals = array_fill_keys(self::TOTAL_FIELDS, BigDecimal::zero());
        $entries = $this->entries->forPeriod((int) $period['id']);
        $inPeriod = array_fill_keys(array_map(static fn (array $e): int => (int) $e['employee_id'], $entries), true);
        $addable = [];
        if ($period['status'] === PayPeriodRepo::DRAFT) {
            foreach ($this->employees->active() as $emp) {
                if (!isset($inPeriod[(int) $emp['id']])) {
                    $addable[] = ['id' => (int) $emp['id'], 'label' => $emp['employee_no'] . ' ' . trim($emp['last_name'] . ', ' . $emp['first_name'], ', ')];
                }
            }
        }
        foreach ($entries as $e) {
            $name = trim($e['last_name'] . ', ' . $e['first_name'], ', ');
            $res = $e['result'] === null ? null : json_decode((string) $e['result'], true);
            $slip = is_array($res) ? ($res['payslip'] ?? null) : null;
            if ($slip === null) {
                $rows[] = ['id' => (int) $e['id'], 'name' => $name, 'no' => (string) $e['employee_no'], 'cols' => null];
                continue;
            }
            $cols = [
                'grossTaxable' => $slip['grossTaxable'], 'nonTaxable' => $slip['nonTaxable'],
                'contributions' => (string) BigDecimal::of($slip['sssEe'])->plus($slip['philhealthEe'])->plus($slip['pagibigEe']),
                'withholdingTax' => $slip['withholdingTax'], 'loansTotal' => $slip['loansTotal'],
                'otherDeductions' => $slip['otherDeductions'], 'netPay' => $slip['netPay'],
            ];
            foreach ($cols as $k => $v) {
                $totals[$k] = $totals[$k]->plus($v);
            }
            $rows[] = ['id' => (int) $e['id'], 'name' => $name, 'no' => (string) $e['employee_no'], 'cols' => $cols];
        }

        return Response::html(View::render('payroll/show', [
            'title' => 'Pay period', 'period' => $period, 'rows' => $rows,
            'totals' => array_map(static fn (BigDecimal $v): string => (string) $v, $totals), 'errors' => $errors,
            'addable' => $addable,
        ]), $status);
    }

    /** @param list<string> $errors */
    private function indexPage(array $errors, int $status, string $start): Response
    {
        return Response::html(View::render('payroll/index', [
            'title' => 'Payroll', 'periods' => $this->periods->all(), 'errors' => $errors, 'start' => $start,
        ]), $status);
    }

    private function notFound(): Response
    {
        return Response::html('Not Found', 404);
    }

    private function forbidden(): Response
    {
        return Response::html('This pay period is finalized and its entries cannot be edited.', 403);
    }
}
