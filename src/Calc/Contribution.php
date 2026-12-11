<?php
declare(strict_types=1);

namespace Payroll\Calc;

use Brick\Math\BigDecimal;

final readonly class Contribution
{
    public function __construct(
        public BigDecimal $employee,
        public BigDecimal $employer,
        public BigDecimal $ec,
    ) {
    }
}
