<?php declare(strict_types=1); /** @var array $period */ /** @var array $rows */ /** @var array $totals */ /** @var list<string> $errors */ /** @var list<array{id:int,label:string}> $addable */
$draft = $period['status'] === 'draft';
$cols = ['grossTaxable', 'nonTaxable', 'contributions', 'withholdingTax', 'loansTotal', 'otherDeductions', 'netPay'];
?>
<h1>Pay period <?= e((string) $period['start_date']) ?> to <?= e((string) $period['end_date']) ?></h1>
<p>Status: <?= e(ucfirst((string) $period['status'])) ?> | Pay date: <?= e((string) $period['pay_date']) ?></p>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<?php if ($draft): ?>
<form method="post" action="/payroll/<?= e((string) $period['id']) ?>/compute" style="display:inline">
<?= csrf_field() ?><button type="submit">Compute all</button>
</form>
<form method="post" action="/payroll/<?= e((string) $period['id']) ?>/finalize" style="display:inline">
<?= csrf_field() ?><button type="submit">Finalize</button>
</form>
<form method="post" action="/payroll/<?= e((string) $period['id']) ?>/delete" style="display:inline" onsubmit="return confirm('Delete this draft pay period and all its entries?')">
<?= csrf_field() ?><button type="submit">Delete period</button>
</form>
<?php endif; ?>
<p><a href="/payroll/<?= e((string) $period['id']) ?>/payslips">Print all payslips</a> |
<a href="/payroll/<?= e((string) $period['id']) ?>/register.csv">Download register (CSV)</a></p>
<table>
<thead><tr><th>Employee</th><th>Gross taxable</th><th>Non-taxable</th><th>Contributions (EE)</th><th>Tax</th><th>Loans</th><th>Other deductions</th><th>Net</th><th></th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
<td><?= e($r['no']) ?> <?= e($r['name']) ?></td>
<?php if ($r['cols'] === null): ?>
<td colspan="7">Not computed</td>
<?php else: foreach ($cols as $c): ?>
<td><?= e(peso($r['cols'][$c])) ?></td>
<?php endforeach; endif; ?>
<td><?php if ($r['cols'] !== null): ?><a href="/payslips/<?= e((string) $r['id']) ?>">Print payslip</a><?php endif; ?><?php if ($draft): ?> <a href="/payroll/entries/<?= e((string) $r['id']) ?>">Edit</a>
<form method="post" action="/payroll/entries/<?= e((string) $r['id']) ?>/remove" style="display:inline" onsubmit="return confirm('Remove this employee from the pay period?')">
<?= csrf_field() ?><button type="submit">Remove</button>
</form><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody>
<tfoot>
<tr><th>Total</th>
<?php foreach ($cols as $c): ?><th><?= e(peso($totals[$c])) ?></th><?php endforeach; ?>
<th></th></tr>
</tfoot>
</table>
<?php if ($draft && $addable !== []): ?>
<form method="post" action="/payroll/<?= e((string) $period['id']) ?>/employees">
<?= csrf_field() ?>
<label>Add employee
<select name="employee_id">
<?php foreach ($addable as $a): ?>
<option value="<?= e((string) $a['id']) ?>"><?= e($a['label']) ?></option>
<?php endforeach; ?>
</select></label>
<button type="submit">Add employee</button>
</form>
<?php endif; ?>
<p><a href="/payroll">Back to pay periods</a></p>
