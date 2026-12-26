<?php declare(strict_types=1);
$dimensions = ['campaigns'=>'Campaigns','markets'=>'Region','platforms'=>'Platform','currencies'=>'Currency','trend'=>'Day'];
$by = is_string($_GET['by'] ?? null) && isset($dimensions[$_GET['by']]) ? $_GET['by'] : 'campaigns';
require __DIR__.'/period.php'; ?>
<div class="actions switches"><a class="button" href="/"><?= icon('activity') ?>Overview</a>
<a class="button <?= $by==='campaigns'?'selected':'' ?>" href="/ads?<?= e($rangeQuery) ?>"><?= icon('cpa_usd') ?>Campaigns</a>
<a class="button <?= $by!=='campaigns'?'selected':'' ?>" href="/ads?by=markets&amp;<?= e($rangeQuery) ?>"><?= icon('globe') ?>Segments</a></div>
<div class="heading"><div><h1><?= $by==='campaigns'?'Campaign performance':'Segments' ?></h1><p>Reported by <?= strtolower($dimensions[$by]) ?> · Spend and revenue in USD</p></div><a href="/ingest" class="button"><?= icon('imports') ?>Import CSV</a></div>
<?php if ($by!=='campaigns'): ?><div class="actions switches"><?php foreach (array_slice($dimensions,1) as $key=>$label): ?>
<a class="button <?= $by===$key?'selected':'' ?>" href="/ads?by=<?= $key ?>&amp;<?= e($rangeQuery) ?>"><?= $label ?></a>
<?php endforeach ?></div><?php endif ?>
<?php if ($trend): require __DIR__.'/table.php'; else: ?><p class="panel empty">No results in this window.</p><?php endif ?>
<p class="footnote">Share is the percentage of total spend. Ratios use summed values across the selected dates. Select a column to sort it.</p>
