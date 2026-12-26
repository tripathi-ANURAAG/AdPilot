<?php declare(strict_types=1); require __DIR__.'/period.php'; ?>
<div class="heading"><div><h1>Experiments</h1><p>Compare two campaign markets over the same reporting window.</p></div></div>
<?php if (count($campaigns)<2): ?><section class="panel form"><h2>Two groups needed</h2><p>Choose a wider reporting window or import another campaign or market.</p><a href="/ingest">Import results</a></section>
<?php else:
    $groups=[];
    foreach ($campaigns as $row) {
        $id = json_encode([$row['campaign_id'],$row['platform'],$row['region_code']],JSON_THROW_ON_ERROR);
        $groups[$id]=$row;
    }
    $first = filter_input(INPUT_GET,'a');
    $first = isset($groups[$first]) ? $first : array_key_first($groups);
    $second = filter_input(INPUT_GET,'b');
    $second = isset($groups[$second]) ? $second : array_key_first(array_diff_key($groups,[$first=>true]));
?>
<form class="form panel" method="get">
<?php foreach ($period as $key=>$value): ?><input type="hidden" name="<?= $key ?>" value="<?= e($value) ?>"><?php endforeach ?>
<div class="split">
<?php foreach (['a'=>$first,'b'=>$second] as $key=>$choice): ?>
<label>Group <?= strtoupper($key) ?><select name="<?= $key ?>">
<?php foreach ($groups as $id=>$group): ?><option value="<?= e($id) ?>" <?= $id===$choice?'selected':'' ?>><?= e($group['campaign_name'].' · '.$group['region_code'].' · '.$group['platform'].' · '.$group['campaign_id']) ?></option><?php endforeach ?>
</select></label>
<?php endforeach ?></div>
<button class="primary">Compare groups</button>
</form>
<?php if ($first===$second): ?><p>Choose two different groups to compare.</p>
<?php else: ?>
<section class="panel table-panel"><div class="scroll"><table>
<thead><tr><th>Metric</th><?php foreach (['A'=>$first,'B'=>$second] as $key=>$choice): ?><th><?= e($key.' · '.$groups[$choice]['campaign_name'].' · '.$groups[$choice]['region_code']) ?></th><?php endforeach ?></tr></thead>
<tbody><?php foreach ($columns as $key=>$label): ?><tr><td><?= $label ?></td>
<?php foreach ([$first,$second] as $choice): ?><td><?= metric($groups[$choice][$key],$key) ?></td><?php endforeach ?>
</tr><?php endforeach ?></tbody></table></div></section>
<p class="footnote">This comparison uses observed results. Differences in audience, platform and budget can affect outcomes. The feed contains no randomized assignments.</p>
<?php endif; endif ?>
