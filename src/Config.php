<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

final class Config
{
    public const VALID_ENVS = ['production', 'staging', 'development', 'testing'];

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
    public static function fromArray(array $env, ?string $baseDir = null): self
    {
        $driver = strtolower(trim($env['DB_DRIVER'] ?? 'sqlite'));
        if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new \InvalidArgumentException("Unsupported DB_DRIVER: {$driver}");
        }

        $appEnv = strtolower(trim($env['APP_ENV'] ?? 'development'));
        if (!in_array($appEnv, self::VALID_ENVS, true)) {
            throw new \InvalidArgumentException("Invalid APP_ENV: {$appEnv}");
        }

        $appUrl = rtrim(trim($env['APP_URL'] ?? 'http://localhost:8080'), '/');
        $parsedScheme = parse_url($appUrl, PHP_URL_SCHEME);
        if (!filter_var($appUrl, FILTER_VALIDATE_URL) || !in_array($parsedScheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException("Invalid APP_URL: {$appUrl}");
        }

        $timezone = trim($env['APP_TIMEZONE'] ?? 'UTC');
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            throw new \InvalidArgumentException("Invalid APP_TIMEZONE: {$timezone}");
        }

        $sessionName = trim($env['APP_SESSION_NAME'] ?? 'ems_session');
        if (!preg_match('/^(?=.*[A-Za-z])[A-Za-z0-9_]{1,64}$/', $sessionName)) {
            throw new \InvalidArgumentException("Invalid APP_SESSION_NAME: {$sessionName}");
        }

        $defaultPort = $driver === 'pgsql' ? 5432 : 3306;
        $rawPort = trim($env['DB_PORT'] ?? '');
        if ($rawPort === '') {
            $port = $defaultPort;
        } elseif (ctype_digit($rawPort) && (int) $rawPort >= 1 && (int) $rawPort <= 65535) {
            $port = (int) $rawPort;
        } else {
            throw new \InvalidArgumentException("Invalid DB_PORT: {$rawPort}");
        }

        $dbHost = trim($env['DB_HOST'] ?? '127.0.0.1');
        if (!preg_match('/^[A-Za-z0-9._:\[\]-]{1,255}$/', $dbHost)) {
            throw new \InvalidArgumentException("Invalid DB_HOST: {$dbHost}");
        }

        $dbName = trim($env['DB_NAME'] ?? 'event_management_system');
        if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $dbName)) {
            throw new \InvalidArgumentException("Invalid DB_NAME: {$dbName}");
        }

        $dbUser = trim($env['DB_USER'] ?? 'ems_app');
        $dbPass = $env['DB_PASS'] ?? '';
        if ($driver !== 'sqlite' && $appEnv === 'production' && ($dbPass === '' || strtolower($dbUser) === 'root')) {
            throw new \InvalidArgumentException('Production MySQL/PostgreSQL requires a non-root DB_USER and non-empty DB_PASS.');
        }

        $sqlitePath = trim($env['DB_SQLITE_PATH'] ?? 'storage/ems.sqlite');
        if ($sqlitePath === '' || str_contains($sqlitePath, "\0") || str_starts_with(strtolower($sqlitePath), 'file:')) {
            throw new \InvalidArgumentException('Invalid DB_SQLITE_PATH.');
        }
        if ($sqlitePath !== ':memory:') {
            $norm = str_replace('\\', '/', $sqlitePath);
            if (preg_match('#(^|/)\.\.(/|$)#', $norm) || preg_match('#(^|/)public(/|$)#i', $norm)) {
                throw new \InvalidArgumentException('Unsafe DB_SQLITE_PATH.');
            }
            if ($baseDir !== null && !str_starts_with($norm, '/')) {
                $sqlitePath = rtrim($baseDir, '/') . '/' . ltrim($norm, '/');
            }
        }

        return new self(
            appName: trim($env['APP_NAME'] ?? 'EMS — Event Management System'),
            appEnv: $appEnv,
            appUrl: $appUrl,
            timezone: $timezone,
            sessionName: $sessionName,
            dbDriver: $driver,
            dbSqlitePath: $sqlitePath,
            dbHost: $dbHost,
            dbPort: $port,
            dbName: $dbName,
            dbUser: $dbUser,
            dbPass: $dbPass,
        );
    }

    /**
     * Parse a simple KEY=VALUE .env file without external dependencies.
     *
     * @return array<string, string>
     */
    public static function parseEnvFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $result = [];
        foreach ($lines as $idx => $line) {
            if ($idx === 0 && str_starts_with($line, "\xEF\xBB\xBF")) {
                $line = substr($line, 3);
            }
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            if (preg_match('/^export\s+(.+)$/', $trimmed, $m)) {
                $trimmed = $m[1];
            }
            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $value = trim($value);
            if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
                $value = str_replace(['\\"', '\\n', '\\\\'], ['"', "\n", '\\'], substr($value, 1, -1));
            } elseif (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
                $value = substr($value, 1, -1);
            } else {
                $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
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
