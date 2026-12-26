<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function metric(mixed $number, string $key): string
{
    if ($number === null) {
        return '—';
    }
    $value = number_format((float) $number, in_array($key, ['impressions','clicks','conversions'], true) ? 0 : 2);
    return match ($key) {
        'ctr' => $value . '%', 'roas' => $value . '×',
        'cpc_usd', 'cpa_usd', 'spend', 'revenue' => '$' . $value, default => $value,
    };
}

function icon(string $key): string
{
    $path = match ($key) {
        'network'=>'M5 9a3 3 0 1 0 0-6 3 3 0 1 0 0 6M19 21a3 3 0 1 0 0-6 3 3 0 1 0 0 6M18 7a2 2 0 1 0 0-4 2 2 0 1 0 0 4M6 21a2 2 0 1 0 0-4 2 2 0 1 0 0 4M8 8l9 8M7 17l10-10',
        'minus'=>'M5 12h14',
        'fit'=>'M3 9V3h6M15 3h6v6M21 15v6h-6M9 21H3v-6M16 12a4 4 0 1 1-8 0 4 4 0 1 1 8 0',
        'expand'=>'M3 9V3h6M15 3h6v6M21 15v6h-6M9 21H3v-6M3 21l6-6M21 3l-6 6',
        'table'=>'M3 4h18v16H3zM3 9h18M3 14.5h18M10 9v11',
        'dashboard' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        'analytics' => 'M12 3l2.4 6.6L21 12l-6.6 2.4L12 21l-2.4-6.6L3 12l6.6-2.4zM19 1v5m-2.5-2.5h5',
        'drafts' => 'M9 5H5v16h14V5h-4M9 3h6v4H9zM8.5 14l2.4 2.4L16 11',
        'brand' => 'M2 6a2 2 0 012-2h5l3 3h8a2 2 0 012 2v9a2 2 0 01-2 2H4a2 2 0 01-2-2z',
        'imports' => 'M12 16V3M6 9l6-6 6 6M3 15v4a2 2 0 002 2h14a2 2 0 002-2v-4',
        'plus' => 'M12 5v14M5 12h14',
        'arrow' => 'M4 12h16m-7-7 7 7-7 7',
        'check' => 'M4 12l5 5L20 6',
        'close' => 'M6 6l12 12M6 18 18 6',
        'menu' => 'M3 6h18M3 12h18M3 18h18',
        'calendar' => 'M4 5h16v16H4zM8 3v4m8-4v4M4 10h16',
        'ctr' => 'M4 3l6 17 2.5-7.5L20 10zM13 13l7 7',
        'cpc_usd' => 'M12 2a10 10 0 100 20 10 10 0 100-20M15 8h-4a2 2 0 000 4h2a2 2 0 010 4H9m3-10v2m0 8v2',
        'cpa_usd' => 'M21 12a9 9 0 11-9-9M16 12a4 4 0 11-4-4M12 12l9-9m-4 0v4h4',
        'roas' => 'M3 17l6-6 4 4 8-9m-6 0h6v6',
        'globe' => 'M22 12a10 10 0 11-20 0 10 10 0 1120 0M2 12h20M12 2q-9 10 0 20 9-10 0-20',
        'ads' => 'M3 3v18h18M8 16V9m5 7V5m5 11v-4',
        'plan' => 'M9 15 6 12C9 6 15 3 21 3c0 6-3 12-9 15zm-3-3L2 11l3-4 6-1m1 12 1 4 4-3 1-6M6 16q-4 0-4 6 6 0 6-4M16 7a1.5 1.5 0 1 0 0 3 1.5 1.5 0 1 0 0-3',
        'plans' => 'M10 3h7l4 4v9H10zM16 3v5h5M7 7H5v12h10v-1M2 11v11h9',
        'generate' => 'm4 15-1 6 6-1L21 8q2-2-1-5-2-2-4 0zM13 21h8',
        'creative' => 'M12 2a10 10 0 1 0 0 20c5 0-1-6 4-6 9 0 6-14-4-14M7 11h.5v.5H7zm3-4h.5v.5H10zm5 0h.5v.5H15zm2 4h.5v.5H17z',
        'activity' => 'M2 12h5l3-8 4 16 3-8h5',
        'experiments' => 'M8 3h8M10 3v7L4 20q0 1 1 1h14q1 0 1-1l-6-10V3M7 15h10',
        'measurement' => 'M3 3v18h18M7 16l5-6 4 2 5-7m-5 0h5v5',
        'launch' => 'M4 12 9 17 20 6M12 3H3v18h18v-8',
        'diagnostics' => 'M12 2 3.5 6v6q0 7 8.5 10 8.5-3 8.5-10V6zM8.5 12l2.5 2.5 5-5',
        'decisions' => 'M12 3v17M7 21h10M3 6h18M6 6l-4 9q4 4 8 0zm12 0-4 9q4 4 8 0z',
        'alerts' => 'M4 17h16q-2-2-2-7a6 6 0 0 0-12 0q0 5-2 7M10 20q2 2 4 0',
        'settings' => 'M3 6h3m4 0h11M6 4h4v4H6zM3 12h11m4 0h3m-7-2h4v4h-4zM3 18h4m4 0h10M7 16h4v4H7z',
        'bot' => 'M5 8h14q1 0 1 2v8q0 2-2 2H6q-2 0-2-2v-8q0-2 1-2M12 8V4H9M9 13v3m6-3v3M2 13h2m16 0h2',
        'search' => 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0m-2 5 6 6',
        'light' => 'M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1',
        'dark' => 'M20.5 14A9 9 0 0 1 10 3a9 9 0 1 0 10.5 11',
        'system' => 'M3 4h18v13H3zM12 17v3m-4 0h8',
        'export' => 'M12 3v12m-6-6 6 6 6-6M3 15v6h18v-6',
        'verified' => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M8 12l3 3 5-6',
        'down' => 'M6 9l6 6 6-6',
        'copy' => 'M8 8h13v13H8zM15 5V3H3v12h2',
        'undo' => 'M3 4v7h7M3 11a9 9 0 1 1 1 6',
        'logout' => 'M11 4H4v16h7m-1-8h11m-5-5 5 5-5 5',
        default => 'M6 2h8l5 5v15H5V2zM14 2v6h5M9 13h6M9 17h6',
    };
    return '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $path . '"/></svg>';
}

