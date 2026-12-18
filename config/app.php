<?php

declare(strict_types=1);

use VoxDroid\EMS\Config;

$envFile = dirname(__DIR__) . '/.env';
$fileEnv = Config::parseEnvFile($envFile);
$merged = array_merge($fileEnv, array_filter($_ENV, static fn ($v): bool => is_string($v)));
foreach (['APP_NAME', 'APP_ENV', 'APP_URL', 'APP_TIMEZONE', 'APP_SESSION_NAME', 'DB_DRIVER', 'DB_SQLITE_PATH', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $k) {
    $val = getenv($k);
    if ($val !== false) {
        $merged[$k] = $val;
    }
}

$config = Config::fromArray($merged);
if ($config->dbDriver === 'sqlite' && $config->dbSqlitePath !== ':memory:' && !str_starts_with($config->dbSqlitePath, '/')) {
    $merged['DB_SQLITE_PATH'] = dirname(__DIR__) . '/' . $config->dbSqlitePath;
    $config = Config::fromArray($merged);
}

return $config;
