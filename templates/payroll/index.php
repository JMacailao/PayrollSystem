<?php declare(strict_types=1); /** @var array $periods */ /** @var list<string> $errors */ /** @var string $start */ ?>
<h1>Payroll</h1>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<form method="post" action="/payroll">
<?= csrf_field() ?>
<label>New pay period starting (1st or 16th) <input type="date" name="start" value="<?= e($start) ?>" required></label>
<button type="submit">Create period</button>
</form>
<table>
<thead><tr><th>Period</th><th>Pay date</th><th>Status</th></tr></thead>
<tbody>
<?php foreach ($periods as $p): ?>
<tr>
<td><a href="/payroll/<?= e((string) $p['id']) ?>"><?= e((string) $p['start_date']) ?> to <?= e((string) $p['end_date']) ?></a></td>
<td><?= e((string) $p['pay_date']) ?></td>
<td><?= e(ucfirst((string) $p['status'])) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
