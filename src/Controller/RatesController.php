<?php
declare(strict_types=1);

namespace Payroll\Controller;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Payroll\Calc\RateSettings;
use Payroll\Http\Request;
use Payroll\Http\Response;
use Payroll\Repo\SettingsRepo;
use Payroll\View;

final class RatesController
{
    private const EXTRA_BRACKET_ROWS = 2;

    private const SSS_PERCENT = ['eeRate', 'erRate'];
    private const SSS_AMOUNT = ['mscMin', 'mscMax', 'mscStep', 'ecLow', 'ecHigh', 'ecThreshold'];
    private const PH_PERCENT = ['rate'];
    private const PH_AMOUNT = ['floor', 'ceiling'];
    private const PI_PERCENT = ['eeRateLow', 'eeRate', 'erRate'];
    private const PI_AMOUNT = ['lowThreshold', 'salaryCap'];

    /** @param \Closure():int $userId id of the logged-in user */
    public function __construct(private readonly SettingsRepo $settings, private readonly \Closure $userId)
    {
    }

    public function edit(): Response
    {
        return $this->page($this->valuesFrom($this->settings->rates()), null, 200);
    }

    public function update(Request $req): Response
    {
        try {
            $rates = RateSettings::fromArray($this->toSettingsArray($req->body));
        } catch (InvalidArgumentException $e) {
            return $this->page($this->valuesFromInput($req->body), $e->getMessage(), 422);
        }
        $this->settings->saveRates($rates, ($this->userId)());

        return Response::redirect('/rates');
    }

    private function page(array $v, ?string $error, int $status): Response
    {
        return Response::html(View::render('rates/edit', [
            'title' => 'Rates', 'v' => $v, 'error' => $error,
        ]), $status);
    }

    /** Decimal rate to the percent text shown on screen: 2.00 -> "200", 0.125 -> "12.5". */
    private function pct(BigDecimal $d): string
    {
        return $this->plain($d->multipliedBy(100));
    }

    private function plain(BigDecimal $d): string
    {
        if ($d->isZero()) {
            return '0';
        }
        $d = $d->stripTrailingZeros();

        return (string) ($d->getScale() < 0 ? $d->toScale(0) : $d);
    }

    /** Settings -> flat form values (percent fields in percent). */
    private function valuesFrom(RateSettings $r): array
    {
        $v = [
            'dailyRateFactor' => (string) $r->dailyRateFactor,
            'ndRate' => $this->pct($r->ndRate),
            'day' => [], 'sss' => [], 'philhealth' => [], 'pagibig' => [], 'tax' => [],
            'leaveExemptDaysPerYear' => $this->plain($r->leaveExemptDaysPerYear),
            'thirteenthExemptCap' => $this->plain($r->thirteenthExemptCap),
        ];
        foreach ($r->dayRates as $type => $row) {
            $v['day'][$type] = ['rate' => $this->pct($row['rate']), 'otRate' => $this->pct($row['otRate'])];
        }
        foreach ($r->sss as $k => $d) {
            $v['sss'][$k] = in_array($k, self::SSS_PERCENT, true) ? $this->pct($d) : $this->plain($d);
        }
        foreach ($r->philhealth as $k => $d) {
            $v['philhealth'][$k] = in_array($k, self::PH_PERCENT, true) ? $this->pct($d) : $this->plain($d);
        }
        foreach ($r->pagibig as $k => $d) {
            $v['pagibig'][$k] = in_array($k, self::PI_PERCENT, true) ? $this->pct($d) : $this->plain($d);
        }
        foreach ($r->taxBrackets as $b) {
            $v['tax'][] = ['over' => $this->plain($b[0]), 'baseTax' => $this->plain($b[1]), 'rate' => $this->pct($b[2])];
        }
        for ($i = 0; $i < self::EXTRA_BRACKET_ROWS; $i++) {
            $v['tax'][] = ['over' => '', 'baseTax' => '', 'rate' => ''];
        }

        return $v;
    }

