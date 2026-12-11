<?php declare(strict_types=1); ?>
<h1>Dashboard</h1>
<p>Welcome, <?= e($user['username']) ?>.</p>
<!-- Navigation links to modules are added by later tasks -->
<ul>
<li><a href="/employees">Employees</a></li>
<li><a href="/allowance-types">Allowance types</a></li>
<li><a href="/holidays">Holidays</a></li>
<li><a href="/rates">Rates</a></li>
<li><a href="/payroll">Payroll</a></li>
<li><a href="/thirteenth/<?= e(date('Y')) ?>">13th month</a></li>
</ul>
