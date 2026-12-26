<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Ask AdPilot</h1><p>Ask about imported results or start a draft for review.</p></div>
<?php if ($conversation): ?><form method="post" action="/ask-analytics"><?= $csrf ?><button name="clear" value="1">Clear chat</button></form><?php endif ?></div>
<section class="panel form chat">
<details><summary><?= icon('diagnostics') ?> How AdPilot answers</summary>
<p>Analytics runs read-only queries on this workspace’s campaign data. Expand the evidence to inspect the query. In offline mode, questions select a metric and grouping across the full feed. CTR in raw query rows is a ratio.</p>
<p>Audits show saved alerts from the latest seven days. A campaign or copy request opens an editable brief. You decide what to save. This session keeps the last six exchanges, and each question runs independently.</p></details>
<?php if (!$conversation): ?><div class="chat-intro"><?= icon('bot') ?><h2>What would you like to explore?</h2><p>Try comparing regions, reviewing anomalies or preparing a new campaign.</p></div><?php endif ?>
<?php foreach ($conversation as $i=>$entry): ?>
<div class="question" <?= $i===array_key_last($conversation)?'id="latest"':'' ?>><?= e($entry['question']) ?></div>
<div class="answer">
<?php if (isset($entry['result'])): $result=$entry['result']; $rows=$result['rows']; ?>
<?php if ($rows): $keys = array_keys($rows[0]); ?>
<h3>Results · <?= count($rows) ?> <?= count($rows)===1?'row':'rows' ?></h3>
<div class="scroll"><table><thead><tr><?php foreach ($keys as $key): ?><th><?= e($columns[$key] ?? ucfirst(str_replace('_',' ',(string)$key))) ?></th><?php endforeach ?></tr></thead>
<tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($keys as $key): ?>
<td><?= e(match ($key) {
    'spend_usd','revenue_usd','cpc_usd','cpa_usd' => is_numeric($row[$key] ?? null) ? metric($row[$key],'spend') : ($row[$key] ?? '—'),
    'roas' => is_numeric($row[$key] ?? null) ? metric($row[$key],'roas') : ($row[$key] ?? '—'),
    default => $row[$key] ?? '—',
}) ?></td>
<?php endforeach ?></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p>No records matched this question.</p><?php endif ?>
<details><summary>Evidence · View executed query</summary><pre><?= e($result['sql'] ?? '') ?></pre></details>
<?php elseif (isset($entry['audit'])): ?>
<h3>Account audit · <?= stamp($entry['dates']['first_day']) ?> – <?= stamp($entry['dates']['last_day']) ?></h3>
<?php if (!$entry['audit']): ?><p>No saved alerts for this window. Check coverage in Diagnostics.</p><?php endif ?>
<?php foreach ($entry['audit'] as $alert): $key=$alert['metric_name']; ?>
<p><strong><?= e($alert['region_code'].' · '.$alert['campaign_id'].' · '.($columns[$key] ?? $key)) ?></strong> moved from a seven-day baseline of <?= metric($alert['baseline_value'],$key) ?> to <?= metric($alert['current_value'],$key) ?> on <?= stamp($alert['report_date'],'M j') ?>.</p>
<?php endforeach ?>
<div class="actions"><a href="/alerts?days=7">View evidence <?= icon('arrow') ?></a><a href="/drafts">Review localized copy</a></div>
<?php elseif ($entry['action']==='plan'): ?>
<h3>Campaign plan</h3><p>Review the proposed name and daily budget, choose your audience and attach approved copy.</p>
<a class="button" href="/new-campaign?request=<?= e($entry['id']) ?>">Edit campaign brief <?= icon('arrow') ?></a>
<?php elseif ($entry['action']==='copy'): ?>
<h3><?= $entry['count'] === 1 ? 'Ad brief' : 'Copy variants' ?></h3>
<p>Check the market and language in Copy studio, then click <strong>Generate for review</strong>.</p>
<div class="inset"><h3><?= $entry['count'] === 1 ? '1 draft' : e($entry['count']).' variants' ?><?= isset($entry['market'])?' · '.e($entry['market']):'' ?></h3><p><?= e($entry['brief']) ?></p></div>
<a class="button" href="/draft-localized-copy?request=<?= e($entry['id']) ?>">Open brief in Copy studio <?= icon('arrow') ?></a>
<?php else: ?>
<h3>Budget proposal</h3><p>Choose a paused local plan and enter the proposed budget and reason. A reviewer must approve each change.</p>
<a class="button" href="/plans?request=<?= e($entry['id']) ?>">Choose campaign plan <?= icon('arrow') ?></a>
<?php endif ?>
</div>
<?php endforeach ?>
<form class="composer" action="/ask-analytics" method="post"><?= $csrf ?>
<div class="actions"><?php foreach (['Audit my account','CPA by region','Daily spend and revenue','Write 5 hooks for our summer sale','Draft a campaign'] as $prompt): ?>
<button type="button" class="prompt"><?= $prompt ?></button><?php endforeach ?></div>
<div class="actions"><textarea name="question" aria-label="Your question" rows="2" required maxlength="2000" placeholder="Ask about performance, markets or campaign plans…"></textarea>
<button class="primary" aria-label="Ask analytics"><?= icon('arrow') ?></button></div>
</form></section>
