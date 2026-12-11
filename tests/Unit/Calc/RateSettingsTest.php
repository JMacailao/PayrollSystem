<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Brick\Math\BigDecimal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Payroll\Calc\RateSettings;

final class RateSettingsTest extends TestCase
{
    public function testDefaultsHoldSpecValues(): void
    {
        $d = RateSettings::defaults();
        $this->assertSame(261, $d->dailyRateFactor);
        $this->assertTrue($d->ndRate->isEqualTo('0.10'));
        $this->assertTrue($d->sss['eeRate']->isEqualTo('0.05'));
        $this->assertTrue($d->sss['mscMax']->isEqualTo('35000'));
        $this->assertTrue($d->philhealth['ceiling']->isEqualTo('100000'));
        $this->assertTrue($d->pagibig['salaryCap']->isEqualTo('10000'));
        $this->assertTrue($d->dayRates['REGULAR_HOLIDAY']['rate']->isEqualTo('2.00'));
        $this->assertTrue($d->dayRates['REGULAR_HOLIDAY']['otRate']->isEqualTo('2.60'));
        $this->assertTrue($d->dayRates['SPECIAL']['rate']->isEqualTo('1.30'));
        $this->assertTrue($d->dayRates['DOUBLE_HOLIDAY_REST']['otRate']->isEqualTo('5.07'));
        $this->assertCount(8, $d->dayRates);
        $this->assertCount(6, $d->taxBrackets);
        $b = $d->taxBrackets[3];
        $this->assertTrue($b[0]->isEqualTo('33333'));
        $this->assertTrue($b[1]->isEqualTo('4270.70'));
        $this->assertTrue($b[2]->isEqualTo('0.25'));
        $this->assertTrue($d->leaveExemptDaysPerYear->isEqualTo('10'));
        $this->assertTrue($d->thirteenthExemptCap->isEqualTo('90000'));
    }

    public function testRoundTrip(): void
    {
        $d = RateSettings::defaults();
        $this->assertEquals($d, RateSettings::fromArray($d->toArray()));
        $this->assertEquals($d, RateSettings::fromArray(json_decode(json_encode($d->toArray()), true)));
    }

    public function testToArrayHasNoFloats(): void
    {
        $json = json_encode(RateSettings::defaults()->toArray());
        $this->assertDoesNotMatchRegularExpression('/:-?\d+\.\d+[,}\]]/', $json);
        $arr = RateSettings::defaults()->toArray();
        array_walk_recursive($arr, function ($v) {
            $this->assertTrue(is_string($v) || is_int($v));
        });
    }

    public function testNegativeRejected(): void
    {
        $a = RateSettings::defaults()->toArray();
        $a['sss']['eeRate'] = '-0.05';
        $this->expectException(InvalidArgumentException::class);
        RateSettings::fromArray($a);
    }

    public function testMissingDayTypeRejected(): void
    {
        $a = RateSettings::defaults()->toArray();
        unset($a['dayRates']['DOUBLE_HOLIDAY']);
        $this->expectException(InvalidArgumentException::class);
        RateSettings::fromArray($a);
    }

    public function testMissingKeyRejected(): void
    {
        $a = RateSettings::defaults()->toArray();
        unset($a['philhealth']['rate']);
        $this->expectException(InvalidArgumentException::class);
        RateSettings::fromArray($a);
    }

    public function testBracketsOutOfOrderRejected(): void
    {
        $a = RateSettings::defaults()->toArray();
        [$a['taxBrackets'][1], $a['taxBrackets'][2]] = [$a['taxBrackets'][2], $a['taxBrackets'][1]];
        $this->expectException(InvalidArgumentException::class);
        RateSettings::fromArray($a);
    }

    public function testBracketsMustStartAtZero(): void
    {
        $a = RateSettings::defaults()->toArray();
        array_shift($a['taxBrackets']);
        $this->expectException(InvalidArgumentException::class);
        RateSettings::fromArray($a);
    }

    public function testWithReturnsModifiedCopy(): void
    {
        $d = RateSettings::defaults();
        $n = $d->with(['sss.eeRate' => '0.045', 'dayRates.REGULAR_HOLIDAY.rate' => '2.50', 'taxBrackets.1.2' => '0.16']);
        $this->assertTrue($n->sss['eeRate']->isEqualTo('0.045'));
        $this->assertTrue($n->dayRates['REGULAR_HOLIDAY']['rate']->isEqualTo('2.50'));
        $this->assertTrue($n->taxBrackets[1][2]->isEqualTo('0.16'));
        $this->assertTrue($d->sss['eeRate']->isEqualTo('0.05'));
    }

    public function testWithValidates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RateSettings::defaults()->with(['sss.eeRate' => '-1']);
    }

    public function testWithUnknownPathRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RateSettings::defaults()->with(['sss.bogus' => '1']);
    }

    /** @return array<string, array{0: array, 1: string}> */
    public static function invalidProvider(): array
    {
        $d = RateSettings::defaults()->toArray();
        $mk = static function (callable $f) use ($d): array { $a = $d; $f($a); return $a; };
        return [
            'factor zero' => [$mk(function (&$a) { $a['dailyRateFactor'] = 0; }), 'dailyRateFactor'],
            'mscStep zero' => [$mk(function (&$a) { $a['sss']['mscStep'] = '0'; }), 'sss.mscStep'],
            'msc min > max' => [$mk(function (&$a) { $a['sss']['mscMin'] = '40000'; }), 'sss.mscMin'],
            'floor > ceiling' => [$mk(function (&$a) { $a['philhealth']['floor'] = '200000'; }), 'philhealth.floor'],
            'rate zero' => [$mk(function (&$a) { $a['dayRates']['SPECIAL']['rate'] = '0'; }), 'dayRates.SPECIAL.rate'],
            'otRate zero' => [$mk(function (&$a) { $a['dayRates']['SPECIAL']['otRate'] = '0.00'; }), 'dayRates.SPECIAL.otRate'],
            'float value' => [$mk(function (&$a) { $a['sss']['eeRate'] = 0.05; }), 'sss.eeRate'],
            'non-numeric string' => [$mk(function (&$a) { $a['ndRate'] = 'abc'; }), 'ndRate'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidProvider')]
    public function testInvalidSettingsNameThePath(array $data, string $path): void
    {
        try {
            RateSettings::fromArray($data);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($path, $e->getMessage());
        }
    }
}
