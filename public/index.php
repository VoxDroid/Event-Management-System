<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\Router;

/** @var Config $config */
$config = require dirname(__DIR__) . '/config/app.php';
date_default_timezone_set($config->timezone);

session_name($config->sessionName);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pdo = Database::connect($config);
Database::migrate($pdo);
Database::seedDefaults($pdo, date('Y-m-d H:i:s'));

$router = new Router($pdo, dirname(__DIR__) . '/templates', $config->appName);
$response = $router->dispatch(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_SERVER['REQUEST_URI'] ?? '/'),
    $_GET,
    $_POST,
    $_SESSION,
    date('Y-m-d H:i:s')
);

http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header($name . ': ' . $value);
}
echo $response['body'];
