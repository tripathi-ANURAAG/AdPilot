<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Decisions</h1><p>Approval updates local plans only. No money is spent.</p></div><a href="/plans" class="button"><?= icon('plans') ?>Campaign plans</a></div>
<?php if (!$decisions): ?><section class="panel form"><h2>No proposals yet</h2><p>Submitted campaign plans, budget changes and rollbacks appear here.</p><a href="/new-campaign">Start a campaign plan <?= icon('arrow') ?></a></section><?php endif ?>
<?php foreach ($decisions as $decision):
    $kind = $decision['kind'];
    $status = $decision['status']; ?>
<article class="panel form" id="decision-<?= e($decision['id']) ?>">
<div class="spread"><h2><?= ['create'=>'Create paused campaign','budget'=>'Set daily budget','rollback'=>'Roll back change'][$kind] ?> · <?= e($decision['name']) ?></h2>
<span class="tag <?= e($status) ?>"><?= e(ucfirst(str_replace('_',' ',$status))) ?></span></div>
<small><?= e($decision['created_at']) ?> · <?= e($decision['platform']) ?> · <?= e($decision['objective']) ?> · <?= e($decision['region_code']) ?></small>
<div class="inset"><?php if ($decision['previous_budget']): ?><?= metric($decision['previous_budget'],'spend') ?>/day → <?php endif ?>
<strong><?= $decision['proposed_budget'] ? metric($decision['proposed_budget'],'spend').'/day' : 'Archive plan' ?></strong>
<?= $decision['delta']!==null ? '('.sprintf('%+.1f%%',(float)$decision['delta']).')':'' ?>
<p><?= e($decision['reason']) ?></p></div>
<details <?= $kind==='create' && $status==='pending_review'?'open':'' ?>><summary>Review plan and copy</summary>
<p><?= e($decision['audience']) ?> · <?= stamp($decision['start_date']) ?> – <?= $decision['end_date'] ? stamp($decision['end_date']) : 'Open end' ?></p>
<p><?= e($decision['destination']) ?></p><h3><?= e($decision['headline']) ?></h3><p><?= e($decision['body_text']) ?></p></details>
<?php if ($status==='pending_review'): ?><form action="/decisions" method="post" class="actions">
<?= $csrf ?><input type="hidden" name="id" value="<?= e($decision['id']) ?>">
<button class="approve" name="decision" value="approve"><?= icon('diagnostics') ?>Approve locally</button>
<button class="danger" name="decision" value="reject"><?= icon('close') ?>Reject</button></form>
<?php else: ?><div class="spread"><small>Reviewed <?= e($decision['reviewed_at']) ?></small><a href="/plans#plan-<?= e($decision['plan_id']) ?>">View plan <?= icon('arrow') ?></a></div><?php endif ?>
</article>
<?php endforeach ?>
