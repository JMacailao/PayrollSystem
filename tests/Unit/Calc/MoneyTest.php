<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit\Calc;

use Brick\Math\BigDecimal;
use Payroll\Calc\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_rounds_half_up(): void
    {
        $this->assertSame('862.07', (string) Money::round('862.065'));
    }

    public function test_accepts_int_and_string(): void
    {
        $this->assertSame('5.00', (string) Money::round(5));
        $this->assertSame('1.01', (string) Money::round('1.005'));
    }

    public function test_rejects_float(): void
    {
        $this->expectException(\TypeError::class);
        Money::of(1.5);
    }

    public function test_zero(): void
    {
        $this->assertSame('0.00', (string) Money::round(Money::zero()));
    }

    public function test_money_and_peso_formatting(): void
    {
        $this->assertSame('13,271.30', money('13271.3'));
        $this->assertSame('13,271.30', money(BigDecimal::of('13271.295')));
        $this->assertSame('₱13,271.30', peso('13271.30'));
        $this->assertSame('-₱1,000.00', peso('-1000'));
        $this->assertSame('-1,000.00', money('-1000'));
        $this->assertSame('₱0.00', peso('0'));
    }
}
