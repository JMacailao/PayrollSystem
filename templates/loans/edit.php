<?php declare(strict_types=1); /** @var array $loan */ /** @var ?array $emp */ /** @var array $v */ /** @var list<string> $errors */ /** @var array $loanKinds */ /** @var bool $locked */
$f = static fn (string $k): string => e(is_scalar($v[$k] ?? null) ? (string) $v[$k] : '');
$back = '/employees/' . $loan['employee_id'];
?>
<h1>Edit loan<?= $emp === null ? '' : ' – ' . e($emp['last_name'] . ', ' . $emp['first_name']) ?></h1>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<?php if (!$locked): ?>
<p>Saving resets the balance to the principal.</p>
<form method="post" action="/loans/<?= e((string) $loan['id']) ?>/edit">
<?= csrf_field() ?>
<label>Kind
<select name="kind">
<?php foreach ($loanKinds as $k => $label): ?>
<option value="<?= e((string) $k) ?>"<?= (string) ($v['kind'] ?? '') === (string) $k ? ' selected' : '' ?>><?= e((string) $label) ?></option>
<?php endforeach; ?>
</select></label>
<label>Principal <input name="principal" inputmode="decimal" value="<?= $f('principal') ?>" required></label>
<label>Amortization per cutoff <input name="amortization_per_cutoff" inputmode="decimal" value="<?= $f('amortization_per_cutoff') ?>" required></label>
<label>Start date <input type="date" name="start_date" value="<?= $f('start_date') ?>" required></label>
<button type="submit">Save loan</button>
</form>
<?php endif; ?>
<p><a href="<?= e($back) ?>">Back to employee</a></p>
