<?php declare(strict_types=1); /** @var int $year */ /** @var array $holidays */ /** @var array $old */ /** @var array $errors */ ?>
<h1>Holidays <?= e((string) $year) ?></h1>
<form method="get" action="/holidays">
<label>Year <input name="year" inputmode="numeric" value="<?= e((string) $year) ?>"></label>
<button type="submit">Show</button>
</form>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<table>
<thead><tr><th>Date</th><th>Name</th><th>Type</th><th></th></tr></thead>
<tbody>
<?php foreach ($holidays as $h): ?>
<tr>
<td><?= e((string) $h['date']) ?></td>
<td><?= e((string) $h['name']) ?></td>
<td><?= e(ucfirst((string) $h['type'])) ?></td>
<td>
<form method="post" action="/holidays/<?= e((string) $h['id']) ?>/delete">
<?= csrf_field() ?>
<button type="submit">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h2>Add holiday</h2>
<form method="post" action="/holidays">
<?= csrf_field() ?>
<label>Date <input type="date" name="date" value="<?= e((string) ($old['date'] ?? '')) ?>" required></label>
<label>Name <input name="name" value="<?= e((string) ($old['name'] ?? '')) ?>" required></label>
<label>Type
<select name="type">
<?php foreach (['regular' => 'Regular', 'special' => 'Special non-working'] as $k => $label): ?>
<option value="<?= e($k) ?>"<?= ($old['type'] ?? 'regular') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
</select></label>
<button type="submit">Add</button>
</form>
