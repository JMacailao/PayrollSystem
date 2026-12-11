<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use PDO;
use Payroll\Calc\Money;
use Payroll\Exceptions\PeriodLocked;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\PayPeriodRepo;
use Payroll\Repo\ThirteenthRepo;
use Payroll\Service\PayrollService;
use Payroll\View;

/** 13th-month pay: yearly run screen, finalize, CSV and printable slips. */
final class ThirteenthController
{
    private ThirteenthRepo $runs;

    /** @param callable():int $userId id of the logged-in user */
    public function __construct(private readonly PDO $pdo, private $userId)
    {
        $this->runs = new ThirteenthRepo($pdo);
    }

    public function show(Request $req, array $p): Response
    {
        $year = self::year((string) $p['year']);

        return $year === null ? $this->notFound() : $this->showPage($year, [], 200);
    }

    public function create(Request $req): Response
    {
        $raw = $req->body['year'] ?? '';
        $year = self::year(is_scalar($raw) ? trim((string) $raw) : '');
        if ($year === null) {
            return $this->showPage((int) date('Y'), ['Year must be a four-digit year, e.g. 2026.'], 422);
        }
        try {
            PayrollService::withThirteenthMonth($this->pdo)->createThirteenthRun($year);
        } catch (PeriodLocked) {
            return $this->showPage($year, ["The $year 13th-month run is finalized and cannot be recomputed."], 409);
        }

        return Response::redirect('/thirteenth/' . $year);
    }

    public function finalize(Request $req, array $p): Response
    {
        $run = $this->runs->find((int) $p['id']);
        if ($run === null) {
            return $this->notFound();
        }
        $year = (int) $run['year'];
        try {
            PayrollService::withThirteenthMonth($this->pdo)->finalizeThirteenthRun((int) $run['id'], ($this->userId)());
        } catch (PeriodLocked) {
            return $this->showPage($year, ["The $year 13th-month run is already finalized."], 409);
        }

        return Response::redirect('/thirteenth/' . $year);
    }

    public function csv(Request $req, array $p): Response
    {
        $run = $this->runs->find((int) $p['id']);
        if ($run === null) {
            return $this->notFound();
        }
        [$lines, $totals] = $this->linesAndTotals((int) $run['id']);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['employee_no', 'name', 'basic_earned', 'projected', 'amount', 'taxable_excess'], ',', '"', '');
        foreach ($lines as $l) {
            fputcsv($out, [(string) $l['employee_no'], $l['name'], $l['basic_earned'], $l['projected'], $l['amount'], $l['taxable_excess']], ',', '"', '');
        }
        fputcsv($out, ['TOTAL', '', $totals['basic_earned'], $totals['projected'], $totals['amount'], $totals['taxable_excess']], ',', '"', '');
        rewind($out);
        $body = (string) stream_get_contents($out);
        fclose($out);

        return Response::csv('13th-month-' . $run['year'] . '.csv', $body);
    }

    public function slips(Request $req, array $p): Response
    {
        $run = $this->runs->find((int) $p['id']);
        if ($run === null) {
            return $this->notFound();
        }
        [$lines] = $this->linesAndTotals((int) $run['id']);

        return Response::html(View::renderPartial('thirteenth/slips', ['run' => $run, 'lines' => $lines]));
    }

    private static function year(string $s): ?int
    {
        return preg_match('/^(19|20|21)\d\d$/', $s) ? (int) $s : null;
    }

    /**
     * Lines with name and tax_free (amount − taxable excess), plus column totals.
     *
     * @return array{0:list<array>, 1:array<string,string>}
     */
    private function linesAndTotals(int $runId): array
    {
        $cols = ['basic_earned', 'projected', 'amount', 'tax_free', 'taxable_excess'];
        $totals = array_fill_keys($cols, BigDecimal::zero());
        $lines = [];
        foreach ($this->runs->lines($runId) as $l) {
            $l['name'] = trim($l['last_name'] . ', ' . $l['first_name'], ', ');
            $l['tax_free'] = (string) BigDecimal::of($l['amount'])->minus($l['taxable_excess']);
            foreach ($cols as $c) {
                $totals[$c] = $totals[$c]->plus($l[$c]);
            }
            $lines[] = $l;
        }

        return [$lines, array_map(static fn (BigDecimal $v): string => (string) Money::round($v), $totals)];
    }

    /** @param list<string> $errors */
    private function showPage(int $year, array $errors, int $status): Response
    {
        $run = $this->runs->findByYear($year);
        [$lines, $totals] = $run === null ? [[], []] : $this->linesAndTotals((int) $run['id']);
        $dec16 = (new PayPeriodRepo($this->pdo))->findByStart(sprintf('%04d-12-16', $year));
        $excessMissed = $run !== null && $dec16 !== null && $dec16['status'] === PayPeriodRepo::FINALIZED
            && BigDecimal::of($totals['taxable_excess'] ?? '0')->isPositive()
            && ($run['status'] !== ThirteenthRepo::FINALIZED || $run['finalized_at'] > $dec16['finalized_at']);

        return Response::html(View::render('thirteenth/show', [
            'title' => '13th month ' . $year, 'year' => $year, 'run' => $run, 'lines' => $lines, 'totals' => $totals,
            'errors' => $errors, 'excessMissed' => $excessMissed,
        ]), $status);
    }

    private function notFound(): Response
    {
        return Response::html('Not Found', 404);
    }
}
