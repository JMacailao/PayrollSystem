<?php declare(strict_types=1); /** @var array $emp */ /** @var array $attached */ /** @var array $types */ /** @var array $errors */ /** @var array $old */ ?>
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
