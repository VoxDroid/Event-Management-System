<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

final class Config
{
    public function __construct(
        public readonly string $appName,
        public readonly string $appEnv,
        public readonly string $appUrl,
        public readonly string $timezone,
        public readonly string $sessionName,
        public readonly string $dbDriver,
        public readonly string $dbSqlitePath,
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbName,
        public readonly string $dbUser,
        public readonly string $dbPass,
    ) {
    }

    /**
     * @param array<string, string> $env
     */
    public static function fromArray(array $env): self
    {
        $driver = strtolower(trim($env['DB_DRIVER'] ?? 'sqlite'));
        if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new \InvalidArgumentException("Unsupported DB_DRIVER: {$driver}");
        }

        $defaultPort = $driver === 'pgsql' ? 5432 : 3306;
        $port = isset($env['DB_PORT']) && $env['DB_PORT'] !== '' ? (int) $env['DB_PORT'] : $defaultPort;

        return new self(
            appName: trim($env['APP_NAME'] ?? 'EMS — Event Management System'),
            appEnv: trim($env['APP_ENV'] ?? 'production'),
            appUrl: rtrim(trim($env['APP_URL'] ?? 'http://localhost:8080'), '/'),
            timezone: trim($env['APP_TIMEZONE'] ?? 'UTC'),
            sessionName: trim($env['APP_SESSION_NAME'] ?? 'ems_session'),
            dbDriver: $driver,
            dbSqlitePath: trim($env['DB_SQLITE_PATH'] ?? 'storage/ems.sqlite'),
            dbHost: trim($env['DB_HOST'] ?? '127.0.0.1'),
            dbPort: $port,
            dbName: trim($env['DB_NAME'] ?? 'event_management_system'),
            dbUser: trim($env['DB_USER'] ?? 'root'),
            dbPass: $env['DB_PASS'] ?? '',
        );
    }

    /**
     * Parse a simple KEY=VALUE .env file without external dependencies.
     *
     * @return array<string, string>
     */
    public static function parseEnvFile(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }

        $result = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            $value = trim($value);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }
            $result[$key] = $value;
        }

        return $result;
    }

    public function dsn(): string
    {
        return match ($this->dbDriver) {
            'sqlite' => 'sqlite:' . $this->dbSqlitePath,
            'mysql' => sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->dbHost, $this->dbPort, $this->dbName),
            'pgsql' => sprintf('pgsql:host=%s;port=%d;dbname=%s', $this->dbHost, $this->dbPort, $this->dbName),
        };
    }
}
