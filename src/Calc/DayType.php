<?php
declare(strict_types=1);

namespace Payroll\Calc;

enum DayType: string
{
    case ORDINARY = 'ORDINARY';
    case REST_DAY = 'REST_DAY';
    case SPECIAL = 'SPECIAL';
    case SPECIAL_REST = 'SPECIAL_REST';
    case REGULAR_HOLIDAY = 'REGULAR_HOLIDAY';
    case REGULAR_HOLIDAY_REST = 'REGULAR_HOLIDAY_REST';
    case DOUBLE_HOLIDAY = 'DOUBLE_HOLIDAY';
    case DOUBLE_HOLIDAY_REST = 'DOUBLE_HOLIDAY_REST';

    public function isRestDay(): bool
    {
        return match ($this) {
            self::REST_DAY, self::SPECIAL_REST, self::REGULAR_HOLIDAY_REST, self::DOUBLE_HOLIDAY_REST => true,
            default => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ORDINARY => 'Ordinary day',
            self::REST_DAY => 'Rest day',
            self::SPECIAL => 'Special non-working day',
            self::SPECIAL_REST => 'Special non-working day on rest day',
            self::REGULAR_HOLIDAY => 'Regular holiday',
            self::REGULAR_HOLIDAY_REST => 'Regular holiday on rest day',
            self::DOUBLE_HOLIDAY => 'Double holiday',
            self::DOUBLE_HOLIDAY_REST => 'Double holiday on rest day',
        };
    }
}
