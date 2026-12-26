<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Review queue</h1><p>Approving a draft records your decision without publishing it.</p></div><a class="button" href="/draft-localized-copy"><?= icon('generate') ?>Copy studio</a></div>
<?php if (!$queue): ?><section class="panel form"><h2>No drafts waiting for review</h2><a href="/draft-localized-copy" class="button primary"><?= icon('plus') ?>Create a draft</a></section><?php endif ?>
<div class="grid variants">
<?php foreach ($queue as $draft): ?>
<article class="panel form review">
    <div class="spread" id="draft-<?= e($draft['id']) ?>"><h2><?= icon('generate') ?> Variant #<?= e($draft['id']) ?></h2><span class="tag pending">Pending review</span></div>
    <div class="actions"><?= market($draft['region_code']) ?><small><?= e($draft['locale']) ?> · <?= e($draft['campaign_id']) ?></small></div>
    <dl lang="<?= e($draft['locale']) ?>"><dt>Headline</dt><dd dir="auto"><?= e($draft['headline']) ?></dd><dt>Primary text</dt><dd dir="auto"><?= e($draft['body_text']) ?></dd></dl>
    <div class="<?= $draft['banned_word_passed'] ? 'good':'bad' ?>"><?= icon($draft['banned_word_passed']?'verified':'close') ?> <?= $draft['banned_word_passed'] ? 'Word check passed' : 'Word check failed' ?></div>
    <form action="/reject" method="post" class="spread">
        <?= $csrf ?><input type="hidden" name="draft_id" value="<?= e($draft['id']) ?>">
        <small><?= e($draft['created_at']) ?></small>
        <div class="actions"><?php if ($draft['banned_word_passed']): ?><button class="approve" formaction="/approve"><?= icon('diagnostics') ?>Approve</button><?php endif ?>
        <button class="danger" formaction="/reject"><?= icon('close') ?>Reject</button></div>
    </form>
</article>
<?php endforeach ?>
</div>
<a href="/creative" class="button"><?= icon('creative') ?>View reviewed copy</a>
