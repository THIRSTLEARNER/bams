<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Permissions-Policy: camera=(self), microphone=(), geolocation=()");

// Static assets are served by AssetController with their own cache headers.
// Sending no-store here as well makes browsers revalidate every gallery photo,
// which leaves individual drift-wall tiles blank after an idle period.
$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (!preg_match('#(?:^|/)assets/|(?:^|/)favicon\.svg$#', $requestPath)) {
    header('Cache-Control: private, no-store, max-age=0, must-revalidate');
    header('Pragma: no-cache');
}
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000');
}

if (PHP_VERSION_ID < 80300) {
    $projectRoot = realpath(dirname(__DIR__));
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $mountPath = '';

    if (
        $projectRoot !== false
        && $documentRoot !== false
        && str_starts_with($projectRoot, $documentRoot . DIRECTORY_SEPARATOR)
    ) {
        $mountPath = rtrim(str_replace('\\', '/', substr($projectRoot, strlen($documentRoot))), '/');
    }

    $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $requestPath = is_string($requestPath) ? $requestPath : '/';
    if ($mountPath !== '' && ($requestPath === $mountPath || str_starts_with($requestPath, $mountPath . '/'))) {
        $requestPath = substr($requestPath, strlen($mountPath));
    }
    $routePath = '/' . trim($requestPath, '/');
    $routePath = $routePath === '/' ? '/' : rtrim($routePath, '/');
    $routes = require dirname(__DIR__) . '/config/legacy.php';
    $legacyScript = $routes['routes'][$routePath] ?? null;

    if (is_string($legacyScript) && $projectRoot !== false) {
        $script = realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $legacyScript));
        if ($script !== false && str_starts_with($script, $projectRoot . DIRECTORY_SEPARATOR) && is_file($script)) {
            $_SERVER['SCRIPT_NAME'] = $mountPath . ($routePath === '/' ? '/index.php' : $routePath);
            require $script;
            exit;
        }
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';
    exit;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

$documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$projectRoot = realpath(dirname(__DIR__));
if (
    $documentRoot !== false
    && $projectRoot !== false
    && str_starts_with($projectRoot, $documentRoot . DIRECTORY_SEPARATOR)
) {
    $mountPath = str_replace('\\', '/', substr($projectRoot, strlen($documentRoot)));
    $_SERVER['SCRIPT_NAME'] = rtrim($mountPath, '/') . '/index.php';
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
