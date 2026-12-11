<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use PDO;
use Payroll\Calc\Money;
use Payroll\Calc\PayslipResult;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\PayrollEntryRepo;
use Payroll\View;

/** Printable payslips and the payroll register CSV, built only from the stored result snapshot. */
final class OutputController
{
    /** CSV column => PayslipResult property (money columns, in order). */
    private const REGISTER = [
        'basic' => 'basicPay', 'absence' => 'absenceDeduction', 'late' => 'lateDeduction',
        'premiums' => 'premiumsTotal', 'allowances_taxable' => 'allowancesTaxable', 'leave_taxable' => 'leaveTaxable',
        'other_earnings' => 'otherTaxableEarnings', 'gross_taxable' => 'grossTaxable', 'non_taxable' => 'nonTaxable',
        'sss_ee' => 'sssEe', 'philhealth_ee' => 'philhealthEe', 'pagibig_ee' => 'pagibigEe',
        'tax' => 'withholdingTax', 'loans' => 'loansTotal', 'other_deductions' => 'otherDeductions', 'net' => 'netPay',
        'sss_er' => 'sssEr', 'sss_ec' => 'sssEc', 'philhealth_er' => 'philhealthEr', 'pagibig_er' => 'pagibigEr',
        // Taxable only (already paid on the 13th-month slip): not part of gross or net.
        'thirteenth_taxable_excess' => 'thirteenthTaxableExcess',
    ];

    private PayPeriodRepo $periods;
    private PayrollEntryRepo $entries;

    public function __construct(PDO $pdo)
    {
        $this->periods = new PayPeriodRepo($pdo);
        $this->entries = new PayrollEntryRepo($pdo);
    }

    public function single(Request $req, array $p): Response
    {
        $entry = $this->entries->find((int) $p['entryId']);
        $slip = $entry === null ? null : self::slip($entry);
        if ($slip === null) {
            return $this->notFound();
        }
        $slip['draft'] = !$this->periods->isFinalized((int) $entry['pay_period_id']);

        return Response::html(View::renderPartial('payslips/single', ['slip' => $slip]));
    }

    public function batch(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);
        if ($period === null) {
            return $this->notFound();
        }
        $draft = $period['status'] !== PayPeriodRepo::FINALIZED;
        $slips = [];
        foreach ($this->entries->forPeriod((int) $period['id']) as $e) {
            $slip = self::slip($e);
            if ($slip !== null) {
                $slips[] = $slip + ['draft' => $draft];
            }
        }

        return Response::html(View::renderPartial('payslips/batch', ['period' => $period, 'slips' => $slips]));
    }

    public function register(Request $req, array $p): Response
    {
        $period = $this->periods->find((int) $p['id']);
        if ($period === null) {
            return $this->notFound();
        }
        $totals = array_fill_keys(array_keys(self::REGISTER), BigDecimal::zero());
        $body = csv_line(['employee_no', 'name', ...array_keys(self::REGISTER)]);
        foreach ($this->entries->forPeriod((int) $period['id']) as $e) {
            $slip = self::slip($e);
            if ($slip === null) {
                continue;
            }
            $row = [csv_cell($slip['employee']['employee_no']), csv_cell($slip['employee']['name'])];
            foreach (self::REGISTER as $col => $prop) {
                $v = $slip['result']->$prop;
                $totals[$col] = $totals[$col]->plus($v);
                $row[] = (string) Money::round($v);
            }
            $body .= csv_line($row);
        }
        $body .= csv_line(['TOTAL', '', ...array_map(static fn (BigDecimal $v): string => (string) Money::round($v), array_values($totals))]);

        $suffix = $period['status'] === PayPeriodRepo::FINALIZED ? '' : '-DRAFT';

        return Response::csv('payroll-register-' . $period['start_date'] . $suffix . '.csv', $body);
    }

    /**
     * Decoded snapshot of a computed entry, or null when it was never computed.
     *
     * @return null|array{entryId:int,result:PayslipResult,employee:array,period:array,loans:array}
     */
    private static function slip(array $entry): ?array
    {
        if ($entry['result'] === null) {
            return null;
        }
        $snap = json_decode((string) $entry['result'], true);
        if (!is_array($snap) || !isset($snap['payslip'])) {
            return null;
        }

        return [
            'entryId' => (int) $entry['id'],
            'result' => PayslipResult::fromArray($snap['payslip']),
            'employee' => $snap['employee'], 'period' => $snap['period'], 'loans' => $snap['loans'] ?? [],
        ];
    }

    private function notFound(): Response
    {
        return Response::html('Not Found', 404);
    }
}