    /** Raw submitted text as flat form values, so a failed save shows what was typed. */
    private function valuesFromInput(array $in): array
    {
        $s = static fn (mixed $x): string => is_scalar($x) ? trim((string) $x) : '';
        $v = $this->valuesFrom(RateSettings::defaults());
        foreach (['dailyRateFactor', 'ndRate', 'leaveExemptDaysPerYear', 'thirteenthExemptCap'] as $k) {
            $v[$k] = $s($in[$k] ?? '');
        }
        foreach ($v['day'] as $type => $_) {
            foreach (['rate', 'otRate'] as $k) {
                $v['day'][$type][$k] = $s($in['day'][$type][$k] ?? '');
            }
        }
        foreach (['sss', 'philhealth', 'pagibig'] as $g) {
            foreach ($v[$g] as $k => $_) {
                $v[$g][$k] = $s($in[$g][$k] ?? '');
            }
        }
        $v['tax'] = [];
        $rows = is_array($in['tax'] ?? null) ? array_values($in['tax']) : [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $v['tax'][] = ['over' => $s($row['over'] ?? ''), 'baseTax' => $s($row['baseTax'] ?? ''), 'rate' => $s($row['rate'] ?? '')];
        }
        while (count($v['tax']) < 6 + self::EXTRA_BRACKET_ROWS) {
            $v['tax'][] = ['over' => '', 'baseTax' => '', 'rate' => ''];
        }

        return $v;
    }

    /**
     * Form input -> RateSettings::fromArray input (percent -> decimal). Throws
     * InvalidArgumentException for empty / non-numeric text; every other rule is
     * left to RateSettings::fromArray.
     */
    private function toSettingsArray(array $in): array
    {
        $amount = fn (mixed $x, string $label): string => $this->number($x, $label, false);
        $percent = fn (mixed $x, string $label): string => $this->number($x, $label, true);

        $out = [
            'dailyRateFactor' => trim((string) ($in['dailyRateFactor'] ?? '')),
            'ndRate' => $percent($in['ndRate'] ?? null, 'ndRate'),
            'dayRates' => [],
            'leaveExemptDaysPerYear' => $amount($in['leaveExemptDaysPerYear'] ?? null, 'leaveExemptDaysPerYear'),
            'thirteenthExemptCap' => $amount($in['thirteenthExemptCap'] ?? null, 'thirteenthExemptCap'),
        ];
        if ($out['dailyRateFactor'] === '') {
            throw new InvalidArgumentException('dailyRateFactor is required');
        }
        foreach (RateSettings::DAY_TYPES as $type) {
            $row = $in['day'][$type] ?? null;
            $row = is_array($row) ? $row : [];
            $out['dayRates'][$type] = [
                'rate' => $percent($row['rate'] ?? null, "dayRates.$type.rate"),
                'otRate' => $percent($row['otRate'] ?? null, "dayRates.$type.otRate"),
            ];
        }
        $groups = [
            'sss' => [self::SSS_PERCENT, self::SSS_AMOUNT],
            'philhealth' => [self::PH_PERCENT, self::PH_AMOUNT],
            'pagibig' => [self::PI_PERCENT, self::PI_AMOUNT],
        ];
        foreach ($groups as $g => [$pcts, $amts]) {
            $raw = is_array($in[$g] ?? null) ? $in[$g] : [];
            foreach ($pcts as $k) {
                $out[$g][$k] = $percent($raw[$k] ?? null, "$g.$k");
            }
            foreach ($amts as $k) {
                $out[$g][$k] = $amount($raw[$k] ?? null, "$g.$k");
            }
        }

        $out['taxBrackets'] = [];
        $rows = is_array($in['tax'] ?? null) ? array_values($in['tax']) : [];
        foreach ($rows as $i => $row) {
            $row = is_array($row) ? $row : [];
            $over = trim((string) ($row['over'] ?? ''));
            $base = trim((string) ($row['baseTax'] ?? ''));
            $rate = trim((string) ($row['rate'] ?? ''));
            if ($over === '' && $base === '' && $rate === '') {
                continue;
            }
            $n = count($out['taxBrackets']);
            $out['taxBrackets'][] = [
                $amount($over, "taxBrackets.$n.over"),
                $amount($base, "taxBrackets.$n.baseTax"),
                $percent($rate, "taxBrackets.$n.rate"),
            ];
        }

        return $out;
    }

    /** Plain decimal text; percent text is divided by 100 exactly. */
    private function number(mixed $x, string $label, bool $percent): string
    {
        $s = is_scalar($x) ? trim((string) $x) : '';
        if ($s === '') {
            throw new InvalidArgumentException("$label is required");
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $s) !== 1) {
            throw new InvalidArgumentException("$label is not a valid number");
        }
        $d = BigDecimal::of($s);

        return (string) ($percent ? $d->dividedBy('100', $d->getScale() + 2, RoundingMode::UNNECESSARY) : $d);
    }
}
