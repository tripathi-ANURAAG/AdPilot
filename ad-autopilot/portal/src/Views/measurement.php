<?php declare(strict_types=1); require __DIR__.'/period.php'; ?>
<div class="heading"><div><h1>Measurement</h1><p>Reported results by delivery platform and source currency.</p></div>
<a class="button" href="/diagnostics?<?= e($rangeQuery) ?>"><?= icon('diagnostics') ?>Check coverage</a></div>
<?php if ($trend): ?>
<div class="split"><article class="panel form"><h2>Conversion costs</h2>
<p><?= metric($totals['spend'],'spend') ?> in spend ÷ <?= metric($totals['conversions'],'conversions') ?> conversions</p>
<h1><?= metric($totals['cpa_usd'],'cpa_usd') ?> CPA</h1></article>
<article class="panel form"><h2>Reported return</h2>
<p><?= metric($totals['revenue'],'revenue') ?> in revenue ÷ <?= metric($totals['spend'],'spend') ?> in spend</p>
<h1><?= metric($totals['roas'],'roas') ?> ROAS</h1></article></div>
<?php foreach (['platforms'=>'Platform totals','currencies'=>'Source currencies'] as $by=>$label): ?>
<div class="section-title"><h2><?= $label ?></h2><span>USD</span></div>
<?php require __DIR__.'/table.php'; endforeach ?>
<p class="footnote">The feed provides both local and USD amounts. All totals use the supplied USD micros. Conversion counts can overlap across platforms because this feed has no order IDs for deduplication.</p>
<?php else: ?><p class="panel empty">No data for this period.</p><?php endif ?>
