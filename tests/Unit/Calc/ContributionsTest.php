<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Payroll\Calc\Contributions;
use Payroll\Calc\Money;
use Payroll\Calc\RateSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContributionsTest extends TestCase
{
    public static function sssCases(): array
    {
        return [
            '4000' => ['4000', '250.00', '500.00', '10.00'],
            '5250' => ['5250', '275.00', '550.00', '10.00'],
            '14749' => ['14749', '725.00', '1450.00', '10.00'],
            '24749' => ['24749', '1225.00', '2450.00', '30.00'],
            '25000' => ['25000', '1250.00', '2500.00', '30.00'],
            '50000' => ['50000', '1750.00', '3500.00', '30.00'],
        ];
    }

    #[DataProvider('sssCases')]
    public function testSss(string $salary, string $ee, string $er, string $ec): void
    {
        $c = Contributions::sss(RateSettings::defaults(), Money::of($salary));
        self::assertSame($ee, (string) $c->employee);
        self::assertSame($er, (string) $c->employer);
        self::assertSame($ec, (string) $c->ec);
    }

    public static function philhealthCases(): array
    {
        return [['8000', '250.00'], ['30000', '750.00'], ['25555', '638.88'], ['150000', '2500.00']];
    }

    #[DataProvider('philhealthCases')]
    public function testPhilhealth(string $salary, string $share): void
    {
        $c = Contributions::philhealth(RateSettings::defaults(), Money::of($salary));
        self::assertSame($share, (string) $c->employee);
        self::assertSame($share, (string) $c->employer);
        self::assertSame('0.00', (string) $c->ec);
    }

    public static function pagibigCases(): array
    {
        return [['1500', '15.00', '30.00'], ['8000', '160.00', '160.00'], ['30000', '200.00', '200.00']];
    }

    #[DataProvider('pagibigCases')]
    public function testPagibig(string $salary, string $ee, string $er): void
    {
        $c = Contributions::pagibig(RateSettings::defaults(), Money::of($salary));
        self::assertSame($ee, (string) $c->employee);
        self::assertSame($er, (string) $c->employer);
        self::assertSame('0.00', (string) $c->ec);
    }

    public static function periodCases(): array
    {
        return [['1500', 1, '750.00'], ['1500', 2, '750.00'], ['638.93', 1, '319.47'], ['638.93', 2, '319.46']];
    }

    #[DataProvider('periodCases')]
    public function testPeriodShare(string $monthly, int $cutoff, string $expected): void
    {
        self::assertSame($expected, (string) Contributions::periodShare(Money::of($monthly), $cutoff));
    }

    public function testSavedRatesAreUsed(): void
    {
        $r = RateSettings::defaults()->with(['sss.eeRate' => '0.045']);
        self::assertSame('1125.00', (string) Contributions::sss($r, Money::of('25000'))->employee);
    }
}
