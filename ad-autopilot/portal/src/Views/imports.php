<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Data imports</h1><p>Update daily campaign results for <?= e($client['name']) ?>.</p></div></div>
<div class="split">
<form class="panel form" action="/ingest" method="post" enctype="multipart/form-data">
    <?= $csrf ?><h2>Import campaign data</h2>
    <label class="file"><?= icon('imports') ?>Choose a CSV file<input name="file" type="file" accept=".csv,text/csv" required><small>UTF-8 · 10 MiB maximum</small></label>
    <button class="primary">Import CSV <?= icon('arrow') ?></button>
</form>
<section class="panel form"><h2>CSV format</h2>
<p>Use one row per platform, campaign, region and date. New rows replace matching records. Rows for other clients are skipped.</p>
<details><summary>View required columns</summary>
<p>platform, campaign_id, campaign_name, region_code, currency_code, report_date (YYYY-MM-DD), impressions, clicks, conversions. The client_id column is optional.</p>
<p>Include cost_local, cost_usd, revenue_local and revenue_usd in decimal units with up to six decimal places. For integer micros, use cost_micros_local, cost_micros_usd, revenue_micros_local and revenue_micros_usd instead.</p></details>
<?php if ($sample): ?><form action="/ingest" method="post"><?= $csrf ?><button name="sample" value="1">Load sample data</button></form><?php endif ?>
</section>
</div>
<section class="panel table-panel"><div class="spread"><h2>Recent imports</h2></div>
<?php if (!$runs): ?><p class="empty">Your import history will appear here.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Source</th><th>Started</th><th>Read</th><th>Changed</th><th>Status</th></tr></thead>
<tbody><?php foreach ($runs as $run): ?><tr><td><?= e($run['filename']) ?><?php if ($run['error_message']): ?><small><?= e($run['error_message']) ?></small><?php endif ?></td><td><?= e($run['started_at']) ?></td><td><?= e($run['rows_processed']) ?></td><td><?= e($run['rows_upserted']) ?></td><td><?= e($run['status']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?></section>
