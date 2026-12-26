<?php
declare(strict_types=1);

use Portal\Config\Database;
use Portal\Config\Env;
use Portal\Config\Workspace;
use Portal\Controllers\PlanController;
use Portal\Controllers\{AnalyticsController, BrandDocController, DashboardController, DraftApprovalController, IngestionController};

ini_set('display_errors', '0');
spl_autoload_register(static function (string $name): void {
    if (str_starts_with($name, 'Portal\\')) {
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($name, 7)) . '.php';
    }
});

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('Referrer-Policy: same-origin');
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
$method = $_SERVER['REQUEST_METHOD'];
$assets = ['/portal.css'=>'text/css; charset=utf-8','/portal.js'=>'text/javascript; charset=utf-8',
    '/network.js'=>'text/javascript; charset=utf-8','/network.css'=>'text/css; charset=utf-8',
    '/inter.woff2'=>'font/woff2','/Inter-LICENSE.txt'=>'text/plain; charset=utf-8','/adpilot.svg'=>'image/svg+xml'];
if ($method === 'GET' && isset($assets[$path])) {
    header('Content-Type: ' . $assets[$path]);
    readfile(dirname(__DIR__) . '/src/Views' . $path);
    exit;
}

$routes = [
    'POST /workspace' => [DashboardController::class, 'switchWorkspace'],
    'GET /sample-guide' => [BrandDocController::class, 'guide'],
    'GET /' => [DashboardController::class, 'show'],
    'GET /ads' => [DashboardController::class, 'ads'],
    'GET /experiments' => [DashboardController::class, 'experiments'],
    'GET /launch-setup' => [DashboardController::class, 'launch'],
    'GET /measurement' => [DashboardController::class, 'measurement'],
    'GET /creative' => [DashboardController::class, 'creative'],
    'POST /creative' => [DraftApprovalController::class, 'revise'],
    'GET /reports' => [DashboardController::class, 'reports'],
    'POST /reports' => [DashboardController::class, 'saveReport'],
    'GET /alerts' => [DashboardController::class, 'alerts'],
    'GET /activity' => [DashboardController::class, 'activity'],
    'GET /diagnostics' => [DashboardController::class, 'diagnostics'],
    'GET /settings' => [DashboardController::class, 'settings'],
    'GET /plans' => [PlanController::class, 'index'],
    'GET /new-campaign' => [PlanController::class, 'form'],
    'POST /new-campaign' => [PlanController::class, 'save'],
    'POST /plans' => [PlanController::class, 'change'],
    'GET /decisions' => [PlanController::class, 'decisions'],
    'POST /decisions' => [PlanController::class, 'review'],
    'GET /ingest' => [IngestionController::class, 'show'],
    'POST /ingest' => [IngestionController::class, 'ingest'],
    'GET /upload-brand-doc' => [BrandDocController::class, 'show'],
    'POST /upload-brand-doc' => [BrandDocController::class, 'upload'],
    'GET /ask-analytics' => [AnalyticsController::class, 'show'],
    'POST /ask-analytics' => [AnalyticsController::class, 'ask'],
    'GET /drafts' => [DraftApprovalController::class, 'queue'],
    'GET /draft-localized-copy' => [DraftApprovalController::class, 'form'],
    'POST /draft-localized-copy' => [DraftApprovalController::class, 'generate'],
    'POST /approve' => [DraftApprovalController::class, 'approve'],
    'POST /reject' => [DraftApprovalController::class, 'reject'],
];

try {
    if ($method === 'GET' && $path === '/health') {
        Database::connect()->query('SELECT id FROM clients LIMIT 0');
        header('Content-Type: application/json');
        exit('{"status":"ok"}');
    }
    $route = $routes["$method $path"] ?? null;
    if (!$route) {
        http_response_code(404);
        exit('Page not found.');
    }
    session_name('adpilot');
    if (!session_start([
        'use_strict_mode' => 1, 'use_only_cookies' => 1, 'cookie_httponly' => 1,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) || str_starts_with(Env::get('PORTAL_BASE_URL', 'http://localhost'), 'https://'),
    ])) {
        throw new RuntimeException('Session storage is unavailable.');
    }
    $db = Database::connect();
    $configured = Env::clientId();
    $choices = Workspace::choices($db);
    $active = $_SESSION['client_id'] ?? null;
    if (!isset($choices[$active]) && ($active !== $configured || !empty($_SESSION['offline']))) {
        Workspace::enter($configured);
    }
    if ($method === 'POST') {
        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)
            || isset($_POST['client_id']) || isset($_GET['client_id'])) {
            http_response_code(403);
            exit('Invalid session or request token. Reload the form and try again.');
        }
    }
    [$controller, $action] = $route;
    (new $controller($db, $_SESSION['client_id'], $choices))->$action();
} catch (DomainException $error) {
    if ($method === 'POST') {
        $_SESSION['flash'] = ['error', $error->getMessage()];
        $back = in_array($path, ['/approve','/reject'], true) ? '/drafts' : $path;
        header("Location: $back", true, 303);
    } else {
        http_response_code(404);
        echo 'Workspace unavailable.';
    }
} catch (Throwable $error) {
    error_log(sprintf('Portal %s at %s line %d', $error::class, basename($error->getFile()), $error->getLine()));
    http_response_code(503);
    echo 'The portal is temporarily unavailable. Please try again.';
}
