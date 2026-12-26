<?php declare(strict_types=1); require __DIR__.'/period.php';
$coverage = $span && count($trend)===$span;
$checks = [
    'Campaign feed'=>[(bool)$trend,$trend ? 'Latest result on '.stamp($dates['last_day']).'.' : 'No imported results for these dates.'],
    'Date coverage'=>[$coverage,count($trend)." of $span days have campaign data."],
    'ROAS'=>[$totals['roas']!==null,$totals['roas']!==null ? metric($totals['roas'],'roas').' from reported revenue and spend.' : 'Positive spend is needed.'],
    'CPA'=>[$totals['cpa_usd']!==null,$totals['cpa_usd']!==null ? metric($totals['cpa_usd'],'cpa_usd').' per conversion.' : 'Conversions are needed.'],
    'Worker and index'=>[$store!==null,$store ? 'Worker reachable · Qdrant '.$store : 'Health check failed.'],
];
$count = count(array_filter($checks,static fn($item)=>$item[0]));
?>
<div class="heading"><div><h1><?= icon('diagnostics') ?> Diagnostics &amp; trust</h1><p>Coverage and calculation checks for this workspace.</p></div>
<a href="/ingest" class="button"><?= icon('imports') ?>Import data</a></div>
<section class="panel form"><h2>Data checks</h2><strong class="<?= $count===5?'good':'warning' ?>"><?= icon($count===5?'verified':'activity') ?> <?= $count ?> of 5 checks pass</strong>
<div class="health-grid">
<?php foreach ($checks as $label=>[$pass,$detail]): ?><div class="inset"><div class="spread"><b><?= $label ?></b><small class="<?= $pass?'good':'warning' ?>"><?= $pass?'Verified':'Check' ?></small></div><p><?= e($detail) ?></p></div><?php endforeach ?>
</div>
<details><summary>How the checks work</summary><p>Dates run through the latest imported day unless you select a custom interval. Coverage counts days with at least one row. It cannot verify every campaign was imported. CPA and ROAS use totals across the selected days.</p>
<p>The health check calls the internal worker, which queries its Qdrant index.
<?php if ($store==='local'): ?>The local index is saved on disk and reopens when the worker restarts.
<?php elseif ($store==='memory'): ?>Memory mode is temporary. Re-index your documents after restarting the worker.
<?php endif ?></p></details></section>
<section class="panel form"><h2>Measurement coverage</h2>
<div class="spread"><span>Campaign performance · CSV</span><a href="/ads?<?= e($rangeQuery) ?>">View imported results <?= icon('arrow') ?></a></div>
<?php foreach (['Order ledger and reconciliation','Pixel and server event deduplication','GA4 attribution','Audience and creative delivery'] as $source): ?>
<div class="spread"><span><?= $source ?></span><span class="muted">No source connected</span></div>
<?php endforeach ?></section>
