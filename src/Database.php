<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class Database
{
    public const FACILITIES = [
        'Main Auditorium',
        'Conference Suite A',
        'Innovation Hall',
        'Open Courtyard',
        'Media Lab',
        'Executive Boardroom',
    ];

    public static function buildDsn(Config $config): string
    {
        return match ($config->dbDriver) {
            'mysql' => sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config->dbHost, $config->dbPort, $config->dbName),
            'pgsql' => sprintf('pgsql:host=%s;port=%d;dbname=%s', $config->dbHost, $config->dbPort, $config->dbName),
            default => 'sqlite:' . $config->dbSqlitePath,
        };
    }

    /**
     * @return array<int, mixed>
     */
    public static function pdoOptions(string $driver): array
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if ($driver === 'mysql') {
            $options[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
        }
        return $options;
    }

    public static function primaryKeyDefinition(string $driver): string
    {
        return match ($driver) {
            'pgsql' => 'SERIAL PRIMARY KEY',
            'mysql' => 'INT AUTO_INCREMENT PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY AUTOINCREMENT',
        };
    }

    public static function connect(Config $config): PDO
    {
        $options = self::pdoOptions($config->dbDriver);
        $dsn = self::buildDsn($config);

        if ($config->dbDriver === 'sqlite') {
            $path = $config->dbSqlitePath;
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir)) {
                    mkdir($dir, 0750, true);
                }
            }
            $pdo = new PDO($dsn, null, null, $options);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA busy_timeout = 5000;');
            if ($path !== ':memory:') {
                $pdo->exec('PRAGMA journal_mode = WAL;');
            }
            return $pdo;
        }

        return new PDO($dsn, $config->dbUser, $config->dbPass, $options); // @codeCoverageIgnore
    }

    /**
     * Execute a callback inside a database transaction with automatic rollback on throwable.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function transaction(PDO $pdo, callable $callback): mixed
    {
        $pdo->beginTransaction();
        try {
            $result = $callback();
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Build portable index DDL statements for the target driver.
     *
     * @return list<string>
     */
    public static function indexStatements(string $driver): array
    {
        $ifNotExists = $driver === 'mysql' ? '' : 'IF NOT EXISTS ';
        return [
            "CREATE INDEX {$ifNotExists}idx_events_facility_status_time ON events (facility, status, event_start, event_end)",
            "CREATE INDEX {$ifNotExists}idx_events_status ON events (status)",
            "CREATE INDEX {$ifNotExists}idx_events_user_id ON events (user_id)",
            "CREATE INDEX {$ifNotExists}idx_comments_event_id ON comments (event_id)",
            "CREATE INDEX {$ifNotExists}idx_event_votes_event_id ON event_votes (event_id)",
            "CREATE INDEX {$ifNotExists}idx_comment_votes_comment_id ON comment_votes (comment_id)",
        ];
    }

    /**
     * PostgreSQL SERIAL sequence resynchronization statements after explicit-ID restores.
     *
     * @return list<string>
     */
    public static function pgsqlSequenceResetStatements(): array
    {
        $tables = ['users', 'events', 'comments', 'event_votes', 'comment_votes'];
        $stmts = [];
        foreach ($tables as $t) {
            $stmts[] = "SELECT setval(pg_get_serial_sequence('{$t}', 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM {$t}";
        }
        return $stmts;
    }

    public static function migrate(PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pk = self::primaryKeyDefinition($driver);
        $boolInt = $driver === 'pgsql' ? 'SMALLINT' : 'TINYINT';
        $text = 'TEXT';

        $statements = [
            "CREATE TABLE IF NOT EXISTS users (
                id {$pk},
                username VARCHAR(50) NOT NULL UNIQUE,
                email VARCHAR(120) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'user',
                is_active {$boolInt} NOT NULL DEFAULT 1,
                can_request_event {$boolInt} NOT NULL DEFAULT 1,
                can_review_request {$boolInt} NOT NULL DEFAULT 0,
                can_delete_user {$boolInt} NOT NULL DEFAULT 0,
                reset_token VARCHAR(128) NULL,
                reset_expires_at VARCHAR(32) NULL,
                created_at VARCHAR(32) NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS events (
                id {$pk},
                user_id INTEGER NOT NULL,
                title VARCHAR(120) NOT NULL,
                description {$text} NOT NULL,
                facility VARCHAR(100) NOT NULL,
                duration_minutes INTEGER NOT NULL DEFAULT 60,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                event_start VARCHAR(32) NOT NULL,
                event_end VARCHAR(32) NOT NULL,
                likes INTEGER NOT NULL DEFAULT 0,
                dislikes INTEGER NOT NULL DEFAULT 0,
                remarks VARCHAR(255) NOT NULL DEFAULT '',
                created_at VARCHAR(32) NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS comments (
                id {$pk},
                event_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                body {$text} NOT NULL,
                likes INTEGER NOT NULL DEFAULT 0,
                dislikes INTEGER NOT NULL DEFAULT 0,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NULL,
                FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS event_votes (
                id {$pk},
                user_id INTEGER NOT NULL,
                event_id INTEGER NOT NULL,
                vote_type VARCHAR(10) NOT NULL,
                UNIQUE (user_id, event_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS comment_votes (
                id {$pk},
                user_id INTEGER NOT NULL,
                comment_id INTEGER NOT NULL,
                vote_type VARCHAR(10) NOT NULL,
                UNIQUE (user_id, comment_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE CASCADE
            )",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        self::applyIndexStatements($pdo, $driver, self::indexStatements($driver));
    }

    /**
     * Execute index DDL statements idempotently across SQLite, PostgreSQL, and MySQL.
     *
     * @param list<string> $statements
     */
    public static function applyIndexStatements(PDO $pdo, string $driver, array $statements): void
    {
        foreach ($statements as $idxSql) {
            try {
                $pdo->exec($idxSql);
            } catch (\PDOException $e) {
                $mysqlErr = (int) ($e->errorInfo[1] ?? 0);
                if ($driver === 'mysql' && ($mysqlErr === 1061 || str_contains($e->getMessage(), '1061'))) {
                    continue;
                }
                throw $e;
            }
        }
    }

    public static function seedDefaults(PDO $pdo, string $now): void
    {
        self::transaction($pdo, static function () use ($pdo, $now): void {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($count > 0) {
                return;
            }

            $stmt = $pdo->prepare('
                INSERT INTO users (username, email, password_hash, role, is_active, can_request_event, can_review_request, can_delete_user, created_at)
                VALUES (:u, :e, :p, :r, 1, :req, :rev, :del, :c)
            ');

            $stmt->execute([
                ':u' => 'admin',
                ':e' => 'admin@ems.local',
                ':p' => Security::hashPassword('AdminPass!2026'),
                ':r' => 'admin',
                ':req' => 1,
                ':rev' => 1,
                ':del' => 1,
                ':c' => $now,
            ]);
            $adminId = (int) $pdo->lastInsertId();

            $stmt->execute([
                ':u' => 'elena',
                ':e' => 'elena@ems.local',
                ':p' => Security::hashPassword('Organizer!2026'),
                ':r' => 'user',
                ':req' => 1,
                ':rev' => 0,
                ':del' => 0,
                ':c' => $now,
            ]);
            $organizerId = (int) $pdo->lastInsertId();

            $evStmt = $pdo->prepare('
                INSERT INTO events (user_id, title, description, facility, duration_minutes, status, event_start, event_end, likes, dislikes, remarks, created_at)
                VALUES (:uid, :t, :d, :f, :dur, :st, :s, :e, :l, :dis, :rem, :c)
            ');

            $sampleEvents = [
                [$adminId, 'Annual Systems Architecture Symposium', 'Full-day engineering forum covering resilient infrastructure, PostgreSQL tuning, and zero-downtime deployments.', 'Main Auditorium', 240, 'ongoing', '2026-12-18 08:00:00', '2026-12-18 12:00:00', 14, 1, 'Approved for live broadcast', $now],
                [$organizerId, 'Q1 Facility Operations Briefing', 'Quarterly facility readiness review, safety inspection walkthrough, and budget allocation session.', 'Conference Suite A', 90, 'active', '2026-12-20 14:00:00', '2026-12-20 15:30:00', 9, 0, 'Confirmed with operations desk', $now],
                [$organizerId, 'Open Source Hardware Workshop', 'Hands-on soldering and embedded firmware prototyping clinic for community builders.', 'Innovation Hall', 180, 'pending', '2026-12-22 10:00:00', '2026-12-22 13:00:00', 5, 0, '', $now],
                [$adminId, 'Autumn Community Town Hall', 'Completed retrospective covering facility upgrades and next-year scheduling policy.', 'Open Courtyard', 120, 'completed', '2026-12-10 16:00:00', '2026-12-10 18:00:00', 21, 2, 'Archived after completion', $now],
            ];

            $firstEventId = 0;
            foreach ($sampleEvents as $e) {
                $evStmt->execute([
                    ':uid' => $e[0],
                    ':t' => $e[1],
                    ':d' => $e[2],
                    ':f' => $e[3],
                    ':dur' => $e[4],
                    ':st' => $e[5],
                    ':s' => $e[6],
                    ':e' => $e[7],
                    ':l' => $e[8],
                    ':dis' => $e[9],
                    ':rem' => $e[10],
                    ':c' => $e[11],
                ]);
                if ($firstEventId === 0) {
                    $firstEventId = (int) $pdo->lastInsertId();
                }
            }

            $cStmt = $pdo->prepare('
                INSERT INTO comments (event_id, user_id, body, likes, dislikes, created_at)
                VALUES (:eid, :uid, :b, :l, :d, :c)
            ');
            $cStmt->execute([
                ':eid' => $firstEventId,
                ':uid' => $organizerId,
                ':b' => 'Audio check and projector calibration are complete for the keynote session.',
                ':l' => 4,
                ':d' => 0,
                ':c' => $now,
            ]);
        });
    }
}
