<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class Database
{
    public const FACILITIES = [
        'Main Auditorium',
        'Innovation Hall',
        'Conference Suite A',
        'Conference Suite B',
        'Open Courtyard',
        'Media Lab',
    ];

    public static function connect(Config $config): PDO
    {
        if ($config->dbDriver === 'sqlite' && $config->dbSqlitePath !== ':memory:') {
            $dir = dirname($config->dbSqlitePath);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $pdo = new PDO(
            $config->dsn(),
            $config->dbDriver === 'sqlite' ? null : $config->dbUser,
            $config->dbDriver === 'sqlite' ? null : $config->dbPass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        if ($config->dbDriver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        return $pdo;
    }

    public static function primaryKeyDefinition(string $driver): string
    {
        return match ($driver) {
            'pgsql' => 'SERIAL PRIMARY KEY',
            'mysql' => 'INT AUTO_INCREMENT PRIMARY KEY',
            default => 'INTEGER PRIMARY KEY AUTOINCREMENT',
        };
    }

    public static function migrate(PDO $pdo): void
    {
        $pk = self::primaryKeyDefinition((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id {$pk},
                username VARCHAR(50) NOT NULL UNIQUE,
                email VARCHAR(120) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(16) NOT NULL DEFAULT 'user',
                can_request_event INTEGER NOT NULL DEFAULT 1,
                can_review_request INTEGER NOT NULL DEFAULT 0,
                can_delete_user INTEGER NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1,
                reset_token VARCHAR(128) NULL,
                reset_expires_at VARCHAR(32) NULL,
                created_at VARCHAR(32) NOT NULL
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS events (
                id {$pk},
                user_id INTEGER NOT NULL,
                title VARCHAR(120) NOT NULL,
                description TEXT NOT NULL,
                facility VARCHAR(100) NOT NULL,
                duration_minutes INTEGER NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'pending',
                event_start VARCHAR(32) NOT NULL,
                event_end VARCHAR(32) NOT NULL,
                likes INTEGER NOT NULL DEFAULT 0,
                dislikes INTEGER NOT NULL DEFAULT 0,
                remarks VARCHAR(255) NOT NULL DEFAULT '',
                created_at VARCHAR(32) NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS comments (
                id {$pk},
                event_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                body TEXT NOT NULL,
                likes INTEGER NOT NULL DEFAULT 0,
                dislikes INTEGER NOT NULL DEFAULT 0,
                created_at VARCHAR(32) NOT NULL,
                updated_at VARCHAR(32) NULL,
                FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS event_votes (
                id {$pk},
                user_id INTEGER NOT NULL,
                event_id INTEGER NOT NULL,
                vote_type VARCHAR(16) NOT NULL,
                UNIQUE (user_id, event_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS comment_votes (
                id {$pk},
                user_id INTEGER NOT NULL,
                comment_id INTEGER NOT NULL,
                vote_type VARCHAR(16) NOT NULL,
                UNIQUE (user_id, comment_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE CASCADE
            )
        ");
    }

    public static function seedDefaults(PDO $pdo, string $now = '2026-12-18 09:00:00'): void
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $insertUser = $pdo->prepare('
            INSERT INTO users (username, email, password_hash, role, can_request_event, can_review_request, can_delete_user, is_active, created_at)
            VALUES (:u, :e, :p, :r, :req, :rev, :del, 1, :c)
        ');

        $insertUser->execute([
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

        $insertUser->execute([
            ':u' => 'elena',
            ':e' => 'elena@ems.local',
            ':p' => Security::hashPassword('Organizer!2026'),
            ':r' => 'user',
            ':req' => 1,
            ':rev' => 0,
            ':del' => 0,
            ':c' => $now,
        ]);
        $userId = (int) $pdo->lastInsertId();

        $insertEvent = $pdo->prepare('
            INSERT INTO events (user_id, title, description, facility, duration_minutes, status, event_start, event_end, likes, dislikes, remarks, created_at)
            VALUES (:uid, :t, :d, :f, :dur, :s, :st, :en, :l, :dl, :rem, :c)
        ');

        $samples = [
            [$adminId, 'Annual Systems Architecture Symposium', 'Full-day engineering forum covering resilient infrastructure, PostgreSQL tuning, and zero-downtime deployments.', 'Main Auditorium', 240, 'ongoing', '2026-12-18 08:00:00', '2026-12-18 12:00:00', 14, 1, 'AV team confirmed and stage wired.', $now],
            [$userId, 'Q1 Facility Operations Briefing', 'Quarterly facility readiness review, safety inspection walkthrough, and budget allocation session.', 'Conference Suite A', 90, 'active', '2026-12-20 14:00:00', '2026-12-20 15:30:00', 9, 0, 'Approved with projector kit.', $now],
            [$userId, 'Open Source Hardware Workshop', 'Hands-on soldering and embedded firmware prototyping clinic for community builders.', 'Innovation Hall', 180, 'pending', '2026-12-22 10:00:00', '2026-12-22 13:00:00', 5, 0, '', $now],
            [$adminId, 'Autumn Community Town Hall', 'Completed retrospective covering facility upgrades and next-year scheduling policy.', 'Open Courtyard', 120, 'completed', '2026-12-10 16:00:00', '2026-12-10 18:00:00', 21, 2, 'Archived after summary publication.', $now],
        ];

        foreach ($samples as $row) {
            $insertEvent->execute([
                ':uid' => $row[0],
                ':t' => $row[1],
                ':d' => $row[2],
                ':f' => $row[3],
                ':dur' => $row[4],
                ':s' => $row[5],
                ':st' => $row[6],
                ':en' => $row[7],
                ':l' => $row[8],
                ':dl' => $row[9],
                ':rem' => $row[10],
                ':c' => $row[11],
            ]);
        }

        $pdo->prepare('
            INSERT INTO comments (event_id, user_id, body, likes, dislikes, created_at)
            VALUES (1, :uid, :body, 4, 0, :c)
        ')->execute([
            ':uid' => $userId,
            ':body' => 'Check-in desk opens 20 minutes before the keynote. Slide decks will be archived right after.',
            ':c' => $now,
        ]);
    }
}
