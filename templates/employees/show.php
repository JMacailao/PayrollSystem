<?php declare(strict_types=1); /** @var array $emp */ /** @var array $attached */ /** @var array $types */ /** @var array $errors */ /** @var array $old */ /** @var array $loans */ /** @var array $loanKinds */ /** @var array $loanErrors */ /** @var array $loanOld */ ?>
<h1><?= e($emp['last_name'] . ', ' . $emp['first_name']) ?></h1>
<p><a href="/employees/<?= e((string) $emp['id']) ?>/edit">Edit</a> | <a href="/employees">Back to employees</a></p>
<dl>
<dt>Employee no.</dt><dd><?= e((string) $emp['employee_no']) ?></dd>
<dt>Position</dt><dd><?= e((string) $emp['position']) ?></dd>
<dt>Department</dt><dd><?= e((string) $emp['department']) ?></dd>
<dt>TIN</dt><dd><?= e((string) $emp['tin']) ?></dd>
<dt>SSS no.</dt><dd><?= e((string) $emp['sss_no']) ?></dd>
<dt>PhilHealth no.</dt><dd><?= e((string) $emp['philhealth_no']) ?></dd>
<dt>Pag-IBIG no.</dt><dd><?= e((string) $emp['pagibig_no']) ?></dd>
<dt>Monthly salary</dt><dd><?= e(peso((string) $emp['monthly_salary'])) ?></dd>
<dt>Minimum wage earner</dt><dd><?= (int) $emp['minimum_wage_earner'] === 1 ? 'Yes' : 'No' ?></dd>
<dt>Date hired</dt><dd><?= e((string) ($emp['date_hired'] ?? '')) ?></dd>
<dt>Status</dt><dd><?= (int) $emp['active'] === 1 ? 'Active' : 'Inactive' ?></dd>
</dl>

<h2>Recurring allowances (per cutoff)</h2>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<table>
<thead><tr><th>Type</th><th>Taxable</th><th>Amount per cutoff</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($attached as $a): ?>
<tr>
<td><?= e((string) $a['name']) ?></td>
<td><?= (int) $a['taxable'] === 1 ? 'Yes' : 'No' ?></td>
<td><?= e(peso((string) $a['amount_per_cutoff'])) ?></td>
<td><?= (int) $a['active'] === 1 ? 'Active' : 'Inactive' ?></td>
<td>
<form method="post" action="/employee-allowances/<?= e((string) $a['id']) ?>/toggle">
<?= csrf_field() ?>
<button type="submit"><?= (int) $a['active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h3>Add allowance</h3>
<form method="post" action="/employees/<?= e((string) $emp['id']) ?>/allowances">
<?= csrf_field() ?>
<label>Type
<select name="allowance_type_id">
<?php foreach ($types as $t): ?>
<option value="<?= e((string) $t['id']) ?>"<?= (string) ($old['allowance_type_id'] ?? '') === (string) $t['id'] ? ' selected' : '' ?>><?= e((string) $t['name']) ?></option>
<?php endforeach; ?>
</select></label>
<label>Amount per cutoff <input name="amount_per_cutoff" inputmode="decimal" value="<?= e((string) ($old['amount_per_cutoff'] ?? '')) ?>" required></label>
<button type="submit">Add</button>
</form>

<h2>Loans</h2>
<?php foreach ($loanErrors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<table>
<thead><tr><th>Kind</th><th>Principal</th><th>Amortization per cutoff</th><th>Start date</th><th>Balance</th><th>Status</th><th></th></tr></thead>
<tbody>
<?php foreach ($loans as $l): ?>
<tr>
<td><?= e((string) ($loanKinds[$l['kind']] ?? $l['kind'])) ?></td>
<td><?= e(peso((string) $l['principal'])) ?></td>
<td><?= e(peso((string) $l['amortization_per_cutoff'])) ?></td>
<td><?= e((string) $l['start_date']) ?></td>
<td><?= e(peso((string) $l['balance'])) ?></td>
<td><?= $l['closed_at'] === null ? 'Open' : 'Closed' ?></td>
<td>
<?php if ($l['closed_at'] === null && (int) ($l['deduction_count'] ?? 0) === 0): ?><a href="/loans/<?= e((string) $l['id']) ?>/edit">Edit</a><?php endif; ?>
<?php if ($l['closed_at'] === null): ?>
<form method="post" action="/loans/<?= e((string) $l['id']) ?>/close" style="display:inline" onsubmit="return confirm('Close this loan now (early payoff)? The balance becomes zero.')">
<?= csrf_field() ?><button type="submit">Close loan</button>
</form>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h3>Add loan</h3>
<form method="post" action="/employees/<?= e((string) $emp['id']) ?>/loans">
<?= csrf_field() ?>
<label>Kind
<select name="kind">
<?php foreach ($loanKinds as $k => $label): ?>
<option value="<?= e((string) $k) ?>"<?= (string) ($loanOld['kind'] ?? '') === (string) $k ? ' selected' : '' ?>><?= e((string) $label) ?></option>
<?php endforeach; ?>
</select></label>
<label>Principal <input name="principal" inputmode="decimal" value="<?= e((string) ($loanOld['principal'] ?? '')) ?>" required></label>
<label>Amortization per cutoff <input name="amortization_per_cutoff" inputmode="decimal" value="<?= e((string) ($loanOld['amortization_per_cutoff'] ?? '')) ?>" required></label>
<label>Start date <input type="date" name="start_date" value="<?= e((string) ($loanOld['start_date'] ?? '')) ?>" required></label>
<button type="submit">Add loan</button>
</form>
