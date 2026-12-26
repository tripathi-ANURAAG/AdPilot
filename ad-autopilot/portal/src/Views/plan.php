<?php declare(strict_types=1);
$brief = $intent['question'] ?? '';
$name = preg_replace('/^(?:draft|create|build|plan)\s+(?:a\s+)?/i','',$brief);
$amount = preg_match('/\$([0-9,]+(?:\.\d{1,2})?)/',$brief,$match) ? str_replace(',','',$match[1]) : '';
$name = preg_replace('~\s+(?:at|for)\s+\$.*$~i','',$name);
$requested = filter_input(INPUT_GET,'region');
$marketCode = $plan['region_code'] ?? (in_array($requested,array_column($copies,'region_code'),true)
    ? $requested : ($copies ? reset($copies)['region_code'] : 'US'));
?>
<div class="heading"><div><h1><?= e($plan['name'] ?? 'New campaign') ?></h1><p>Version <?= e($plan['revision'] ?? 1) ?> · Local draft · Approved campaigns stay paused.</p></div><a href="/plans">Campaign plans <?= icon('arrow') ?></a></div>
<form method="post" action="/new-campaign" data-plan class="plan-layout">
    <?= $csrf ?><input type="hidden" name="id" value="<?= e($plan['id'] ?? '') ?>">
    <input type="hidden" name="revision" value="<?= e($plan['revision'] ?? 1) ?>">
    <section class="panel form">
        <h2>Campaign details</h2>
        <label>Name<input required maxlength="180" name="name" placeholder="Trail Essentials · Summer launch" value="<?= e($plan['name'] ?? mb_substr($name,0,180)) ?>"></label>
        <div class="split">
        <label>Objective<select name="objective"><?php foreach (['Sales','Leads','Traffic','Awareness'] as $option): ?><option <?= ($plan['objective'] ?? '')===$option?'selected':'' ?>><?= $option ?></option><?php endforeach ?></select></label>
        <label>Platform<select name="platform"><?php foreach (['Google Ads','Meta','TikTok','LinkedIn'] as $option): ?><option <?= ($plan['platform'] ?? '')===$option?'selected':'' ?>><?= $option ?></option><?php endforeach ?></select></label>
        <label>Daily budget (USD)<input type="number" min="0.01" max="999999999999.99" step="0.01" required name="daily_budget" value="<?= e($plan['daily_budget'] ?? $amount) ?>" placeholder="100.00"></label>
        <label>Region code<input name="region_code" pattern="[A-Z]{2}" maxlength="2" required value="<?= e($marketCode) ?>"></label>
        <label>Start date<input type="date" required name="start_date" value="<?= e($plan['start_date'] ?? gmdate('Y-m-d')) ?>"></label>
        <label>End date (optional)<input type="date" name="end_date" value="<?= e($plan['end_date'] ?? '') ?>"></label>
        </div>
        <label>Audience<input name="audience" required maxlength="255" value="<?= e($plan['audience'] ?? '') ?>" placeholder="Weekend hikers in the Pacific Northwest"></label>
        <label>Landing page<input name="destination" type="url" pattern="https://.+" maxlength="1000" required placeholder="https://example.com/collection" value="<?= e($plan['destination'] ?? '') ?>"></label>
        <label>Approved copy<select name="copy_id"><option value="">Attach later</option>
        <?php foreach ($copies as $copy): ?><option value="<?= e($copy['id']) ?>" data-region="<?= e($copy['region_code']) ?>" <?= $copy['id']===($plan['copy_id'] ?? null)?'selected':'' ?>><?= e($copy['region_code'].' · '.$copy['headline']) ?></option><?php endforeach ?>
        </select></label>
        <div class="actions"><button name="intent" value="save">Save draft</button><button class="primary" name="intent" value="submit">Submit for review <?= icon('arrow') ?></button></div>
    </section>
    <aside class="panel form readiness">
    <h2>Launch readiness</h2>
    <?php foreach (['Positive budget','Valid schedule','HTTPS destination','Audience defined','Approved regional copy'] as $step): ?>
        <div class="spread"><span><?= $step ?></span><b data-check>Check</b></div>
    <?php endforeach ?>
    <p>You can save a draft before attaching copy. Review requires an approved variant for the same market.</p>
    <a href="/drafts">Review copy <?= icon('arrow') ?></a>
    <small>These checks cover the local plan. Ad account limits, tracking and audience size require platform access.</small>
    </aside>
</form>
