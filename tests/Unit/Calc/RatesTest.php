<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Payroll\Calc\DayType;
use Payroll\Calc\HourKind;
use Payroll\Calc\Money;
use Payroll\Calc\Rates;
use Payroll\Calc\RateSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RatesTest extends TestCase
{
    public static function cases(): array
    {
        return [
            ['ORDINARY', 'REGULAR', '8', '0.00'],
            ['ORDINARY', 'OT', '2', '431.03'],
            ['REST_DAY', 'REGULAR', '8', '1793.10'],
            ['REST_DAY', 'OT', '2', '582.76'],
            ['SPECIAL', 'REGULAR', '8', '413.79'],
            ['SPECIAL_REST', 'REGULAR', '8', '2068.97'],
            ['REGULAR_HOLIDAY', 'REGULAR', '8', '1379.31'],
            ['REGULAR_HOLIDAY', 'OT', '2', '896.55'],
            ['REGULAR_HOLIDAY_REST', 'REGULAR', '8', '3586.21'],
            ['DOUBLE_HOLIDAY', 'REGULAR', '8', '2758.62'],
            ['DOUBLE_HOLIDAY_REST', 'REGULAR', '8', '5379.31'],
            ['ORDINARY', 'ND', '8', '137.93'],
            ['REGULAR_HOLIDAY', 'ND', '8', '275.86'],
            ['ORDINARY', 'ND_OT', '2', '43.10'],
        ];
    }

    #[DataProvider('cases')]
    public function testPremiumPay(string $day, string $kind, string $hours, string $expected): void
    {
        $pay = Rates::premiumPay(
            RateSettings::defaults(),
            Money::of('30000'),
            DayType::from($day),
            HourKind::from($kind),
            Money::of($hours),
        );
        self::assertSame($expected, (string) $pay);
    }

    public function testDailyAndHourlyAreUnrounded(): void
    {
        $r = RateSettings::defaults();
        self::assertSame('1379.3103', (string) Rates::daily($r, Money::of('30000'))->toScale(4, RoundingMode::DOWN));
        self::assertGreaterThanOrEqual(10, Rates::hourly($r, Money::of('30000'))->getScale());
    }

    public function testFactor365TreatsRestDayAsAlreadyInMonthlyPay(): void
    {
        $r = RateSettings::defaults()->with(['dailyRateFactor' => 365]);
        $hourly = Rates::hourly($r, Money::of('30000'));
        $expected = Money::round($hourly->multipliedBy('0.30')->multipliedBy(8));
        $pay = Rates::premiumPay($r, Money::of('30000'), DayType::REST_DAY, HourKind::REGULAR, BigDecimal::of(8));
        self::assertSame((string) $expected, (string) $pay);
    }

    public function testEditedHolidayRate(): void
    {
        $r = RateSettings::defaults()->with(['dayRates.REGULAR_HOLIDAY.rate' => '2.50']);
        $pay = Rates::premiumPay($r, Money::of('30000'), DayType::REGULAR_HOLIDAY, HourKind::REGULAR, BigDecimal::of(8));
        self::assertSame('2068.97', (string) $pay);
    }

    public function testNegativeHoursRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rates::premiumPay(RateSettings::defaults(), Money::of('30000'), DayType::ORDINARY, HourKind::OT, BigDecimal::of(-1));
    }

    public function testEnumHelpers(): void
    {
        self::assertTrue(DayType::SPECIAL_REST->isRestDay());
        self::assertFalse(DayType::DOUBLE_HOLIDAY->isRestDay());
        self::assertSame('Night differential – OT', HourKind::ND_OT->label());
        self::assertSame('Regular hours', HourKind::REGULAR->label());
        self::assertCount(8, DayType::cases());
        foreach (DayType::cases() as $d) {
            self::assertNotSame('', $d->label());
            self::assertContains($d->value, RateSettings::DAY_TYPES);
        }
    }
}
