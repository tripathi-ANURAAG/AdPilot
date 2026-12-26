<?php declare(strict_types=1); ?>
<div class="heading"><div><h1>Activity</h1><p>The latest 100 workspace events, including alerts, portal imports and review decisions.</p></div></div>
<section class="panel table-panel">
<?php if (!$events): ?><p class="empty">No activity yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Recorded</th><th>Event</th><th>Details</th></tr></thead><tbody>
<?php foreach ($events as $event): ?><tr><td><?= e($event['event_time']) ?></td><td><?= e($event['event_type']) ?></td>
<td><a href="/<?= e($event['section']) ?>"><?= e(mb_strimwidth($event['detail'],0,96,'…')) ?></a></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>
