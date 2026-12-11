<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Brick\Math\BigDecimal;
use InvalidArgumentException;
use Payroll\Calc\PayInputs;
use Payroll\Calc\PayslipCalculator;
use Payroll\Calc\PayslipResult;
use Payroll\Calc\RateSettings;
use PHPUnit\Framework\TestCase;

final class PayslipCalculatorTest extends TestCase
{
    private function run30k(array $extra = [], int $cutoff = 1): PayslipResult
    {
        return PayslipCalculator::compute(new PayInputs(
            BigDecimal::of('30000'),
            $cutoff,
            RateSettings::defaults(),
            ...$extra,
        ));
    }

    public function testWorkedExample(): void
    {
        $r = $this->run30k();
        $this->assertSame('15000.00', (string) $r->basicPay);
        $this->assertSame('750.00', (string) $r->sssEe);
        $this->assertSame('375.00', (string) $r->philhealthEe);
        $this->assertSame('100.00', (string) $r->pagibigEe);
        $this->assertSame('13775.00', (string) $r->taxableIncome);
        $this->assertSame('503.70', (string) $r->withholdingTax);
        $this->assertSame('13271.30', (string) $r->netPay);
    }

    public function testAbsenceAndLate(): void
    {
        $r = $this->run30k(['daysAbsent' => '1', 'minutesLate' => 30]);
        $this->assertSame('1379.31', (string) $r->absenceDeduction);
        $this->assertSame('86.21', (string) $r->lateDeduction);
    }

    public function testPremiums(): void
    {
        $r = $this->run30k(['hours' => ['ORDINARY:ND' => '8', 'ORDINARY:OT' => '2']]);
        $this->assertSame('568.96', (string) $r->premiumsTotal);
        $this->assertSame(['ORDINARY:ND', 'ORDINARY:OT'], array_keys($r->premiumLines));
    }

    public function testRegularHoliday(): void
    {
        $r = $this->run30k(['hours' => ['REGULAR_HOLIDAY:REGULAR' => '8']]);
        $this->assertSame('16379.31', (string) $r->grossTaxable);
    }

    public function testInvalidHourKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->run30k(['hours' => ['BOGUS:OT' => '1']]);
    }

    public function testAllowanceSplit(): void
    {
        $r = $this->run30k(['allowances' => [
            ['name' => 'Rice', 'amount' => '1500', 'taxable' => false, 'monthlyCap' => '2000'],
        ]]);
        $this->assertSame('1000.00', (string) $r->nonTaxable);
        $this->assertSame('15500.00', (string) $r->grossTaxable);
        $this->assertSame('1000.00', (string) $r->allowanceLines['Rice']['exempt']);
        $this->assertSame('500.00', (string) $r->allowanceLines['Rice']['taxable']);
    }

    public function testLoanCappedAtBalance(): void
    {
        $base = $this->run30k();
        $r = $this->run30k(['loans' => [
            ['loanId' => 5, 'label' => 'SSS', 'amortization' => '1000', 'balance' => '700'],
        ]]);
        $this->assertSame('700.00', (string) $r->loansTotal);
        $this->assertSame('700.00', (string) $r->loanLines[5]);
        $this->assertSame('700.00', (string) $base->netPay->minus($r->netPay));
    }

    public function testMinimumWageEarner(): void
    {
        $r = $this->run30k(['minimumWageEarner' => true]);
        $this->assertSame('0.00', (string) $r->withholdingTax);
        $this->assertSame('750.00', (string) $r->sssEe);
        $this->assertSame('375.00', (string) $r->philhealthEe);
    }

    public function testNetNotClamped(): void
    {
        $r = $this->run30k(['otherDeductions' => '20000']);
        $this->assertTrue($r->netPay->isNegative());
    }

    public function testLeaveConversionAndOtherEarnings(): void
    {
        $r = $this->run30k(['leaveDays' => '12', 'otherTaxableEarnings' => '100']);
        $this->assertSame('100.00', (string) $r->otherTaxableEarnings);
        $this->assertSame('13793.10', (string) $r->leaveExempt);
        $this->assertSame('2758.62', (string) $r->leaveTaxable);
    }

    public function testThirteenthTaxableExcessIsTaxedButNeverPaid(): void
    {
        $base = $this->run30k([], 2);
        $r = $this->run30k(['thirteenthTaxableExcess' => '30000'], 2);
        $this->assertSame('30000.00', (string) $r->thirteenthTaxableExcess);
        $this->assertSame('0.00', (string) $base->thirteenthTaxableExcess);
        $this->assertSame((string) $base->grossTaxable, (string) $r->grossTaxable);
        $this->assertSame((string) $base->otherTaxableEarnings, (string) $r->otherTaxableEarnings);
        $this->assertSame((string) $base->taxableIncome->plus('30000'), (string) $r->taxableIncome);
        $this->assertTrue($r->withholdingTax->isGreaterThan($base->withholdingTax));
        $extraTax = $r->withholdingTax->minus($base->withholdingTax);
        $this->assertSame((string) $base->netPay->minus($extraTax), (string) $r->netPay);
        $this->assertSame('30000.00', $r->toArray()['thirteenthTaxableExcess']);
        $this->assertSame('30000.00', (string) PayslipResult::fromArray($r->toArray())->thirteenthTaxableExcess);
        // Snapshots stored before this field existed read as zero.
        $old = $base->toArray();
        unset($old['thirteenthTaxableExcess']);
        $this->assertSame('0.00', (string) PayslipResult::fromArray($old)->thirteenthTaxableExcess);
        $this->expectException(InvalidArgumentException::class);
        $this->run30k(['thirteenthTaxableExcess' => '-1'], 2);
    }

    public function testRoundTrip(): void
    {
        $r = $this->run30k([
            'daysAbsent' => '1', 'minutesLate' => 30,
            'hours' => ['ORDINARY:ND_OT' => '1', 'REST_DAY:REGULAR' => '4'],
            'allowances' => [['name' => 'Rice', 'amount' => '1500', 'taxable' => false, 'monthlyCap' => '2000']],
            'loans' => [['loanId' => 5, 'label' => 'SSS', 'amortization' => '1000', 'balance' => '700']],
        ], 2);
        $copy = PayslipResult::fromArray($r->toArray());
        $this->assertEquals($r->toArray(), $copy->toArray());
        $this->assertIsString($r->toArray()['netPay']);
        $this->assertSame('1000.00', $r->toArray()['allowanceLines']['Rice']['exempt']);
    }

    public function testOddShareSplitsAcrossCutoffs(): void
    {
        $mk = fn (int $c) => PayslipCalculator::compute(new PayInputs(
            BigDecimal::of('30010'), $c, RateSettings::defaults(),
        ));
        $this->assertSame('375.13', (string) $mk(1)->philhealthEe);
        $this->assertSame('375.12', (string) $mk(2)->philhealthEe);
    }

    public function testRejectsBadCutoff(): void
    {
        foreach ([0, 3, -1] as $c) {
            try {
                $this->run30k([], $c);
                $this->fail("cutoff $c accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRejectsNegativeInputs(): void
    {
        $bad = [
            ['daysAbsent' => '-1'], ['minutesLate' => -5],
            ['otherTaxableEarnings' => '-1'], ['otherDeductions' => '-1'],
        ];
        foreach ($bad as $extra) {
            try {
                $this->run30k($extra);
                $this->fail('accepted ' . json_encode($extra));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['0', '-100'] as $sal) {
            try {
                PayslipCalculator::compute(new PayInputs(BigDecimal::of($sal), 1, RateSettings::defaults()));
                $this->fail("salary $sal accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