function market(string $code): string
{
    $names = ['US'=>'United States', 'UK'=>'United Kingdom', 'DE'=>'Germany', 'IN'=>'India', 'JP'=>'Japan'];
    return '<span class="market"><i class="flag flag-' . e($code) . '"></i>' . e($names[$code] ?? $code) . '</span>';
}
function stamp(?string $date, string $format = 'M j, Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function themePicker(): void
{
    echo '<div class="themes" role="group" aria-label="Appearance">';
    foreach (['light','dark','system'] as $theme) {
        echo '<button type="button" data-theme-choice="'.$theme.'" title="'.ucfirst($theme).' theme" aria-label="'.ucfirst($theme).' theme">'.icon($theme).'</button>';
    }
    echo '</div>';
}

$nav = [
    ''=>['dashboard'=>['/', 'Overview'], 'ads'=>['/ads','Ads'], 'plan'=>['/new-campaign','New campaign'],
        'plans'=>['/plans','Campaign plans'], 'creative'=>['/creative','Creative'],
        'generate'=>['/draft-localized-copy','Copy studio'], 'reports'=>['/reports','Reports']],
    'Review'=>['measurement'=>['/measurement','Measurement'],'drafts'=>['/drafts','Review queue'], 'decisions'=>['/decisions','Decisions'],
        'alerts'=>['/alerts','Alerts'], 'activity'=>['/activity','Activity'],'experiments'=>['/experiments','Experiments']],
    'Workspace'=>['diagnostics'=>['/diagnostics','Diagnostics'], 'launch'=>['/launch-setup','Launch setup'], 'imports'=>['/ingest','Data imports'],
        'brand'=>['/upload-brand-doc','Brand library'], 'settings'=>['/settings','Settings'], 'analytics'=>['/ask-analytics','Ask AdPilot']],
];
$columns = ['spend'=>'Spend', 'impressions'=>'Impressions', 'clicks'=>'Clicks', 'ctr'=>'CTR', 'cpc_usd'=>'CPC',
    'conversions'=>'Conversions','cpa_usd'=>'CPA','revenue'=>'Revenue','roas'=>'ROAS'];
if (isset($dates)) {
    $period = $days ? ['days'=>$days] : ['from'=>$dates['first_day'],'to'=>$dates['last_day']];
    $rangeQuery = http_build_query($period);
    $span = $dates['first_day'] ? (int) (new DateTimeImmutable($dates['first_day']))->diff(new DateTimeImmutable($dates['last_day']))->days + 1 : 0;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · AdPilot</title>
<link rel="icon" href="/adpilot.svg" type="image/svg+xml">
<link rel="stylesheet" href="/portal.css">
<link rel="stylesheet" href="/network.css">
<script src="/portal.js"></script>
<?php $map = $page === 'dashboard' && !empty($trend); if ($map): ?>
<script defer src="/network.js"></script>
<?php endif ?>
</head>
<body class="<?= $map ? 'atlas' : '' ?>">
<div id="startup" role="status">
    <div class="boot-mark"><img width="60" height="60" alt="" src="/adpilot.svg"></div>
    <strong>Cross-Border Ad Intelligence &amp;<br> Localization Autopilot</strong>
    <div class="boot-track"></div>
    <span><i></i> Workspace ready</span>
</div>
<aside id="sidebar">
    <a href="/" class="wordmark"><img width="32" height="32" src="/adpilot.svg" alt="">
    <div><strong>AdPilot</strong><small><?= e($client['name']) ?></small></div></a>
    <nav aria-label="Workspace">
    <?php foreach ($nav as $group => $links): ?>
        <?php if ($group): ?><div class="eyebrow"><?= $group ?></div><?php endif ?>
        <?php foreach ($links as $key => [$url, $text]):
            $count = match ($key) {'drafts'=>$pending,'decisions'=>$waiting, default=>0}; ?>
        <a href="<?= $url ?>" <?= $page === $key ? 'aria-current="page"' : '' ?>><?= icon($key) . $text ?>
        <?php if ($count): ?><b class="badge"><?= $count ?></b><?php endif ?></a>
        <?php endforeach ?>
    <?php endforeach ?>
    </nav>
    <div class="sidebar-end"><a href="/settings"><?= icon('globe') ?><?= e($client['default_locale']) ?> · USD</a></div>
</aside>
<button type="button" id="backdrop" aria-label="Close navigation"></button>
<div class="shell">
    <header>
        <button id="menu" aria-label="Toggle navigation" aria-controls="sidebar" aria-expanded="false"><?= icon('menu') ?></button>
        <a class="brand-link" href="/"><img width="35" height="35" src="/adpilot.svg" alt=""><span>AdPilot<small><?= e($client['name']) ?></small></span></a>
        <?php if ($map): ?>
        <div class="map-tools" role="group" aria-label="Network controls">
            <div><button data-mode="network" title="Market network" aria-label="Market network" aria-pressed="true"><?= icon('network') ?></button>
            <button data-mode="table" title="Market table" aria-label="Market table" aria-pressed="false"><?= icon('table') ?></button></div>
            <div><button data-map="plus" title="Zoom in" aria-label="Zoom in"><?= icon('plus') ?></button>
            <button data-map="minus" title="Zoom out" aria-label="Zoom out"><?= icon('minus') ?></button></div>
            <div><button data-map="fit" title="Reset view" aria-label="Reset view"><?= icon('fit') ?></button></div>
            <div><button data-map="expand" title="Toggle full screen" aria-label="Toggle full screen"><?= icon('expand') ?></button></div>
        </div>
        <?php else: ?>
        <strong><?= e($title) ?></strong>
        <?php endif ?>
        <div class="tools">
            <?php if ($map): ?>
            <a class="new-plan" href="/new-campaign" aria-label="New campaign"><?= icon('plus') ?><span>New campaign</span></a>
            <?php else: ?>
            <?php themePicker() ?>
            <a class="trust" href="/diagnostics"><?= icon('diagnostics') ?>Trust</a>
            <?php endif ?>
            <a href="/alerts" aria-label="Alerts" title="View alerts"><?= icon('alerts') ?></a>
            <button data-open="search" title="Search pages (Ctrl + K)" aria-label="Search pages"><?= icon('search') ?></button>
            <?php if ($workspaces): ?>
            <button class="switch-client" type="button" data-open="workspaces" title="Switch workspace" aria-label="Switch workspace" aria-haspopup="dialog" data-offline="<?= !empty($_SESSION['offline'])?'yes':'no' ?>">
                <b><?= e(mb_strtoupper(mb_substr($client['name'],0,2))) ?></b><span><?= !empty($_SESSION['offline']) ? 'Offline demo' : 'Workspace' ?></span><?= icon('down') ?>
            </button>
            <?php else: ?>
            <a href="/settings" class="account" title="Workspace settings" aria-label="Workspace settings"><?= e(mb_strtoupper(mb_substr($client['name'],0,2))) ?></a>
            <?php endif ?>
        </div>
    </header>
    <main>
        <?php if (isset($flash)): ?><div role="status" class="notice <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif ?>
        <?php require __DIR__ . '/' . $page . '.php'; ?>
    </main>
</div>
<?php if ($page !== 'analytics' && !$map): ?><a class="assistant" href="/ask-analytics"><?= icon('analytics') ?>Ask AdPilot</a><?php endif ?>
<?php if ($workspaces): ?>
<dialog id="workspaces" aria-labelledby="workspace-title">
    <form class="form" method="post" action="/workspace">
        <?= $csrf ?>
        <div class="spread"><h2 id="workspace-title">Demo workspaces</h2><button type="button" data-close aria-label="Close"><?= icon('close') ?></button></div>
        <p>Open a sample account. This clears chat history and refreshes forms for this browser session.</p>
        <?php foreach ($workspaces as $id=>$name): ?>
        <label class="client-choice"><input type="radio" name="workspace" value="<?= $id ?>" <?= $id===(int)$client['id']?'checked':'' ?> required>
            <span><?= e($name) ?><small><?= $id===1?'Google Ads · Trail Essentials':'Meta · Everyday Home' ?></small></span>
        </label>
        <?php endforeach ?>
        <label class="client-choice"><input type="checkbox" name="offline" value="1" <?= !empty($_SESSION['offline'])?'checked':'' ?>>
            <span>Offline demo<small>Use local templates for chat and copy. This leaves the scheduled worker unchanged.</small></span>
        </label>
        <div class="spread"><a href="/settings"><?= icon('settings') ?> Settings</a><button class="primary">Open workspace <?= icon('arrow') ?></button></div>
    </form>
</dialog>
<?php endif ?>
<dialog id="search" aria-label="Search workspace">
    <div class="actions"><?= icon('search') ?><input type="search" aria-label="Search pages" autofocus placeholder="Search pages and tools">
        <button data-close aria-label="Close search"><?= icon('close') ?></button></div>
    <div class="search-results"></div><small>Enter to open · Esc to close</small>
</dialog>
</body>
</html>
