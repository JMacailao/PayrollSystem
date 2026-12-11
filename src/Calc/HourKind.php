<?php
declare(strict_types=1);

namespace Payroll\Calc;

enum HourKind: string
{
    case REGULAR = 'REGULAR';
    case OT = 'OT';
    case ND = 'ND';
    case ND_OT = 'ND_OT';

    public function label(): string
    {
        return match ($this) {
            self::REGULAR => 'Regular hours',
            self::OT => 'Overtime',
            self::ND => 'Night differential',
            self::ND_OT => 'Night differential – OT',
        };
    }
}
