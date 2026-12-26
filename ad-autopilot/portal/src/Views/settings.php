<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Workspace settings</h1><p>Display preferences are saved in this browser.</p></div></div>
<div class="grid"><section class="panel form"><h2><?= e($client['name']) ?></h2>
<div class="spread">Appearance <?php themePicker() ?></div><div class="spread">Default locale <strong><?= e($client['default_locale']) ?></strong></div>
<div class="spread">Reporting currency <strong>USD</strong></div><div class="spread">Publishing <strong>Local review only</strong></div>
<a href="/diagnostics">Check connections <?= icon('arrow') ?></a></section>
<section class="panel form"><h2>Brand controls</h2><p>Generated copy is checked against these workspace terms before it enters review.</p>
<div class="actions"><?php foreach (json_decode($client['banned_words_json'],true) as $term): ?><span class="tag"><?= e($term) ?></span><?php endforeach ?></div>
<a href="/upload-brand-doc">Manage regional guidelines <?= icon('arrow') ?></a></section></div>
