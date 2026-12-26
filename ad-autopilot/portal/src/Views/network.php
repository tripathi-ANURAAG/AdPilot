<?php
declare(strict_types=1);
// Reuse the dashboard aggregates. The graph never computes advertising ratios.
$nodes = [];
foreach ($campaigns as $campaign) {
    $nodes[$campaign['region_code']][] = $campaign;
}
$marketData = [];
foreach ($markets as $row) {
    $code = $row['region_code'];
    $marketData[] = [
        'code'=>$code, 'name'=>strip_tags(market($code)),
        'share'=>$row['share'] === null ? '—' : number_format((float)$row['share'],1).'%',
        'metrics'=>$row, 'campaigns'=>$nodes[$code] ?? []
    ];
}
$focusMetrics = ['ctr'=>'CTR','cpc_usd'=>'CPC','cpa_usd'=>'CPA','roas'=>'ROAS'];
?>
<section class="workspace" aria-label="Market intelligence">
    <div class="map-pane">
        <div class="map-heading">
            <div><h2>Market network</h2>
                <small data-context><?= count($markets)>7?'7 of ':'' ?><?= count($markets) ?> <?= count($markets)===1?'market':'markets' ?> · <?= count($campaigns) ?> <?= count($campaigns)===1?'campaign':'campaigns' ?></small></div>
            <?php require __DIR__.'/period.php'; ?>
        </div>
        <div class="map-stage">
            <div class="timeline" aria-label="Daily results">
                <a href="/" <?= $days === 30 ? 'aria-current="true"':'' ?> title="Reset to last 30 days">30d</a>
                <?php foreach ($trend as $day): $date=$day['report_date']; ?>
                <a href="/?from=<?= e($date) ?>&amp;to=<?= e($date) ?>" <?= $span===1?'aria-current="true"':'' ?> title="<?= stamp($date) ?>"><?= stamp($date,'M j') ?></a>
                <?php endforeach ?>
            </div>
            <div id="network" data-markets="<?= e(json_encode($marketData)) ?>" data-totals="<?= e(json_encode($totals)) ?>" data-spend="<?= e(json_encode(array_column($trend,'spend'))) ?>">
                <svg aria-label="Market spend and campaign results" role="group"></svg>
                <div class="node-tip" hidden></div>
            </div>
            <noscript><a href="#performance">View campaign results</a></noscript>
        </div>
        <div class="map-foot">
            <div class="legend"><span>Account</span><span title="Percentage of total ad spend">Market %</span><span>Campaign</span><span>Metric</span></div>
            <a href="#performance">View results <?= icon('down') ?></a>
        </div>
        <div class="map-table" hidden></div>
    </div>
    <div class="inspector">
        <div class="insights">
            <div class="spread">
                <h2><?= icon('globe') ?> Market overview</h2>
                <a class="coverage <?= count($trend)===$span?'good':'warning' ?>" href="/diagnostics?<?= e($rangeQuery) ?>" title="View data coverage"><?= icon('verified') ?> <?= count($trend) ?>/<?= $span ?> days</a>
            </div>
            <label class="scope">
                <select aria-label="Inspect market" id="scope"><option value="">All markets</option>
                <?php foreach ($marketData as $item): ?><option value="<?= e($item['code']) ?>"><?= e($item['name']) ?></option><?php endforeach ?>
                </select><?= icon('down') ?>
            </label>
            <div class="summary" aria-live="polite">
                <small>Total ad spend · USD</small>
                <strong data-field="spend"><?= metric($totals['spend'],'spend') ?></strong>
                <svg class="pulse-bars" viewBox="0 0 96 50" role="img" aria-label="Daily spend"></svg>
                <div class="spread"><span>Revenue <b data-field="revenue"><?= metric($totals['revenue'],'revenue') ?></b></span>
                <span>Conversions <b data-field="conversions"><?= metric($totals['conversions'],'conversions') ?></b></span></div>
            </div>
            <div class="indicators">
            <?php foreach ($focusMetrics as $field=>$label): ?>
                <div><?= icon($field) ?> <span><?= $label ?></span><b data-field="<?= $field ?>"><?= metric($totals[$field],$field) ?></b></div>
            <?php endforeach ?>
            </div>
            <div class="spread flags-heading"><h2><?= icon('activity') ?> Performance alerts</h2>
                <a href="/alerts?<?= e($rangeQuery) ?>">View all <?= icon('arrow') ?></a></div>
            <div class="flag-list">
                <?php foreach ($alerts as $alert): $field=$alert['metric_name']; ?>
                <a class="signal" data-region="<?= e($alert['region_code']) ?>" href="/alerts?<?= e($rangeQuery) ?>">
                    <div><strong><?= e($alert['region_code']) ?> · <?= e($columns[$field] ?? $field) ?> <?= $alert['current_value']>$alert['baseline_value']?'increase':'decrease' ?></strong>
                    <small><?= stamp($alert['report_date'],'M j') ?> · <?= metric($alert['baseline_value'],$field) ?> → <?= metric($alert['current_value'],$field) ?></small></div>
                    <b class="spike"><?= $alert['delta_pct']===null?'—':sprintf('%+.1f%%',(float)$alert['delta_pct']) ?></b>
                </a>
                <?php endforeach ?>
                <p class="quiet" <?= $alerts?'hidden':'' ?>>No alerts for this selection.</p>
            </div>
            <a class="review-link" href="/drafts"><?= icon('drafts') ?> <?= $pending ?> <?= $pending===1?'draft':'drafts' ?> awaiting review <?= icon('arrow') ?></a>
        </div>
        <form class="quick-ask" action="/ask-analytics" method="post">
            <?= $csrf ?>
            <div><input type="text" name="question" required maxlength="2000" placeholder="Ask about campaign performance…" aria-label="Your question">
            <button aria-label="Ask analytics"><?= icon('arrow') ?></button></div>
            <a href="/ask-analytics"><?= icon('analytics') ?> Ask AdPilot</a>
            <a href="/reports?<?= e($rangeQuery) ?>"><?= icon('ads') ?> Reports</a>
        </form>
    </div>
</section>
