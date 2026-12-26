<?php declare(strict_types=1);
$label = ['markets'=>'Region','campaigns'=>'Campaign','platforms'=>'Platform','currencies'=>'Currency','trend'=>'Date'][$by];
$rows = $$by;
if ($by !== 'trend') {
    usort($rows,static fn($a,$b)=>$b['spend'] <=> $a['spend']);
}
?>
<section class="panel table-panel">
<?php if ($page!=='dashboard'): ?>
<div class="spread filters">
    <label class="search-box"><?= icon('search') ?><input type="search" placeholder="Search <?= strtolower($label) ?>" aria-label="Search <?= $label ?>"></label>
    <small data-count><?= count($rows) ?> matches</small>
    <button type="button" data-export="<?= $by ?>"><?= icon('export') ?>Export CSV</button>
</div>
<?php endif ?>
<div class="scroll"><table class="metrics-table">
<thead><tr><th><button data-sort><?= $label ?> <?= icon('down') ?></button></th>
<th><button data-sort>Share <?= icon('down') ?></button></th>
<?php foreach ($columns as $key=>$text): ?><th <?= $key==='spend' && $by!=='trend'?'aria-sort="descending"':'' ?>><button data-sort><?= $text ?> <?= icon('down') ?></button></th><?php endforeach ?></tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr><td><?php switch ($by):
case 'markets': echo market($row['region_code']); break;
case 'campaigns': ?>
<strong><?= e($row['campaign_name']) ?></strong> <small><?= e($row['campaign_id']) ?> · <?= e($row['region_code']) ?> · <?= e(str_replace('_',' ',$row['platform'])) ?></small>
<?php break;
case 'platforms': echo e(ucwords(str_replace('_',' ',$row['platform']))); break;
case 'currencies': echo e($row['currency_code']); break;
case 'trend': echo e($row['report_date']); break;
endswitch ?></td>
<td data-value="<?= e($row['share']) ?>">
<?php if ($row['share']!==null): ?><div class="actions"><progress aria-label="Spend share" value="<?= e($row['share']) ?>" max="100"></progress><?= number_format((float)$row['share'],1) ?>%</div><?php else: ?>—<?php endif ?></td>
<?php foreach ($columns as $key=>$text): ?><td data-value="<?= e($row[$key]) ?>"><?= metric($row[$key],$key) ?></td><?php endforeach ?>
</tr>
<?php endforeach ?>
</tbody>
<tfoot><tr><td>All results</td><td><?= $totals['spend']>0?'100%':'—' ?></td><?php foreach ($columns as $key=>$text): ?><td><?= metric($totals[$key],$key) ?></td><?php endforeach ?></tr></tfoot>
</table></div>
</section>
