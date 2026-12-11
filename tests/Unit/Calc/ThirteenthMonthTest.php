<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Brick\Math\BigDecimal;
use Payroll\Calc\RateSettings;
use Payroll\Calc\ThirteenthMonth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThirteenthMonthTest extends TestCase
{
    #[DataProvider('examples')]
    public function test_amount_and_taxable_excess(string $basicEarned, string $amount, string $excess): void
    {
        $r = ThirteenthMonth::compute(RateSettings::defaults(), BigDecimal::of($basicEarned));
        $this->assertSame($amount, (string) $r['amount']);
        $this->assertSame($excess, (string) $r['taxableExcess']);
    }

    public static function examples(): array
    {
        return [
            'full year 30,000/month' => ['360000', '30000.00', '0.00'],
            'one day absent' => ['358620.69', '29885.06', '0.00'],
            '120,000/month' => ['1440000', '120000.00', '30000.00'],
            'exactly at cap' => ['1080000', '90000.00', '0.00'],
            'nothing earned' => ['0', '0.00', '0.00'],
        ];
    }

    public function test_cap_comes_from_rate_settings(): void
    {
        $r = ThirteenthMonth::compute(RateSettings::defaults()->with(['thirteenthExemptCap' => '25000']), BigDecimal::of('360000'));
        $this->assertSame('30000.00', (string) $r['amount']);
        $this->assertSame('5000.00', (string) $r['taxableExcess']);
    }
}
