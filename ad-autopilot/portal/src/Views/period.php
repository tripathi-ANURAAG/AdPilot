<?php declare(strict_types=1); ?>
<div class="spread period">
    <div><?= e($client['name']) ?><?php if (isset($reportName)): ?> · Saved <?= e($savedAt) ?><?php endif ?></div>
    <div class="actions">
    <?php if (!isset($reportName)): ?>
        <form method="get" class="range"><?= icon('calendar') ?>
        <?php if ($page==='ads'): ?><input type="hidden" name="by" value="<?= e($by) ?>"><?php endif ?>
        <select name="days" aria-label="Reporting window ending on latest import">
            <?php foreach ([1,7,30,90,0] as $n): ?><option value="<?= $n ?>" <?= $n === $days ? 'selected' : '' ?>><?= match($n){0=>'Custom dates',1=>'Latest day',default=>"Last $n days"} ?></option><?php endforeach ?>
        </select><?= icon('down') ?><noscript><button>Apply</button></noscript></form>
        <dialog id="dates" aria-label="Date range"><form method="get" class="form">
            <div class="spread"><h2>Custom dates</h2><button type="button" data-close aria-label="Close"><?= icon('close') ?></button></div>
            <?php if ($page==='ads'): ?><input type="hidden" name="by" value="<?= e($by) ?>"><?php endif ?>
            <label>From<input type="date" name="from" value="<?= e($dates['first_day']) ?>" required></label>
            <label>To<input type="date" name="to" value="<?= e($dates['last_day']) ?>" required></label>
            <button class="primary">Apply dates</button>
        </form></dialog>
    <?php endif ?>
    <?php if ($span): ?><button type="button" class="plain" <?= !isset($reportName) ? 'data-open="dates"' : 'disabled' ?>><?= stamp($dates['first_day'],'M j') ?> – <?= stamp($dates['last_day']) ?></button><?php endif ?>
    </div>
</div>
