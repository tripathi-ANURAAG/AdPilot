<?php declare(strict_types=1);
$amount = preg_match('/\$([0-9,]+(?:\.\d{1,2})?)/',$intent['question'] ?? '',$match) ? str_replace(',','',$match[1]) : '';
?>
<div class="heading"><div><h1>Campaign plans</h1><p>Prepare a campaign, then submit it for local approval.</p></div><a href="/new-campaign" class="button primary"><?= icon('plus') ?>New campaign</a></div>
<?php if (!$plans): ?><section class="panel form"><h2>No campaign plans yet</h2>
<p>Start with a budget, audience and landing page. Attach approved copy before you submit.</p>
<div class="actions"><a href="/new-campaign" class="button"><?= icon('plan') ?>Create your first plan</a><a href="/drafts">Review copy</a></div></section><?php endif ?>
<?php foreach ($plans as $plan): $last = $decisions[$plan['latest']] ?? null; ?>
<article class="panel form" id="plan-<?= e($plan['id']) ?>">
<div class="spread"><h2><?= e($plan['name']) ?></h2><span class="tag <?= e($plan['status']) ?>"><?= e(ucfirst(str_replace('_',' ',$plan['status']))) ?></span></div>
<div class="actions"><?= market($plan['region_code']) ?> · <?= e($plan['platform']) ?> · <?= e($plan['objective']) ?> · <strong><?= metric($plan['daily_budget'],'spend') ?>/day</strong></div>
<p><?= e($plan['audience']) ?> · <?= stamp($plan['start_date']) ?> – <?= $plan['end_date'] ? stamp($plan['end_date']) : 'Open end' ?></p>
<details><summary>Destination and copy</summary><p><?= e($plan['destination']) ?></p><h3><?= e($plan['headline'] ?? 'No copy attached') ?></h3><p><?= e($plan['body_text']) ?></p></details>
<?php if ($plan['status']==='draft'): ?><a href="/new-campaign?id=<?= e($plan['id']) ?>">Edit and submit <?= icon('arrow') ?></a>
<?php elseif ($plan['waiting']): ?><a href="/decisions#decision-<?= e($plan['waiting']) ?>">View pending decision <?= icon('arrow') ?></a>
<?php elseif ($plan['status']==='paused'): ?>
<details <?= $amount?'open':'' ?>><summary>Propose budget change</summary><form action="/plans" method="post" class="inset form">
<?= $csrf ?><input type="hidden" name="id" value="<?= e($plan['id']) ?>"><input type="hidden" name="revision" value="<?= e($plan['revision']) ?>">
<label>Proposed daily budget (USD)<input type="number" step="0.01" min="0.01" max="999999999999.99" name="daily_budget" value="<?= e($amount) ?>" required></label>
<label>Reason for the change<input name="reason" required maxlength="500"></label>
<button class="primary" name="intent" value="budget">Submit for review</button></form></details>
<?php if ($last && $last['kind']!=='rollback'): ?>
<form method="post" action="/plans" class="actions"><?= $csrf ?><input type="hidden" name="id" value="<?= e($plan['id']) ?>"><input type="hidden" name="revision" value="<?= e($plan['revision']) ?>">
<button name="intent" value="rollback"><?= icon('undo') ?>Propose rollback</button>
<small><?= $last['kind']==='create'?'Archive this plan':'Restore '.metric($last['previous_budget'],'spend').'/day' ?> after approval.</small></form>
<?php endif; endif ?>
</article>
<?php endforeach ?>
