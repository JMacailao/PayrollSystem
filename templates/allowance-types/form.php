<?php declare(strict_types=1); /** @var array $v */ /** @var array $errors */ /** @var ?array $type */
$action = $type === null ? '/allowance-types/new' : '/allowance-types/' . $type['id'] . '/edit';
?>
<h1><?= e($title) ?></h1>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<form method="post" action="<?= e($action) ?>">
<?= csrf_field() ?>
<label>Name <input name="name" value="<?= e((string) ($v['name'] ?? '')) ?>" required></label>
<label><input type="checkbox" name="taxable" value="1"<?= ($v['taxable'] ?? '') == '1' ? ' checked' : '' ?>> Taxable</label>
<label>Monthly exempt cap (blank for none) <input name="monthly_exempt_cap" inputmode="decimal" value="<?= e((string) ($v['monthly_exempt_cap'] ?? '')) ?>"></label>
<button type="submit">Save</button>
</form>
<p><a href="/allowance-types">Back to allowance types</a></p>
