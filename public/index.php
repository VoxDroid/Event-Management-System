<?php

declare(strict_types=1);

// Allow PHP's built-in cli-server to serve existing static files directly (never PHP scripts)
if (PHP_SAPI === 'cli-server') {
    $reqPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $candidate = realpath(__DIR__ . $reqPath);
    $realPublic = realpath(__DIR__);
    if (
        $reqPath !== '/'
        && $candidate !== false
        && $realPublic !== false
        && str_starts_with($candidate, $realPublic . DIRECTORY_SEPARATOR)
        && is_file($candidate)
        && !str_ends_with(strtolower($candidate), '.php')
    ) {
        return false;
    }
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
header_remove('X-Powered-By');

require_once dirname(__DIR__) . '/vendor/autoload.php';

use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\Router;
use VoxDroid\EMS\Security;

/** @var Config $config */
$config = require dirname(__DIR__) . '/config/app.php';
date_default_timezone_set($config->timezone);

$trustedProxies = array_filter(array_map('trim', explode(',', (string) (getenv('APP_TRUSTED_PROXIES') ?: ''))));
$remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$fromTrustedProxy = $remoteAddr !== '' && in_array($remoteAddr, $trustedProxies, true);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
    || ($fromTrustedProxy && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

session_name($config->sessionName);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps,
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    $pdo = Database::connect($config);
    Database::migrate($pdo);

    $router = new Router($pdo, dirname(__DIR__) . '/templates', $config->appName);
    $response = $router->dispatch(
        $method,
        (string) ($_SERVER['REQUEST_URI'] ?? '/'),
        $_GET,
        $_POST,
        $_SESSION,
        date('Y-m-d H:i:s')
    );

    if (!empty($response['destroy_session'])) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] !== '' ? $params['samesite'] : 'Lax',
            ]);
        }
        session_destroy();
    } elseif (!empty($response['regenerate_session'])) {
        session_regenerate_id(true);
    }

    http_response_code($response['status']);
    foreach ($response['headers'] as $name => $value) {
        header($name . ': ' . $value);
    }
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    if ($method !== 'HEAD') {
        echo $response['body'];
    }
} catch (\Throwable $e) {
    error_log('[EMS] Unhandled exception: ' . $e->getMessage());
    http_response_code(500);
    foreach (Security::headers() as $name => $value) {
        header($name . ': ' . $value);
    }
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    $reqPath = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
    if (str_starts_with($reqPath, '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        if ($method !== 'HEAD') {
            echo '{"error":"Internal Server Error"}';
        }
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        if ($method !== 'HEAD') {
            echo 'Internal Server Error';
        }
    }
}
