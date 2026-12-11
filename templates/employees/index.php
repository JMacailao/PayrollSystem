<?php declare(strict_types=1); /** @var array $employees */ /** @var bool $showAll */ ?>
<h1>Employees</h1>
<p>
<a href="/employees/new">New employee</a> |
<?php if ($showAll): ?><a href="/employees">Hide inactive</a><?php else: ?><a href="/employees?all=1">Show inactive</a><?php endif; ?>
</p>
<table>
<thead><tr><th>No.</th><th>Name</th><th>Position</th><th>Department</th><th>Monthly salary</th><th>Status</th></tr></thead>
<tbody>
<?php foreach ($employees as $emp): ?>
<tr>
<td><?= e((string) $emp['employee_no']) ?></td>
<td><a href="/employees/<?= e((string) $emp['id']) ?>"><?= e($emp['last_name'] . ', ' . $emp['first_name']) ?></a></td>
<td><?= e((string) $emp['position']) ?></td>
<td><?= e((string) $emp['department']) ?></td>
<td><?= e(peso((string) $emp['monthly_salary'])) ?></td>
<td><?= (int) $emp['active'] === 1 ? 'Active' : 'Inactive' ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
