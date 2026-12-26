<?php declare(strict_types=1); require __DIR__.'/period.php'; ?>
<div class="heading"><div><h1>Creative comparison</h1><p>Compare localized copy with its campaign and market context.</p></div><a class="button primary" href="/draft-localized-copy"><?= icon('plus') ?>New draft</a></div>
<section class="panel table-panel">
<div class="spread filters"><label class="search-box"><?= icon('search') ?><input type="search" placeholder="Search campaign, region or copy" aria-label="Search creative"></label>
<label class="inline">Status<select data-status><option value="">All variants</option><option value="pending_review">Pending review</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select></label>
<small data-count><?= count($library) ?> matches</small><button data-export="creative"><?= icon('export') ?>Export CSV</button></div>
<?php if ($library): ?>
<div class="scroll"><table class="metrics-table creative"><thead><tr><th><button data-sort>Copy variant <?= icon('down') ?></button></th><th>Status</th>
<?php foreach (['ctr','spend','conversions','cpa_usd','roas'] as $key): ?><th><button data-sort><?= $columns[$key] ?> <?= icon('down') ?></button></th><?php endforeach ?>
</tr></thead><tbody>
<?php foreach ($library as $copy):
    $matches = array_values(array_filter($campaigns,static fn($c)=>$c['campaign_id']===$copy['campaign_id'] && $c['region_code']===$copy['region_code']));
    $context = count($matches)===1 ? $matches[0] : null; ?>
<tr data-status="<?= e($copy['status']) ?>" data-variant="variant-<?= e($copy['id']) ?>"><td>
    <strong><?= e($copy['headline']) ?></strong>
    <small><?= e(($context['campaign_name'] ?? $copy['campaign_id']).' · '.$copy['region_code'].' · '.$copy['locale']) ?></small>
    <p><?= e($copy['body_text']) ?></p>
</td><td><span class="tag <?= e($copy['status']) ?>"><?= e(ucfirst(str_replace('_',' ',$copy['status']))) ?></span>
<small><?= e($copy['campaign_id']) ?> · #<?= e($copy['id']) ?></small></td>
<?php foreach (['ctr','spend','conversions','cpa_usd','roas'] as $key): ?><td data-value="<?= e($context[$key] ?? '') ?>"><?= metric($context[$key] ?? null,$key) ?></td><?php endforeach ?>
</tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?><p class="empty">Generate a draft in Copy studio to start comparing variants.</p><?php endif ?>
</section>
<p class="footnote">Metrics describe the whole campaign in each market. Variants share that context because the feed has no creative ID. A dash marks unavailable or ambiguous results. Local approvals never launch ads.</p>
<div class="section-title"><h2>Copy bank</h2><a href="/drafts">Review queue <?= icon('arrow') ?></a></div>
<?php require __DIR__.'/variants.php'; ?>
