<?php
declare(strict_types=1);

use Brick\Math\BigDecimal;
use Payroll\Calc\Money;
use Payroll\View;

if (!function_exists('e')) {
    function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(View::csrfToken()) . '">';
    }

    /** Plain number format, e.g. 13,271.30 (also used for CSV). */
    function money(BigDecimal|string $v): string
    {
        $s = (string) Money::round($v);
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '-');
        [$int, $dec] = explode('.', $s);
        $int = (string) preg_replace('/\B(?=(\d{3})+$)/', ',', $int);

        return ($neg ? '-' : '') . $int . '.' . $dec;
    }

    /**
     * Neutralises spreadsheet formula injection in a CSV text cell: a value starting
     * with =, +, -, @, tab or CR is prefixed with a single quote. Use for text columns
     * only; plain numeric columns (which may be negative) are passed as they are.
     */
    function csv_cell(string $v): string
    {
        return $v !== '' && str_contains("=+-@\t\r", $v[0]) ? "'" . $v : $v;
    }

    /**
     * One RFC 4180 CSV record ending in CRLF. A field is quoted (with "" for ")
     * when it contains a comma, quote, CR or LF.
     *
     * @param list<string> $fields
     */
    function csv_line(array $fields): string
    {
        return implode(',', array_map(static fn (string $f): string => strpbrk($f, ",\"\r\n") === false
            ? $f : '"' . str_replace('"', '""', $f) . '"', $fields)) . "\r\n";
    }

    /** Philippine peso format, e.g. ₱13,271.30 or -₱1,000.00. */
    function peso(BigDecimal|string $v): string
    {
        $m = money($v);

        return str_starts_with($m, '-') ? '-₱' . substr($m, 1) : '₱' . $m;
    }
}
