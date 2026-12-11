<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Payroll\Calc\Money;
use Payroll\Calc\RateSettings;
use Payroll\Calc\WithholdingTax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WithholdingTaxTest extends TestCase
{
    public static function cases(): array
    {
        return [
            ['0', '0.00'], ['10417', '0.00'], ['13775', '503.70'], ['16667', '937.50'],
            ['20000', '1604.10'], ['33333', '4270.70'], ['100000', '21770.80'], ['400000', '115104.15'],
            ['-5', '0.00'],
        ];
    }

    #[DataProvider('cases')]
    public function testDefaultBrackets(string $taxable, string $expected): void
    {
        $tax = WithholdingTax::semiMonthly(RateSettings::defaults(), Money::of($taxable));
        self::assertSame($expected, (string) $tax);
    }

    public function testMinimumWageEarnerIsExempt(): void
    {
        $tax = WithholdingTax::semiMonthly(RateSettings::defaults(), Money::of('50000'), true);
        self::assertSame('0.00', (string) $tax);
    }

    public function testCustomBrackets(): void
    {
        $r = RateSettings::fromArray([...RateSettings::defaults()->toArray(),
            'taxBrackets' => [['0', '0', '0'], ['10000', '0', '0.10']]]);
        self::assertSame('500.00', (string) WithholdingTax::semiMonthly($r, Money::of('15000')));
    }
}
