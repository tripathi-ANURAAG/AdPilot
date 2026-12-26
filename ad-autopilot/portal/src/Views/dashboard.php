<?php declare(strict_types=1); ?>
<h1 class="sr-only">Performance overview</h1>
<?php if (!$trend): ?>
<?php require __DIR__.'/period.php'; ?>
<section class="panel form"><h2>No campaign results for this period</h2><p>Choose another date range or import a CSV to start comparing markets.</p>
<div class="actions"><a class="button primary" href="/ingest"><?= icon('imports') ?>Import CSV</a>
<?php if ($sample): ?><form method="post" action="/ingest"><?= $csrf ?><button name="sample" value="1">Load sample data</button></form><?php endif ?></div></section>
<?php else:
    $lead = $alerts[0] ?? null;
    require __DIR__.'/network.php';
?>
<a id="performance" class="trustline" href="/diagnostics?<?= e($rangeQuery) ?>">
    <span>Trust</span><strong class="<?= count($trend)===$span ? 'good':'warning' ?>"><?= icon(count($trend)===$span?'verified':'activity') ?><?= count($trend) ?> of <?= $span ?> days reported</strong>
    <small><?= count($markets) ?> markets · <?= count($platforms) ?> <?= count($platforms)===1?'platform':'platforms' ?> · <?= count($alerts) ?> alerts · USD</small><?= icon('down') ?>
</a>
<section class="panel read">
    <div>
        <h2>Performance brief</h2>
        <?php if ($lead): ?>
        <p class="lead"><?= e($lead['region_code']) ?> <?= e($columns[$lead['metric_name']] ?? $lead['metric_name']) ?> <?= $lead['current_value'] > $lead['baseline_value'] ? 'rose' : 'fell' ?> from <?= metric($lead['baseline_value'],$lead['metric_name']) ?> to <?= metric($lead['current_value'],$lead['metric_name']) ?> on <?= stamp($lead['report_date'],'M j') ?>.</p>
        <p>Compared with the prior seven days for <?= e($lead['campaign_id']) ?>. <?php if ($pending): ?><a href="/drafts"><?= $pending ?> <?= $pending===1?'draft needs':'drafts need' ?> review.</a><?php endif ?></p>
        <a href="/alerts?<?= e($rangeQuery) ?>">Review evidence <?= icon('arrow') ?></a>
        <?php else: ?>
        <p class="lead">Campaigns generated <?= metric($totals['revenue'],'revenue') ?> in revenue on <?= metric($totals['spend'],'spend') ?> in ad spend.</p>
        <p><?= metric($totals['conversions'],'conversions') ?> conversions across <?= count($markets) ?> markets.</p>
        <a href="/reports?<?= e($rangeQuery) ?>">Open report <?= icon('arrow') ?></a>
        <?php endif ?>
    </div>
    <div class="inset focus"><div class="actions"><b>ROAS</b><strong><?= metric($totals['roas'],'roas') ?></strong>
    <?php if (count($trend)>1): ?><svg class="spark" aria-hidden="true" viewBox="0 0 90 36" data-series="<?= e(json_encode(array_column($trend,'roas'))) ?>"></svg><?php endif ?></div>
    <small>Revenue ÷ ad spend · All markets</small></div>
</section>
<?php require __DIR__.'/results.php'; ?>
<div class="section-title"><h2>Market breakdown</h2><a href="/ads?by=markets&amp;<?= e($rangeQuery) ?>">Explore segments <?= icon('arrow') ?></a></div>
<?php $by='markets'; require __DIR__.'/table.php'; endif ?>
