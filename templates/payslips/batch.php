<?php declare(strict_types=1); /** @var array $period */ /** @var list<array> $slips */ /** @var string $company */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= e('Payslips ' . $period['start_date'] . ' to ' . $period['end_date'] . ' - ' . $company) ?></title>
<?= \Payroll\View::renderPartial('payslips/styles') ?>
</head>
<body>
<p class="no-print"><button type="button" onclick="window.print()">Print</button> <a href="/payroll/<?= e((string) $period['id']) ?>">Back</a></p>
<?php if ($slips === []): ?>
<p>No computed payslips for this pay period. Compute the payroll first.</p>
<?php endif; ?>
<?php foreach ($slips as $slip): ?>
<?= \Payroll\View::renderPartial('payslips/slip', ['slip' => $slip]) ?>
<?php endforeach; ?>
</body>
</html>
