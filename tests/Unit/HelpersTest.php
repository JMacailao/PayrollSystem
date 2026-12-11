<?php
declare(strict_types=1);

namespace Payroll\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    #[DataProvider('cells')]
    public function test_csv_cell_neutralises_formula_triggers(string $in, string $out): void
    {
        $this->assertSame($out, csv_cell($in));
    }

    public static function cells(): array
    {
        return [
            'equals' => ['=SUM(1)', "'=SUM(1)"],
            'plus' => ['+1', "'+1"],
            'minus' => ['-1', "'-1"],
            'at' => ['@cmd', "'@cmd"],
            'tab' => ["\tx", "'\tx"],
            'cr' => ["\rx", "'\rx"],
            'plain name' => ['Cruz, Ana', 'Cruz, Ana'],
            'inner equals' => ['A=B', 'A=B'],
            'empty' => ['', ''],
        ];
    }

    public function test_csv_line_quotes_per_rfc_4180(): void
    {
        $this->assertSame("a,\"b,c\",\"d\"\"e\",\"f\ng\",,1.00\r\n", csv_line(['a', 'b,c', 'd"e', "f\ng", '', '1.00']));
        $this->assertSame("'=SUM(1),-5.00\r\n", csv_line([csv_cell('=SUM(1)'), '-5.00']));
    }
}
