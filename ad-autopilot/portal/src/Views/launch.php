<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Launch setup</h1><p>Check regional coverage before submitting a local campaign plan.</p></div><a href="/new-campaign" class="button primary"><?= icon('plan') ?>New campaign</a></div>
<section class="form panel"><h2>Workspace readiness</h2>
<?php foreach ([
    ['Campaign feed',(bool)$readiness,'Import campaign and region data to start drafting.','/ingest'],
    ['Copy worker',$store!==null,$store?'Qdrant mode · '.$store:'Check the worker connection.','/diagnostics'],
    ['Regional copy',(bool)array_filter(array_column($readiness,'approved')),'Each proposed campaign needs approved copy for its own market.','/drafts'],
] as [$label,$ready,$description,$url]): ?>
<div class="inset spread"><div><h3><?= $label ?></h3><p><?= e($description) ?></p></div><a href="<?= $url ?>" class="<?= $ready?'good':'warning' ?>"><?= $ready?'Available':'Check' ?> <?= icon('arrow') ?></a></div>
<?php endforeach ?></section>
<?php if ($readiness): ?>
<section class="panel table-panel"><div class="spread"><h2>Market readiness</h2><a href="/upload-brand-doc">Brand library <?= icon('arrow') ?></a></div>
<div class="scroll"><table><thead><tr><th>Market</th><th>Last result</th><th>Campaign IDs</th><th>PDFs uploaded</th><th>Approved variants</th><th>Next step</th></tr></thead>
<tbody><?php foreach ($readiness as $row): ?><tr><td><?= market($row['region_code']) ?></td><td><?= stamp($row['latest']) ?></td><td><?= e($row['campaign_count']) ?></td><td><?= e($row['documents']) ?></td>
<td><?= e($row['approved']) ?></td><td><?php if ($row['approved']): ?><a href="/new-campaign?region=<?= e($row['region_code']) ?>">Plan campaign</a><?php else: ?><a href="/draft-localized-copy?region=<?= e($row['region_code']) ?>">Create copy</a><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div></section>
<?php endif ?>
<p>Upload counts reflect stored documents.
<?php if ($store==='local'): ?>The local brand index persists across restarts.
<?php elseif ($store==='memory'): ?>In memory mode, re-index your PDFs after restarting the worker.
<?php endif ?>Budget, dates and destination are checked when you create a plan.</p>
