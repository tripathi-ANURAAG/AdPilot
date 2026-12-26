<?php declare(strict_types=1); require __DIR__.'/period.php'; ?>
<div class="spread switches">
<?php if (isset($reportName)): ?><a href="/reports">Back to live report</a>
<?php elseif ($trend): ?><button class="plain" data-open="save-report">Save report</button>
<dialog id="save-report"><form method="post" action="/reports" class="form"><?= $csrf ?>
<div class="spread"><h2>Save snapshot</h2><button type="button" data-close aria-label="Close"><?= icon('close') ?></button></div>
<input type="hidden" name="from" value="<?= e($dates['first_day']) ?>"><input type="hidden" name="to" value="<?= e($dates['last_day']) ?>">
<label>Report name<input name="name" maxlength="120" required value="Campaign results · <?= stamp($dates['last_day']) ?>"></label>
<button class="primary">Save report</button></form></dialog><?php endif ?>
<button class="plain" data-open="saved-reports">Saved reports (<?= count($saved) ?>)</button>
<dialog id="saved-reports"><div class="form"><div class="spread"><h2>Saved reports</h2><button data-close aria-label="Close"><?= icon('close') ?></button></div>
<?php if (!$saved): ?><p>Save the current report to keep a snapshot.</p><?php endif ?>
<?php foreach ($saved as $item): ?><a href="/reports?id=<?= e($item['id']) ?>"><?= e($item['name']) ?><small><?= e($item['created_at']) ?></small></a><?php endforeach ?>
</div></dialog></div>
<section class="panel form">
<div class="spread"><div><div class="eyebrow accent">Reports</div><h1><?= e($reportName ?? 'Results') ?></h1></div>
<div class="actions"><button data-print><?= icon('file') ?>Print report</button>
<?php if ($trend): ?><button data-export-all><?= icon('export') ?>Export full results</button><?php endif ?></div></div>
<p>Conversion value, ad delivery and spend across <?= count($markets) ?> markets · USD</p>
<?php if ($trend): ?><div class="actions switches"><a class="button selected" href="#results">Results</a><a class="button" href="#campaigns">Campaigns</a><a class="button" href="#markets">Markets</a><a class="button" href="#daily">Daily results</a></div><?php endif ?>
</section>
<?php if ($trend): ?>
<div id="results"><?php require __DIR__.'/results.php'; ?></div>
<?php foreach (['campaigns'=>'Campaigns','markets'=>'Markets','trend'=>'Daily results'] as $by=>$section): ?>
<div class="section-title" id="<?= $by==='trend'?'daily':$by ?>"><h2><?= $section ?></h2></div>
<?php require __DIR__.'/table.php'; endforeach; else: ?><p class="empty">No results in this period.</p><?php endif ?>
