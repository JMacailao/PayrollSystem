<?php declare(strict_types=1); /** @var array $slip */ /** @var string $company */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= e('Payslip ' . $slip['employee']['employee_no'] . ' - ' . $company) ?></title>
<?= \Payroll\View::renderPartial('payslips/styles') ?>
</head>
<body>
<p class="no-print"><button type="button" onclick="window.print()">Print</button> <a href="/payroll">Back</a></p>
<?= \Payroll\View::renderPartial('payslips/slip', ['slip' => $slip]) ?>
</body>
</html>
