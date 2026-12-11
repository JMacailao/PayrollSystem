<?php declare(strict_types=1); /** @var array $v */ /** @var array $errors */ /** @var ?array $emp */
$action = $emp === null ? '/employees/new' : '/employees/' . $emp['id'] . '/edit';
$f = fn (string $k): string => e((string) ($v[$k] ?? ''));
?>
<h1><?= e($title) ?></h1>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<form method="post" action="<?= e($action) ?>">
<?= csrf_field() ?>
<label>Employee no. <input name="employee_no" value="<?= $f('employee_no') ?>" required></label>
<label>Last name <input name="last_name" value="<?= $f('last_name') ?>" required></label>
<label>First name <input name="first_name" value="<?= $f('first_name') ?>" required></label>
<label>Position <input name="position" value="<?= $f('position') ?>"></label>
<label>Department <input name="department" value="<?= $f('department') ?>"></label>
<label>TIN <input name="tin" value="<?= $f('tin') ?>"></label>
<label>SSS no. <input name="sss_no" value="<?= $f('sss_no') ?>"></label>
<label>PhilHealth no. <input name="philhealth_no" value="<?= $f('philhealth_no') ?>"></label>
<label>Pag-IBIG no. <input name="pagibig_no" value="<?= $f('pagibig_no') ?>"></label>
<label>Monthly salary <input name="monthly_salary" inputmode="decimal" value="<?= $f('monthly_salary') ?>" required></label>
<label>Date hired <input type="date" name="date_hired" value="<?= $f('date_hired') ?>"></label>
<label><input type="checkbox" name="minimum_wage_earner" value="1"<?= ($v['minimum_wage_earner'] ?? '') == '1' ? ' checked' : '' ?>> Minimum wage earner</label>
<label><input type="checkbox" name="active" value="1"<?= ($v['active'] ?? '') == '1' ? ' checked' : '' ?>> Active</label>
<button type="submit">Save</button>
</form>
<p><a href="/employees">Back to employees</a></p>
