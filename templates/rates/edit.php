<?php declare(strict_types=1);
/** @var array $v */ /** @var ?string $error */
use Payroll\Calc\DayType;

$field = static function (string $name, string $value, string $extra = ''): string {
    return '<input name="' . e($name) . '" value="' . e($value) . '" inputmode="decimal" ' . $extra . '>';
};
?>
<h1>Rates</h1>
<p>Changes apply to payroll computed after saving. Finalized payslips keep the rates they used.</p>
<?php if ($error !== null): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<form method="post" action="/rates">
<?= csrf_field() ?>

<h2>Daily rate &amp; night differential</h2>
<label>Daily rate factor (working days per year) <?= $field('dailyRateFactor', $v['dailyRateFactor']) ?></label>
<label>Night differential (%) <?= $field('ndRate', $v['ndRate']) ?></label>

<h2>Holiday, rest-day and overtime rates (% of the daily rate)</h2>
<table>
<thead><tr><th>Day type</th><th>Rate (%)</th><th>OT rate (%)</th></tr></thead>
<tbody>
<?php foreach ($v['day'] as $type => $row): ?>
<tr>
<td><?= e(DayType::from($type)->label()) ?></td>
<td><?= $field("day[$type][rate]", $row['rate']) ?></td>
<td><?= $field("day[$type][otRate]", $row['otRate']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h2>SSS</h2>
<label>Employee share (%) <?= $field('sss[eeRate]', $v['sss']['eeRate']) ?></label>
<label>Employer share (%) <?= $field('sss[erRate]', $v['sss']['erRate']) ?></label>
<label>Minimum monthly salary credit <?= $field('sss[mscMin]', $v['sss']['mscMin']) ?></label>
<label>Maximum monthly salary credit <?= $field('sss[mscMax]', $v['sss']['mscMax']) ?></label>
<label>Salary credit step <?= $field('sss[mscStep]', $v['sss']['mscStep']) ?></label>
<label>EC amount (low) <?= $field('sss[ecLow]', $v['sss']['ecLow']) ?></label>
<label>EC amount (high) <?= $field('sss[ecHigh]', $v['sss']['ecHigh']) ?></label>
<label>EC salary threshold <?= $field('sss[ecThreshold]', $v['sss']['ecThreshold']) ?></label>

<h2>PhilHealth</h2>
<label>Premium rate (%) <?= $field('philhealth[rate]', $v['philhealth']['rate']) ?></label>
<label>Salary floor <?= $field('philhealth[floor]', $v['philhealth']['floor']) ?></label>
<label>Salary ceiling <?= $field('philhealth[ceiling]', $v['philhealth']['ceiling']) ?></label>

<h2>Pag-IBIG</h2>
<label>Employee rate, low salary (%) <?= $field('pagibig[eeRateLow]', $v['pagibig']['eeRateLow']) ?></label>
<label>Low salary threshold <?= $field('pagibig[lowThreshold]', $v['pagibig']['lowThreshold']) ?></label>
<label>Employee rate (%) <?= $field('pagibig[eeRate]', $v['pagibig']['eeRate']) ?></label>
<label>Employer rate (%) <?= $field('pagibig[erRate]', $v['pagibig']['erRate']) ?></label>
<label>Salary cap <?= $field('pagibig[salaryCap]', $v['pagibig']['salaryCap']) ?></label>

<h2>Withholding tax brackets (semi-monthly)</h2>
<p>First row must start at 0; rows must be in ascending order. Leave a row empty to skip it.</p>
<table>
<thead><tr><th>Over</th><th>Base tax</th><th>Rate on excess (%)</th></tr></thead>
<tbody>
<?php foreach ($v['tax'] as $i => $row): ?>
<tr>
<td><?= $field("tax[$i][over]", $row['over']) ?></td>
<td><?= $field("tax[$i][baseTax]", $row['baseTax']) ?></td>
<td><?= $field("tax[$i][rate]", $row['rate']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<h2>Leave conversion</h2>
<label>Tax-exempt leave days per year <?= $field('leaveExemptDaysPerYear', $v['leaveExemptDaysPerYear']) ?></label>

<h2>13th month</h2>
<label>Tax-exempt cap <?= $field('thirteenthExemptCap', $v['thirteenthExemptCap']) ?></label>

<button type="submit">Save rates</button>
</form>
