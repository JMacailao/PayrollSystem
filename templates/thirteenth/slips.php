<?php declare(strict_types=1); /** @var array $run */ /** @var list<array> $lines */ /** @var string $company */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= e('13th-month pay ' . $run['year'] . ' - ' . $company) ?></title>
<style>
@page { size: A4; margin: 15mm; }
body{font-family:system-ui,sans-serif;color:#222;margin:1rem}
.slip{max-width:40rem;margin:0 auto 2rem;border:1px solid #999;padding:1rem;page-break-after:always;break-after:page}
.slip:last-of-type{page-break-after:auto;break-after:auto}
.slip table{width:100%;border-collapse:collapse}
.slip td{padding:.25rem 0}
.slip td.amt{text-align:right}
.slip tr.total td{border-top:1px solid #222;font-weight:bold}
.draft-banner{border:3px solid #b00;color:#b00;font-size:1.4rem;font-weight:bold;text-align:center;padding:.4rem;margin-bottom:.8rem;letter-spacing:.1em}
@media print { .no-print{display:none} body{margin:0} .slip{border:none;margin:0;max-width:none} .draft-banner{display:block;-webkit-print-color-adjust:exact;print-color-adjust:exact} }
</style>
</head>
<body>
<p class="no-print"><button type="button" onclick="window.print()">Print</button> <a href="/thirteenth/<?= e((string) $run['year']) ?>">Back</a></p>
<?php foreach ($lines as $l): ?>
<div class="slip">
<?php if ($run['status'] !== 'finalized'): ?>
<div class="draft-banner">DRAFT – NOT FINAL</div>
<?php endif; ?>
<h2><?= e($company) ?></h2>
<h3>13th-month pay <?= e((string) $run['year']) ?></h3>
<p>Employee: <?= e((string) $l['employee_no']) ?> <?= e($l['name']) ?><br>Release date: <?= e((string) $run['release_date']) ?></p>
<table>
<tr><td>Basic salary earned</td><td class="amt"><?= e(peso($l['basic_earned'])) ?></td></tr>
<tr><td>Projected (cutoffs not yet finalized)</td><td class="amt"><?= e(peso($l['projected'])) ?></td></tr>
<tr><td>Tax-free part</td><td class="amt"><?= e(peso($l['tax_free'])) ?></td></tr>
<tr><td>Taxable part (taxed in the December 16–31 payroll, not paid again)</td><td class="amt"><?= e(peso($l['taxable_excess'])) ?></td></tr>
<tr class="total"><td>13th-month pay</td><td class="amt"><?= e(peso($l['amount'])) ?></td></tr>
</table>
</div>
<?php endforeach; ?>
</body>
</html>
