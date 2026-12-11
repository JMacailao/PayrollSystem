<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;
use InvalidArgumentException;
use Throwable;

/**
 * Every payroll rate and limit the calculator uses. Immutable; HR edits are
 * applied with with() and stored via toArray() / fromArray().
 */
final readonly class RateSettings
{
    public const DAY_TYPES = [
        'ORDINARY', 'REST_DAY', 'SPECIAL', 'SPECIAL_REST',
        'REGULAR_HOLIDAY', 'REGULAR_HOLIDAY_REST', 'DOUBLE_HOLIDAY', 'DOUBLE_HOLIDAY_REST',
    ];

    private const SSS_KEYS = ['eeRate', 'erRate', 'mscMin', 'mscMax', 'mscStep', 'ecLow', 'ecHigh', 'ecThreshold'];
    private const PHILHEALTH_KEYS = ['rate', 'floor', 'ceiling'];
    private const PAGIBIG_KEYS = ['eeRateLow', 'lowThreshold', 'eeRate', 'erRate', 'salaryCap'];

    /**
     * @param array<string, array{rate: BigDecimal, otRate: BigDecimal}> $dayRates
     * @param array<string, BigDecimal> $sss
     * @param array<string, BigDecimal> $philhealth
     * @param array<string, BigDecimal> $pagibig
     * @param list<array{0: BigDecimal, 1: BigDecimal, 2: BigDecimal}> $taxBrackets [over, baseTax, rate]
     */
    public function __construct(
        public int $dailyRateFactor,
        public BigDecimal $ndRate,
        public array $dayRates,
        public array $sss,
        public array $philhealth,
        public array $pagibig,
        public array $taxBrackets,
        public BigDecimal $leaveExemptDaysPerYear,
        public BigDecimal $thirteenthExemptCap,
    ) {
    }

    public static function defaults(): self
    {
        return self::fromArray([
            'dailyRateFactor' => 261,
            'ndRate' => '0.10',
            'dayRates' => [
                'ORDINARY' => ['rate' => '1.00', 'otRate' => '1.25'],
                'REST_DAY' => ['rate' => '1.30', 'otRate' => '1.69'],
                'SPECIAL' => ['rate' => '1.30', 'otRate' => '1.69'],
                'SPECIAL_REST' => ['rate' => '1.50', 'otRate' => '1.95'],
                'REGULAR_HOLIDAY' => ['rate' => '2.00', 'otRate' => '2.60'],
                'REGULAR_HOLIDAY_REST' => ['rate' => '2.60', 'otRate' => '3.38'],
                'DOUBLE_HOLIDAY' => ['rate' => '3.00', 'otRate' => '3.90'],
                'DOUBLE_HOLIDAY_REST' => ['rate' => '3.90', 'otRate' => '5.07'],
            ],
            'sss' => [
                'eeRate' => '0.05', 'erRate' => '0.10', 'mscMin' => '5000', 'mscMax' => '35000',
                'mscStep' => '500', 'ecLow' => '10', 'ecHigh' => '30', 'ecThreshold' => '15000',
            ],
            'philhealth' => ['rate' => '0.05', 'floor' => '10000', 'ceiling' => '100000'],
            'pagibig' => [
                'eeRateLow' => '0.01', 'lowThreshold' => '1500', 'eeRate' => '0.02',
                'erRate' => '0.02', 'salaryCap' => '10000',
            ],
            'taxBrackets' => [
                ['0', '0', '0'],
                ['10417', '0', '0.15'],
                ['16667', '937.50', '0.20'],
                ['33333', '4270.70', '0.25'],
                ['83333', '16770.70', '0.30'],
                ['333333', '91770.70', '0.35'],
            ],
            'leaveExemptDaysPerYear' => '10',
            'thirteenthExemptCap' => '90000',
        ]);
    }

    /** All numbers as strings (dailyRateFactor as int); safe for json_encode. */
    public function toArray(): array
    {
        $str = static fn (array $m): array => array_map(static fn (BigDecimal $v): string => (string) $v, $m);
        return [
            'dailyRateFactor' => $this->dailyRateFactor,
            'ndRate' => (string) $this->ndRate,
            'dayRates' => array_map($str, $this->dayRates),
            'sss' => $str($this->sss),
            'philhealth' => $str($this->philhealth),
            'pagibig' => $str($this->pagibig),
            'taxBrackets' => array_map($str, $this->taxBrackets),
            'leaveExemptDaysPerYear' => (string) $this->leaveExemptDaysPerYear,
            'thirteenthExemptCap' => (string) $this->thirteenthExemptCap,
        ];
    }

    /** @throws InvalidArgumentException on missing key, bad or negative number, or bad tax brackets */
    public static function fromArray(array $a): self
    {
        $factor = self::need($a, 'dailyRateFactor');
        if (is_string($factor) && preg_match('/^\d+$/', $factor) === 1) {
            $factor = (int) $factor;
        }
        if (!is_int($factor) || $factor <= 0) {
            throw new InvalidArgumentException('dailyRateFactor must be a positive integer');
        }

        $dayRates = [];
        $rawDays = self::need($a, 'dayRates');
        foreach (self::DAY_TYPES as $type) {
            $row = self::need($rawDays, $type, 'dayRates');
            $dayRates[$type] = [
                'rate' => self::num(self::need($row, 'rate', "dayRates.$type"), "dayRates.$type.rate"),
                'otRate' => self::num(self::need($row, 'otRate', "dayRates.$type"), "dayRates.$type.otRate"),
            ];
            foreach (['rate', 'otRate'] as $k) {
                if ($dayRates[$type][$k]->isZero()) {
                    throw new InvalidArgumentException("dayRates.$type.$k must be greater than zero");
                }
            }
        }

        $brackets = [];
        foreach (self::need($a, 'taxBrackets') as $i => $row) {
            if (!is_array($row) || count($row) !== 3) {
                throw new InvalidArgumentException("taxBrackets.$i must be [over, baseTax, rate]");
            }
            $row = array_values($row);
            $brackets[] = [
                self::num($row[0], "taxBrackets.$i.over"),
                self::num($row[1], "taxBrackets.$i.baseTax"),
                self::num($row[2], "taxBrackets.$i.rate"),
            ];
        }
        $brackets = array_values($brackets);
        if ($brackets === [] || !$brackets[0][0]->isZero()) {
            throw new InvalidArgumentException('taxBrackets must start at 0');
        }
        for ($i = 1, $n = count($brackets); $i < $n; $i++) {
            if (!$brackets[$i][0]->isGreaterThan($brackets[$i - 1][0])) {
                throw new InvalidArgumentException('taxBrackets must be strictly ascending by over');
            }
        }

        $sss = self::group($a, 'sss', self::SSS_KEYS);
        if (!$sss['mscStep']->isPositive()) {
            throw new InvalidArgumentException('sss.mscStep must be greater than zero');
        }
        if ($sss['mscMin']->isGreaterThan($sss['mscMax'])) {
            throw new InvalidArgumentException('sss.mscMin must not exceed sss.mscMax');
        }
        $philhealth = self::group($a, 'philhealth', self::PHILHEALTH_KEYS);
        if ($philhealth['floor']->isGreaterThan($philhealth['ceiling'])) {
            throw new InvalidArgumentException('philhealth.floor must not exceed philhealth.ceiling');
        }

        return new self(
            $factor,
            self::num(self::need($a, 'ndRate'), 'ndRate'),
            $dayRates,
            $sss,
            $philhealth,
            self::group($a, 'pagibig', self::PAGIBIG_KEYS),
            $brackets,
            self::num(self::need($a, 'leaveExemptDaysPerYear'), 'leaveExemptDaysPerYear'),
            self::num(self::need($a, 'thirteenthExemptCap'), 'thirteenthExemptCap'),
        );
    }

    /**
     * Validated copy with dotted-path overrides, e.g. ['sss.eeRate' => '0.045'],
     * ['dayRates.REGULAR_HOLIDAY.rate' => '2.50'], ['taxBrackets.1.2' => '0.16'].
     *
     * @param array<string, string|int|BigDecimal> $dotted
     */
    public function with(array $dotted): self
    {
        $data = $this->toArray();
        foreach ($dotted as $path => $value) {
            $keys = explode('.', (string) $path);
            $ref = &$data;
            foreach ($keys as $k) {
                if (!is_array($ref) || !array_key_exists($k, $ref)) {
                    throw new InvalidArgumentException("Unknown setting: $path");
                }
                $ref = &$ref[$k];
            }
            if (is_array($ref)) {
                throw new InvalidArgumentException("Setting is not a single value: $path");
            }
            $ref = $value instanceof BigDecimal ? (string) $value : $value;
            unset($ref);
        }
        return self::fromArray($data);
    }

    private static function need(mixed $arr, string $key, string $ctx = ''): mixed
    {
        if (!is_array($arr) || !array_key_exists($key, $arr)) {
            throw new InvalidArgumentException('Missing setting: ' . ($ctx !== '' ? "$ctx.$key" : $key));
        }
        return $arr[$key];
    }

    /** @return array<string, BigDecimal> */
    private static function group(array $a, string $name, array $keys): array
    {
        $raw = self::need($a, $name);
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = self::num(self::need($raw, $k, $name), "$name.$k");
        }
        return $out;
    }

    private static function num(mixed $v, string $label): BigDecimal
    {
        if (is_float($v) || !(is_int($v) || is_string($v) || $v instanceof BigDecimal)) {
            throw new InvalidArgumentException("$label must be a decimal string or integer");
        }
        try {
            $d = Money::of($v);
        } catch (Throwable $e) {
            throw new InvalidArgumentException("$label is not a valid number", 0, $e);
        }
        if ($d->isNegative()) {
            throw new InvalidArgumentException("$label must not be negative");
        }
        return $d;
    }
}
