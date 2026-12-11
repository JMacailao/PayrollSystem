<?php declare(strict_types=1); /** @var array $types */ ?>
<h1>Allowance types</h1>
<p><a href="/allowance-types/new">New allowance type</a></p>
<table>
<thead><tr><th>Name</th><th>Taxable</th><th>Monthly exempt cap</th><th></th></tr></thead>
<tbody>
<?php foreach ($types as $t): ?>
<tr>
<td><?= e((string) $t['name']) ?></td>
<td><?= (int) $t['taxable'] === 1 ? 'Yes' : 'No' ?></td>
<td><?= $t['monthly_exempt_cap'] === null ? 'No cap' : e(peso((string) $t['monthly_exempt_cap'])) ?></td>
<td><a href="/allowance-types/<?= e((string) $t['id']) ?>/edit">Edit</a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
