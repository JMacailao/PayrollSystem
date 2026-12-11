<?php declare(strict_types=1); ?>
<style>
@page { size: A4; margin: 12mm }
body{font-family:system-ui,sans-serif;color:#222;margin:1rem}
.slip{max-width:40rem;margin:0 auto 2rem;border:1px solid #999;padding:1rem}
.slip table{width:100%;border-collapse:collapse}
.slip td,.slip th{padding:.2rem 0;text-align:left}
.slip td.amt{text-align:right}
.slip tr.total td{border-top:1px solid #222;font-weight:bold}
.slip .net{font-size:1.4rem;font-weight:bold;border:2px solid #222;padding:.5rem;margin:1rem 0;display:flex;justify-content:space-between}
.slip .sign{margin-top:3rem;border-top:1px solid #222;width:16rem;padding-top:.2rem}
.note{color:#555;font-size:.85em}
.draft-banner{border:3px solid #b00;color:#b00;font-size:1.4rem;font-weight:bold;text-align:center;padding:.4rem;margin-bottom:.8rem;letter-spacing:.1em}
@media print {
.no-print{display:none}
body{margin:0}
.slip{border:none;margin:0;max-width:none;page-break-after: always;break-after:page}
.slip:last-of-type{page-break-after:auto;break-after:auto}
.draft-banner{display:block;-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
</style>
