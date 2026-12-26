<?php declare(strict_types=1);
$reuse = array_column($library,null,'id')[filter_input(INPUT_GET,'reuse',FILTER_VALIDATE_INT)] ?? null;
$selected = $retry['campaign'] ?? $reuse['campaign_id'] ?? ($_GET['campaign'] ?? '');
$market = $retry['region'] ?? $reuse['region_code'] ?? $_GET['region'] ?? $intent['market'] ?? '';
if ($selected==='' && $market) {
    foreach ($campaigns as $candidate) {
        if ($candidate['region_code'] === $market) {
            $selected = $candidate['campaign_id'];
            break;
        }
    }
}
$brief = $retry['brief'] ?? $reuse['headline'] ?? $intent['brief'] ?? '';
$locale = $retry['locale'] ?? $reuse['locale'] ?? match ($market) {
    'DE'=>'de-DE', 'US'=>'en-US', 'UK'=>'en-GB', 'JP'=>'ja-JP', 'IN'=>'hi-IN', default=>$client['default_locale']
};
$angle = $retry['angle'] ?? match ($intent['count'] ?? 2) { 1=>'action', 5=>'five', default=>'both' };
?>
<div class="heading"><div><h1>Copy studio</h1><p>Generate localized variants for review. Every draft stays in your copy bank.</p></div>
<a class="button" href="/drafts"><?= icon('drafts') ?>Review queue · <?= $pending ?></a></div>
<?php if (!$campaigns): ?>
<section class="panel form"><h2>Import a campaign first</h2><p>Drafts need a campaign and region from this workspace.</p><a href="/ingest" class="button primary">Go to imports</a></section>
<?php else: ?>
<div class="plan-layout">
<form class="panel form" action="/draft-localized-copy" method="post">
<?= $csrf ?><h2><?= $reuse?'Revise variant #'.e($reuse['id']):'New localized draft' ?></h2>
<label>Campaign<select name="campaign_id" required>
<?php $options = []; foreach ($campaigns as $item) {
    $options[$item['campaign_id']]['name'] = $item['campaign_name'];
    $options[$item['campaign_id']]['regions'][] = $item['region_code'];
}
foreach ($options as $id => $option): ?>
<option value="<?= e($id) ?>" <?= (string)$id===$selected?'selected':'' ?> data-regions="<?= e(implode(',', $option['regions'])) ?>"><?= e($option['name']) ?> · <?= e($id) ?></option>
<?php endforeach ?></select></label>
<div class="split">
<label>Market<select name="region_code" required>
<?php foreach (array_unique(array_column($campaigns, 'region_code')) as $region): ?><option <?= $region===$market?'selected':'' ?>><?= e($region) ?></option><?php endforeach ?>
</select></label>
<label>Locale<input name="locale" value="<?= e($locale) ?>" <?= ($retry || $reuse)?'data-preserve':'' ?> maxlength="35" required></label>
</div>
<label>Creative brief<textarea name="brief" rows="4" placeholder="Describe your offer and audience" maxlength="3000" required><?= e($brief) ?></textarea></label>
<label>Variants<select name="angle">
<?php foreach (['both'=>'Two variants · Call to action and value','five'=>'Five variants · All angles',
    'action'=>'Call to action','value'=>'Customer value','question'=>'Question',
    'discovery'=>'Product discovery','invitation'=>'Invitation'] as $key=>$label): ?>
<option value="<?= $key ?>" <?= $angle===$key?'selected':'' ?>><?= $label ?></option>
<?php endforeach ?>
</select></label>
<?php if (!empty($_SESSION['offline'])): ?><p>Offline demo uses templates and keeps your brief in its original language. Turn it off under Workspace for AI translation.</p><?php endif ?>
<button class="primary"><?= icon('analytics') ?>Generate for review</button>
</form>
<aside class="panel form"><h2>Brand checks</h2><p>AdPilot uses regional guidelines and screens headlines and body text for banned terms.</p>
<div class="actions"><?php foreach (json_decode($client['banned_words_json'],true) as $term): ?><span class="tag"><?= e($term) ?></span><?php endforeach ?></div>
<a href="/upload-brand-doc">Manage brand guidelines <?= icon('arrow') ?></a>
<p>Check claims and translations before approving. In offline mode, AdPilot keeps the product wording and localizes the call to action.</p>
<?php if ($reuse): ?><div class="inset"><h3>Original variant</h3><p><?= e($reuse['body_text']) ?></p></div><?php endif ?></aside></div>
<?php endif ?>
<div class="section-title"><h2>Recent variants</h2><a href="/creative">Full copy bank <?= icon('arrow') ?></a></div>
<?php $library=array_slice($library,0,4); require __DIR__.'/variants.php'; ?>
