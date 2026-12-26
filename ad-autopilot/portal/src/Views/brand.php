<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Brand library</h1><p>Give the copywriter guidance for each market.</p></div></div>
<div class="split">
<form class="panel form" action="/upload-brand-doc" method="post" enctype="multipart/form-data">
    <?= $csrf ?><h2>Upload brand guidelines</h2>
<?php if ($guide): ?><div class="inset">
<a href="/sample-guide" download><?= icon('export') ?> Download sample US guide</a>
<p>Enter US, choose the downloaded PDF and select Upload and index.</p></div><?php endif ?>
    <label>Region code<input type="text" name="region_code" maxlength="2" pattern="[A-Z]{2}" placeholder="US" required></label>
    <label class="file"><?= icon('file') ?>Choose a PDF<input name="file" type="file" accept=".pdf,application/pdf" required><small>Selectable text · Up to 200 pages and 10 MiB</small></label>
    <button class="primary"><?= icon('imports') ?>Upload and index</button>
</form>
<section class="panel table-panel"><div class="spread"><h2>Indexed documents</h2></div>
<?php if (!$documents): ?><p class="empty">Upload your first regional guide to use it in localized drafts.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Document</th><th>Region</th><th>Chunks</th></tr></thead>
<tbody><?php foreach ($documents as $doc): ?><tr><td><?= e($doc['filename']) ?><small><?= e($doc['uploaded_at']) ?></small></td><td><?= e($doc['region_code']) ?></td><td><?= e($doc['chunk_count']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?></section>
</div>
