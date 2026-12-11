<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use InvalidArgumentException;
use Payroll\Calc\Money;
use Payroll\Calc\RateSettings;
use Payroll\Calc\Splits;
use PHPUnit\Framework\TestCase;

final class SplitsTest extends TestCase
{
    private function pair(array $s): array
    {
        return [(string) $s['exempt'], (string) $s['taxable']];
    }

    public function testAllowanceNonTaxableWithCap(): void
    {
        self::assertSame(['1000.00', '500.00'], $this->pair(Splits::allowance(Money::of('1500'), false, Money::of('2000'))));
        self::assertSame(['1000.00', '0.00'], $this->pair(Splits::allowance(Money::of('1000'), false, Money::of('2000'))));
    }

    public function testAllowanceTaxableType(): void
    {
        self::assertSame(['0.00', '3000.00'], $this->pair(Splits::allowance(Money::of('3000'), true, null)));
    }

    public function testAllowanceNullCapAllExempt(): void
    {
        self::assertSame(['750.00', '0.00'], $this->pair(Splits::allowance(Money::of('750'), false, null)));
    }

    public function testAllowanceNegativeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Splits::allowance(Money::of('-1'), true, null);
    }

    public function testLeaveConversion(): void
    {
        $r = RateSettings::defaults();
        $m = Money::of('30000');
        self::assertSame(['4137.93', '0.00'], $this->pair(Splits::leaveConversion($r, $m, Money::of('3'), Money::of('0'))));
        self::assertSame(['1379.31', '2758.62'], $this->pair(Splits::leaveConversion($r, $m, Money::of('3'), Money::of('9'))));
        self::assertSame(['0.00', '2758.62'], $this->pair(Splits::leaveConversion($r, $m, Money::of('2'), Money::of('12'))));
    }

    public function testLeaveNegativeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Splits::leaveConversion(RateSettings::defaults(), Money::of('30000'), Money::of('-1'), Money::of('0'));
    }

    public function testLoanDeduction(): void
    {
        self::assertSame('700.00', (string) Splits::loanDeduction(Money::of('1000'), Money::of('700')));
        self::assertSame('0.00', (string) Splits::loanDeduction(Money::of('1000'), Money::of('0')));
        self::assertSame('1000.00', (string) Splits::loanDeduction(Money::of('1000'), Money::of('5000')));
        self::assertSame('0.00', (string) Splits::loanDeduction(Money::of('1000'), Money::of('-5')));
    }
}
