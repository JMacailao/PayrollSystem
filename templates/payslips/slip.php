<?php declare(strict_types=1);
use Brick\Math\BigDecimal;
use Payroll\Calc\DayType;
use Payroll\Calc\HourKind;

/** @var array $slip */ /** @var string $company */
/** @var \Payroll\Calc\PayslipResult $r */
$r = $slip['result'];
$emp = $slip['employee'];
$per = $slip['period'];
$nz = static fn (BigDecimal $v): bool => !$v->isZero();
?>
<div class="slip">
<?php if (!empty($slip['draft'])): ?>
<div class="draft-banner">DRAFT – NOT FINAL</div>
<?php endif; ?>
<h2><?= e($company) ?></h2>
<h3>PAYSLIP</h3>
<p>Period: <?= e((string) $per['start']) ?> to <?= e((string) $per['end']) ?><br>Pay date: <?= e((string) $per['pay_date']) ?></p>
<p>Employee no.: <?= e((string) $emp['employee_no']) ?><br>Name: <?= e((string) $emp['name']) ?><br>Position: <?= e((string) $emp['position']) ?><br>Department: <?= e((string) $emp['department']) ?></p>
<table>
<tr><th colspan="2">Earnings</th></tr>
<tr><td>Basic pay</td><td class="amt"><?= e(peso($r->basicPay)) ?></td></tr>
<?php foreach ($r->premiumLines as $key => $amt): if (!$nz($amt)) { continue; }
    [$dt, $hk] = array_pad(explode(':', (string) $key, 2), 2, '');
    $label = (DayType::tryFrom($dt)?->label() ?? $dt) . ' – ' . (HourKind::tryFrom($hk)?->label() ?? $hk); ?>
<tr><td><?= e($label) ?></td><td class="amt"><?= e(peso($amt)) ?></td></tr>
<?php endforeach; ?>
<?php foreach ($r->allowanceLines as $name => $l): $tot = $l['exempt']->plus($l['taxable']); if (!$nz($tot)) { continue; } ?>
<tr><td><?= e((string) $name) ?> <span class="note">(taxable <?= e(peso($l['taxable'])) ?>, non-taxable <?= e(peso($l['exempt'])) ?>)</span></td><td class="amt"><?= e(peso($tot)) ?></td></tr>
<?php endforeach; ?>
<?php $leave = $r->leaveExempt->plus($r->leaveTaxable); if ($nz($leave)): ?>
<tr><td>Leave conversion <span class="note">(taxable <?= e(peso($r->leaveTaxable)) ?>, non-taxable <?= e(peso($r->leaveExempt)) ?>)</span></td><td class="amt"><?= e(peso($leave)) ?></td></tr>
<?php endif; ?>
<?php if ($nz($r->otherTaxableEarnings)): ?>
<tr><td>Other earnings</td><td class="amt"><?= e(peso($r->otherTaxableEarnings)) ?></td></tr>
<?php endif; ?>
<tr><th colspan="2">Deductions</th></tr>
<?php if ($nz($r->absenceDeduction)): ?>
<tr><td>Absence</td><td class="amt"><?= e(peso($r->absenceDeduction)) ?></td></tr>
<?php endif; ?>
<?php if ($nz($r->lateDeduction)): ?>
<tr><td>Late</td><td class="amt"><?= e(peso($r->lateDeduction)) ?></td></tr>
<?php endif; ?>
<tr><td>SSS</td><td class="amt"><?= e(peso($r->sssEe)) ?></td></tr>
<tr><td>PhilHealth</td><td class="amt"><?= e(peso($r->philhealthEe)) ?></td></tr>
<tr><td>Pag-IBIG</td><td class="amt"><?= e(peso($r->pagibigEe)) ?></td></tr>
<tr><td>Withholding tax</td><td class="amt"><?= e(peso($r->withholdingTax)) ?></td></tr>
<?php foreach ($r->loanLines as $loanId => $amt): if (!$nz($amt)) { continue; }
    $info = $slip['loans'][$loanId] ?? null;
    $remaining = $info === null ? null : BigDecimal::of((string) $info['balance'])->minus($amt); ?>
<tr><td><?= e($info === null ? 'Loan' : (string) $info['label']) ?><?php if ($remaining !== null): ?> <span class="note">Remaining balance <?= e(peso($remaining)) ?></span><?php endif; ?></td><td class="amt"><?= e(peso($amt)) ?></td></tr>
<?php endforeach; ?>
<?php if ($nz($r->otherDeductions)): ?>
<tr><td>Other deductions</td><td class="amt"><?= e(peso($r->otherDeductions)) ?></td></tr>
<?php endif; ?>
<tr class="total"><td>Gross taxable</td><td class="amt"><?= e(peso($r->grossTaxable)) ?></td></tr>
<tr><td>Non-taxable</td><td class="amt"><?= e(peso($r->nonTaxable)) ?></td></tr>
<?php if ($nz($r->thirteenthTaxableExcess)): ?>
<tr><td>13th-month pay over tax-free cap (already paid) – taxable only <span class="note">(not added to net pay)</span></td><td class="amt"><?= e(peso($r->thirteenthTaxableExcess)) ?></td></tr>
<?php endif; ?>
</table>
<div class="net"><span>NET PAY</span><span><?= e(peso($r->netPay)) ?></span></div>
<div class="sign">Received by</div>
</div>
