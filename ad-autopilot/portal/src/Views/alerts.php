<?php declare(strict_types=1); require __DIR__.'/period.php'; ?>
<div class="heading"><div><h1>Performance alerts</h1><p>Each alert compares a campaign’s daily result with its previous seven days in that market.</p></div><a class="button" href="/drafts"><?= icon('drafts') ?>Review queue</a></div>
<?php if (!$alerts): ?><p class="panel empty">No saved alerts for this period.</p><?php endif ?>
<div class="grid">
<?php foreach ($alerts as $alert): $key=$alert['metric_name']; ?>
<article class="panel form anomaly">
<div class="spread"><h2><?= e($columns[$key] ?? $key) ?> <?= $alert['current_value']>$alert['baseline_value']?'increase':'decrease' ?></h2>
<strong class="spike"><?= icon('activity') ?> <?= $alert['delta_pct']!==null ? sprintf('%+.1f%%',(float)$alert['delta_pct']) : '—' ?></strong></div>
<div class="actions"><?= market($alert['region_code']) ?><small><?= e($alert['campaign_id']) ?> · <?= stamp($alert['report_date']) ?></small></div>
<div class="split inset"><div><small>7-day baseline</small><h1><?= metric($alert['baseline_value'],$key) ?></h1></div>
<div><small>Flagged result</small><h1><?= metric($alert['current_value'],$key) ?></h1></div></div>
<div class="spread"><a class="button" href="/draft-localized-copy?<?= e(http_build_query(['campaign'=>$alert['campaign_id'],'region'=>$alert['region_code']])) ?>"><?= icon('generate') ?>Draft new copy</a>
<a href="/ads?by=markets&amp;from=<?= e($alert['report_date']) ?>&amp;to=<?= e($alert['report_date']) ?>">Compare markets <?= icon('arrow') ?></a></div>
</article>
<?php endforeach ?></div>
