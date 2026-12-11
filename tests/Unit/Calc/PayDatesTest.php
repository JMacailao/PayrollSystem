<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use DateTimeImmutable;
use InvalidArgumentException;
use Payroll\Calc\PayDates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PayDatesTest extends TestCase
{
    public static function cases(): array
    {
        return [
            ['2026-12-01', [], '2026-12-15'],
            ['2026-11-01', [], '2026-11-13'],
            ['2026-08-01', [], '2026-08-14'],
            ['2026-11-16', [], '2026-11-30'],
            ['2026-05-16', [], '2026-05-29'],
            ['2027-02-16', [], '2027-02-26'],
            ['2028-02-16', [], '2028-02-29'],
            ['2026-12-16', ['2026-12-30'], '2026-12-29'],
            ['2026-11-01', ['2026-11-13'], '2026-11-12'],
        ];
    }

    #[DataProvider('cases')]
    public function testPayDate(string $start, array $holidays, string $expected): void
    {
        $d = PayDates::payDate(new DateTimeImmutable($start), $holidays);
        self::assertSame($expected, $d->format('Y-m-d'));
    }

    public function testNeverWeekendFor2026To2030(): void
    {
        for ($y = 2026; $y <= 2030; $y++) {
            for ($m = 1; $m <= 12; $m++) {
                foreach ([1, 16] as $day) {
                    $start = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $day));
                    $dow = (int) PayDates::payDate($start, [])->format('N');
                    self::assertLessThanOrEqual(5, $dow, $start->format('Y-m-d'));
                }
            }
        }
    }

    public function testPeriodEnd(): void
    {
        self::assertSame('2026-12-15', PayDates::periodEnd(new DateTimeImmutable('2026-12-01'))->format('Y-m-d'));
        self::assertSame('2026-12-31', PayDates::periodEnd(new DateTimeImmutable('2026-12-16'))->format('Y-m-d'));
        self::assertSame('2027-02-28', PayDates::periodEnd(new DateTimeImmutable('2027-02-16'))->format('Y-m-d'));
        self::assertSame('2028-02-29', PayDates::periodEnd(new DateTimeImmutable('2028-02-16'))->format('Y-m-d'));
    }

    public function testInvalidStartDayThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PayDates::payDate(new DateTimeImmutable('2026-12-05'), []);
    }

    public function testInvalidStartDayThrowsForPeriodEnd(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PayDates::periodEnd(new DateTimeImmutable('2026-12-05'));
    }
}
