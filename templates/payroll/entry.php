<?php declare(strict_types=1); /** @var array $entry */ /** @var array $period */ /** @var string $employeeName */ /** @var array $v */ /** @var list<string> $errors */
use Payroll\Calc\DayType;
use Payroll\Calc\HourKind;

$num = static function (string $name, string $label) use ($v): string {
    return '<label>' . e($label) . ' <input name="' . e($name) . '" value="' . e((string) ($v[$name] ?? '')) . '" inputmode="decimal"></label>';
};
?>
<h1>Payroll entry: <?= e($employeeName) ?></h1>
<p>Period <?= e((string) $period['start_date']) ?> to <?= e((string) $period['end_date']) ?></p>
<?php foreach ($errors as $err): ?><p class="error"><?= e($err) ?></p><?php endforeach; ?>
<form method="post" action="/payroll/entries/<?= e((string) $entry['id']) ?>">
<?= csrf_field() ?>
<?= $num('days_absent', 'Days absent') ?>
<?= $num('minutes_late', 'Minutes late') ?>
<?= $num('leave_days', 'Leave days converted to cash') ?>
<label><input type="checkbox" name="skip_loans" value="1"<?= !empty($v['skip_loans']) ? ' checked' : '' ?>> Skip loan deductions this cutoff</label>
<?= $num('other_taxable_earnings', 'Other taxable earnings') ?>
<?= $num('other_deductions', 'Other deductions') ?>

<h2>Hours worked</h2>
<table>
<thead><tr><th>Day type</th><?php foreach (HourKind::cases() as $k): ?><th><?= e($k->label()) ?></th><?php endforeach; ?></tr></thead>
<tbody>
<?php foreach (DayType::cases() as $dt): ?>
<tr>
<td><?= e($dt->label()) ?></td>
<?php foreach (HourKind::cases() as $k): $key = $dt->value . ':' . $k->value; ?>
<td><input name="hours[<?= e($key) ?>]" value="<?= e((string) ($v['hours'][$key] ?? '')) ?>" inputmode="decimal"></td>
<?php endforeach; ?>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<button type="submit">Save and compute</button>
</form>
<p><a href="/payroll/<?= e((string) $period['id']) ?>">Back to pay period</a></p>
