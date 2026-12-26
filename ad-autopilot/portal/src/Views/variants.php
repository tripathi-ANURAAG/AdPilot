<?php declare(strict_types=1); ?>
<?php if ($library): ?><div class="grid variants">
<?php foreach ($library as $copy): ?>
<article class="panel form" id="variant-<?= e($copy['id']) ?>">
<div class="spread"><h2>Variant #<?= e($copy['id']) ?></h2><span class="tag <?= e($copy['status']) ?>"><?= e(ucfirst(str_replace('_',' ',$copy['status']))) ?></span></div>
<div class="actions"><?= market($copy['region_code']) ?><small><?= e($copy['locale'].' · '.$copy['campaign_id']) ?></small></div>
<div id="text-<?= e($copy['id']) ?>" lang="<?= e($copy['locale']) ?>" dir="auto"><h3><?= e($copy['headline']) ?></h3><p><?= e($copy['body_text']) ?></p></div>
<small>Headline <?= mb_strlen($copy['headline']) ?> characters · Body <?= mb_strlen($copy['body_text']) ?> characters</small>
<div class="<?= $copy['banned_word_passed']?'good':'bad' ?>"><?= icon($copy['banned_word_passed']?'verified':'close') ?> Banned-word check <?= $copy['banned_word_passed']?'passed':'failed' ?></div>
<div class="actions"><button data-copy="text-<?= e($copy['id']) ?>">Copy</button>
<button data-open="edit-<?= e($copy['id']) ?>">Edit copy</button>
<a href="/draft-localized-copy?reuse=<?= e($copy['id']) ?>" class="button">Regenerate</a>
<?php if ($copy['status']==='pending_review'): ?><a href="/drafts#draft-<?= e($copy['id']) ?>">Review <?= icon('arrow') ?></a><?php endif ?></div>
<dialog id="edit-<?= e($copy['id']) ?>"><form class="form" method="post" action="/creative">
<?= $csrf ?><input type="hidden" name="draft_id" value="<?= e($copy['id']) ?>">
<div class="spread"><h2>Edit copy · <?= e($copy['locale']) ?></h2><button aria-label="Close" type="button" data-close><?= icon('close') ?></button></div>
<label>Headline<input required name="headline" maxlength="255" value="<?= e($copy['headline']) ?>"></label>
<label>Primary text<textarea name="body_text" maxlength="4000" rows="5" required><?= e($copy['body_text']) ?></textarea></label>
<p>Edits create a separate draft and must pass the word check again.</p>
<button class="primary">Save for review</button>
</form></dialog>
</article>
<?php endforeach ?></div><?php else: ?><p class="panel empty">New variants will appear here.</p><?php endif ?>
