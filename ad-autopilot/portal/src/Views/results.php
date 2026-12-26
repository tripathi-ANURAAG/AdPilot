<?php declare(strict_types=1);
$comparable = (int)$prior['coverage'] === $span && count($trend) === $span;
$groups = ['Business results'=>['revenue'=>'Reported revenue','conversions'=>'Conversions','cpa_usd'=>'Cost per acquisition'],
    'Advertising results'=>['spend'=>'Ad spend','clicks'=>'Clicks','ctr'=>'CTR','cpc_usd'=>'CPC','roas'=>'ROAS']];
$descriptions = ['revenue'=>'Across '.count($markets).' markets', 'conversions'=>metric($totals['clicks'],'clicks').' clicks',
    'cpa_usd'=>'Spend ÷ conversions','spend'=>'Total · USD', 'clicks'=>metric($totals['impressions'],'impressions').' impressions',
    'ctr'=>'Click-through rate','cpc_usd'=>'Cost per click','roas'=>'Return on ad spend'];
foreach ($groups as $label=>$items): $business = count($items) === 3; ?>
<div class="section-title">
    <h2><?= $label ?></h2><span><?= $business ? 'All markets · USD' : e(implode(' · ',array_map(static fn($v)=>ucwords(str_replace('_',' ',$v)),array_column($platforms,'platform')))) ?></span>
    <?php if ($business): ?><button class="plain dotted" data-open="definitions">Definitions</button>
    <?php else: ?><a href="/ads?<?= e($rangeQuery) ?>">View ads <?= icon('arrow') ?></a><?php endif ?>
</div>
<div class="<?= $business ? 'business' : 'advertising panel' ?>">
<?php foreach ($items as $key=>$text): ?>
<article class="kpi <?= $business?'panel':'' ?>"><div><?= $text ?></div>
<strong class="<?= $key==='revenue'?'good':'' ?>"><?= metric($totals[$key],$key) ?></strong>
<small><?php if ($comparable && $prior[$key] !== null && $totals[$key] !== null): ?>
    <?= $totals[$key] == $prior[$key] ? '→' : ($totals[$key] > $prior[$key] ? '↑' : '↓') ?> vs <?= metric($prior[$key],$key) ?> prior
<?php else: ?><?= $descriptions[$key] ?><?php endif ?></small>
<?php if ($business && count($trend)>1): ?><svg class="spark" aria-hidden="true" viewBox="0 0 90 36" data-series="<?= e(json_encode(array_column($trend,$key))) ?>"></svg><?php endif ?>
</article>
<?php endforeach ?>
</div>
<?php endforeach ?>
<dialog id="definitions"><div class="form">
<div class="spread"><h2>Metric definitions</h2><button data-close aria-label="Close"><?= icon('close') ?></button></div>
<p>Revenue and conversions come from the campaign feed. Conversion counts can include events other than purchases.</p>
<p>CTR is clicks divided by impressions. CPC and CPA divide spend by clicks and conversions respectively. ROAS divides revenue by spend.</p>
<p>Each ratio uses period totals. A dash means the denominator was zero or data was unavailable.</p>
<p>Comparisons require data for every day in both the displayed period and the preceding period of equal length.</p></div></dialog>
<div class="charts">
<section class="panel chart">
    <div class="spread"><h2>Results over time</h2>
    <div class="tabs"><?php foreach (['revenue'=>'Revenue','spend'=>'Spend','cpa_usd'=>'CPA','roas'=>'ROAS'] as $key => $label): ?>
        <button type="button" data-key="<?= $key ?>" aria-pressed="<?= $key === 'revenue' ? 'true' : 'false' ?>"><?= $label ?></button>
    <?php endforeach ?></div></div>
    <small>Daily results · <?= count($trend) ?> reported <?= count($trend) === 1 ? 'day':'days' ?></small>
    <div class="plot" data-trend="<?= e(json_encode($trend)) ?>"><svg role="img" aria-label="Daily performance chart"></svg></div>
</section>
<section class="panel shares"><div class="spread"><h2>Spend by market</h2><small>USD</small></div>
<?php $ranked = $markets; usort($ranked, static fn($a,$b) => $b['spend'] <=> $a['spend']); ?>
<?php foreach ($ranked as $item): ?>
    <div class="share"><div class="spread"><?= market($item['region_code']) ?><strong><?= metric($item['spend'],'spend') ?></strong></div>
    <progress aria-label="<?= e($item['region_code']) ?> share of spend" max="100" value="<?= e($item['share'] ?? 0) ?>"></progress></div>
<?php endforeach ?>
</section>
</div>
