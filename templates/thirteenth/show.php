<?php declare(strict_types=1); /** @var int $year */ /** @var ?array $run */ /** @var list<array> $lines */ /** @var array<string,string> $totals */ /** @var list<string> $errors */ /** @var bool $excessMissed */
$draft = $run === null || $run['status'] === 'draft';
$cols = ['basic_earned', 'projected', 'amount', 'tax_free', 'taxable_excess'];
?>
<h1>13th-month pay <?= e((string) $year) ?></h1>
<p><a href="/thirteenth/<?= e((string) ($year - 1)) ?>">&larr; <?= e((string) ($year - 1)) ?></a> | <a href="/thirteenth/<?= e((string) ($year + 1)) ?>"><?= e((string) ($year + 1)) ?> &rarr;</a></p>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<?php if ($excessMissed): ?>
<p class="error">Warning: the December 16–31 payroll was finalized before this run, so its taxable excess was not added to that payroll.</p>
<?php endif; ?>
<?php if ($run === null): ?>
<p>No 13th-month run for <?= e((string) $year) ?> yet.</p>
<?php else: ?>
<p>Status: <?= e(ucfirst((string) $run['status'])) ?> | Release date: <?= e((string) $run['release_date']) ?></p>
<?php endif; ?>
<?php if ($draft): ?>
<form method="post" action="/thirteenth" style="display:inline">
<?= csrf_field() ?><input type="hidden" name="year" value="<?= e((string) $year) ?>">
<button type="submit"><?= $run === null ? 'Create run' : 'Recompute' ?></button>
</form>
<?php if ($run !== null): ?>
<form method="post" action="/thirteenth/<?= e((string) $run['id']) ?>/finalize" style="display:inline">
<?= csrf_field() ?><button type="submit">Finalize</button>
</form>
<?php endif; ?>
<?php endif; ?>
<?php if ($run !== null): ?>
<p><a href="/thirteenth/<?= e((string) $run['id']) ?>/csv">Download CSV</a> | <a href="/thirteenth/<?= e((string) $run['id']) ?>/slips">Printable slips</a></p>
<table>
<thead><tr><th>Employee</th><th>Basic earned</th><th>Projected</th><th>13th-month pay</th><th>Tax-free</th><th>Taxable excess</th></tr></thead>
<tbody>
<?php foreach ($lines as $l): ?>
<tr>
<td><?= e((string) $l['employee_no']) ?> <?= e($l['name']) ?></td>
<?php foreach ($cols as $c): ?><td><?= e(peso($l[$c])) ?></td><?php endforeach; ?>
</tr>
<?php endforeach; ?>
</tbody>
<tfoot>
<tr><th>Total</th><?php foreach ($cols as $c): ?><th><?= e(peso($totals[$c])) ?></th><?php endforeach; ?></tr>
</tfoot>
</table>
<p>Basic earned comes from finalized payslips (basic − absence − late); cutoffs not yet finalized are projected at monthly salary / 2. The taxable excess is added to the December 16–31 payroll once this run is finalized.</p>
<?php endif; ?>
