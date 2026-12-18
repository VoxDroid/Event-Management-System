<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class AdminService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{users: int, active_users: int, events: int, pending: int, active: int, ongoing: int, completed: int, comments: int}
     */
    public function dashboardStats(): array
    {
        $row = $this->pdo->query("
            SELECT
                (SELECT COUNT(*) FROM users) AS users,
                (SELECT COUNT(*) FROM users WHERE is_active = 1) AS active_users,
                (SELECT COUNT(*) FROM events) AS events,
                (SELECT COUNT(*) FROM events WHERE status = 'pending') AS pending,
                (SELECT COUNT(*) FROM events WHERE status = 'active') AS active,
                (SELECT COUNT(*) FROM events WHERE status = 'ongoing') AS ongoing,
                (SELECT COUNT(*) FROM events WHERE status = 'completed') AS completed,
                (SELECT COUNT(*) FROM comments) AS comments
        ")->fetch();

        return [
            'users_total' => (int) ($row['users'] ?? 0),
            'users_active' => (int) ($row['active_users'] ?? 0),
            'events_total' => (int) ($row['events'] ?? 0),
            'events_pending' => (int) ($row['pending'] ?? 0),
            'events_active' => (int) ($row['active'] ?? 0),
            'events_ongoing' => (int) ($row['ongoing'] ?? 0),
            'events_completed' => (int) ($row['completed'] ?? 0),
            'comments_total' => (int) ($row['comments'] ?? 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listUsers(): array
    {
        return $this->pdo->query('
            SELECT id, username, email, role, is_active, can_request_event, can_review_request, can_delete_user, created_at
            FROM users
            ORDER BY id ASC
        ')->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllComments(): array
    {
        return $this->pdo->query('
            SELECT c.*, u.username AS author, e.title AS event_title
            FROM comments c
            JOIN users u ON u.id = c.user_id
            JOIN events e ON e.id = c.event_id
            ORDER BY c.created_at DESC, c.id DESC
        ')->fetchAll();
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function updateUser(
        int $targetUserId,
        int $actorUserId,
        string $role,
        bool $isActive,
        bool $canRequestEvent,
        bool $canReviewRequest
    ): array {
        if (!in_array($role, ['admin', 'user'], true)) {
            return ['ok' => false, 'error' => 'Invalid role specified.'];
        }
        if ($targetUserId === $actorUserId) {
            return ['ok' => false, 'error' => 'You cannot modify your own role or permission flags.'];
        }

        $check = $this->pdo->prepare('SELECT id FROM users WHERE id = :id');
        $check->execute([':id' => $targetUserId]);
        if ($check->fetch() === false) {
            return ['ok' => false, 'error' => 'User not found.'];
        }

        $this->pdo->prepare('
            UPDATE users
            SET role = :r, is_active = :a, can_request_event = :req, can_review_request = :rev
            WHERE id = :id
        ')->execute([
            ':r' => $role,
            ':a' => $isActive ? 1 : 0,
            ':req' => $canRequestEvent ? 1 : 0,
            ':rev' => $canReviewRequest ? 1 : 0,
            ':id' => $targetUserId,
        ]);

        return ['ok' => true];
    }

    /**
     * Toggle a user's active status without altering their role or granular permission flags.
     *
     * @return array{ok: bool, error?: string}
     */
    public function toggleUserActive(int $targetUserId, int $actorUserId): array
    {
        if ($targetUserId === $actorUserId) {
            return ['ok' => false, 'error' => 'You cannot suspend your own administrator account.'];
        }

        $stmt = $this->pdo->prepare('SELECT is_active FROM users WHERE id = :id');
        $stmt->execute([':id' => $targetUserId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return ['ok' => false, 'error' => 'User not found.'];
        }

        $next = (int) $row['is_active'] === 1 ? 0 : 1;
        $this->pdo->prepare('UPDATE users SET is_active = :a WHERE id = :id')
            ->execute([':a' => $next, ':id' => $targetUserId]);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function deleteUser(int $targetUserId, int $actorUserId): array
    {
        if ($targetUserId === $actorUserId) {
            return ['ok' => false, 'error' => 'You cannot delete your own account.'];
        }
        $stmt = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute([':id' => $targetUserId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }
        return ['ok' => true];
    }

    public function exportBackupJson(?string $exportedAt = null): string
    {
        $payload = Database::transaction($this->pdo, function () use ($exportedAt): array {
            return [
                'version' => '2.2.1',
                'exported_at' => $exportedAt ?? gmdate('Y-m-d\TH:i:s\Z'),
                'tables' => [
                    'users' => $this->pdo->query('SELECT id, username, email, password_hash, role, is_active, can_request_event, can_review_request, can_delete_user, created_at FROM users ORDER BY id ASC')->fetchAll(),
                    'events' => $this->pdo->query('SELECT * FROM events ORDER BY id ASC')->fetchAll(),
                    'comments' => $this->pdo->query('SELECT * FROM comments ORDER BY id ASC')->fetchAll(),
                    'event_votes' => $this->pdo->query('SELECT * FROM event_votes ORDER BY id ASC')->fetchAll(),
                    'comment_votes' => $this->pdo->query('SELECT * FROM comment_votes ORDER BY id ASC')->fetchAll(),
                ],
            ];
        });

        return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function restoreBackupJson(string $json): array
    {
        $data = json_decode($json, true);
        if (
            !is_array($data)
            || !isset($data['tables']['users'], $data['tables']['events'], $data['tables']['comments'])
            || !is_array($data['tables']['users'])
            || !is_array($data['tables']['events'])
            || !is_array($data['tables']['comments'])
        ) {
            return ['ok' => false, 'error' => 'Invalid EMS backup JSON structure.'];
        }

        $users = $data['tables']['users'];
        $events = $data['tables']['events'];
        $comments = $data['tables']['comments'];
        $eventVotes = $data['tables']['event_votes'] ?? [];
        $commentVotes = $data['tables']['comment_votes'] ?? [];
        if (!is_array($eventVotes) || !is_array($commentVotes)) {
            return ['ok' => false, 'error' => 'Backup vote tables must be valid arrays.'];
        }

        $hasActiveAdmin = false;
        foreach ($users as $u) {
            if (!is_array($u) || !isset($u['id'], $u['username'], $u['email'], $u['password_hash'], $u['role'], $u['created_at'])) {
                return ['ok' => false, 'error' => 'Backup contains malformed user record.'];
            }
            if (!in_array((string) $u['role'], ['admin', 'user'], true)) {
                return ['ok' => false, 'error' => 'Backup contains invalid user role.'];
            }
            if ((string) $u['role'] === 'admin' && (int) ($u['is_active'] ?? 1) === 1) {
                $hasActiveAdmin = true;
            }
        }
        if (!$hasActiveAdmin) {
            return ['ok' => false, 'error' => 'Backup must include at least one active administrator account.'];
        }

        $normalizedEvents = [];
        foreach ($events as $e) {
            if (!is_array($e) || !isset($e['id'], $e['user_id'], $e['title'], $e['description'], $e['facility'], $e['status'], $e['event_start'], $e['event_end'], $e['created_at'])) {
                return ['ok' => false, 'error' => 'Backup contains malformed event record.'];
            }
            if (!in_array((string) $e['status'], EventService::VALID_STATUSES, true) || !in_array((string) $e['facility'], Database::FACILITIES, true)) {
                return ['ok' => false, 'error' => 'Backup contains invalid event status or facility.'];
            }
            $sDt = EventService::parseTimestamp((string) $e['event_start']);
            $eDt = EventService::parseTimestamp((string) $e['event_end']);
            if ($sDt === null || $eDt === null || $eDt <= $sDt) {
                return ['ok' => false, 'error' => 'Backup contains invalid event timestamps.'];
            }
            $e['event_start'] = $sDt->format('Y-m-d H:i:s');
            $e['event_end'] = $eDt->format('Y-m-d H:i:s');
            $normalizedEvents[] = $e;
        }

        foreach ($comments as $c) {
            if (!is_array($c) || !isset($c['id'], $c['event_id'], $c['user_id'], $c['body'], $c['created_at'])) {
                return ['ok' => false, 'error' => 'Backup contains malformed comment record.'];
            }
        }

        foreach ($eventVotes as $ev) {
            if (!is_array($ev) || !isset($ev['id'], $ev['user_id'], $ev['event_id'], $ev['vote_type']) || !in_array((string) $ev['vote_type'], ['like', 'dislike'], true)) {
                return ['ok' => false, 'error' => 'Backup contains malformed event vote record.'];
            }
        }

        foreach ($commentVotes as $cv) {
            if (!is_array($cv) || !isset($cv['id'], $cv['user_id'], $cv['comment_id'], $cv['vote_type']) || !in_array((string) $cv['vote_type'], ['like', 'dislike'], true)) {
                return ['ok' => false, 'error' => 'Backup contains malformed comment vote record.'];
            }
        }

        try {
            Database::transaction($this->pdo, function () use ($users, $normalizedEvents, $comments, $eventVotes, $commentVotes): void {
                $this->pdo->exec('DELETE FROM comment_votes');
                $this->pdo->exec('DELETE FROM event_votes');
                $this->pdo->exec('DELETE FROM comments');
                $this->pdo->exec('DELETE FROM events');
                $this->pdo->exec('DELETE FROM users');

                $uStmt = $this->pdo->prepare('
                    INSERT INTO users (id, username, email, password_hash, role, is_active, can_request_event, can_review_request, can_delete_user, created_at)
                    VALUES (:id, :u, :e, :p, :r, :a, :req, :rev, :del, :c)
                ');
                foreach ($users as $u) {
                    $uStmt->execute([
                        ':id' => (int) $u['id'],
                        ':u' => (string) $u['username'],
                        ':e' => (string) $u['email'],
                        ':p' => (string) $u['password_hash'],
                        ':r' => (string) $u['role'],
                        ':a' => (int) ($u['is_active'] ?? 1),
                        ':req' => (int) ($u['can_request_event'] ?? 1),
                        ':rev' => (int) ($u['can_review_request'] ?? 0),
                        ':del' => (int) ($u['can_delete_user'] ?? 0),
                        ':c' => (string) $u['created_at'],
                    ]);
                }

                $eStmt = $this->pdo->prepare('
                    INSERT INTO events (id, user_id, title, description, facility, duration_minutes, status, event_start, event_end, likes, dislikes, remarks, created_at)
                    VALUES (:id, :uid, :t, :d, :f, :dur, :st, :s, :e, :l, :dis, :rem, :c)
                ');
                foreach ($normalizedEvents as $e) {
                    $eStmt->execute([
                        ':id' => (int) $e['id'],
                        ':uid' => (int) $e['user_id'],
                        ':t' => (string) $e['title'],
                        ':d' => (string) $e['description'],
                        ':f' => (string) $e['facility'],
                        ':dur' => (int) ($e['duration_minutes'] ?? 60),
                        ':st' => (string) $e['status'],
                        ':s' => (string) $e['event_start'],
                        ':e' => (string) $e['event_end'],
                        ':l' => (int) ($e['likes'] ?? 0),
                        ':dis' => (int) ($e['dislikes'] ?? 0),
                        ':rem' => (string) ($e['remarks'] ?? ''),
                        ':c' => (string) $e['created_at'],
                    ]);
                }

                $cStmt = $this->pdo->prepare('
                    INSERT INTO comments (id, event_id, user_id, body, likes, dislikes, created_at, updated_at)
                    VALUES (:id, :eid, :uid, :b, :l, :d, :c, :u)
                ');
                foreach ($comments as $c) {
                    $cStmt->execute([
                        ':id' => (int) $c['id'],
                        ':eid' => (int) $c['event_id'],
                        ':uid' => (int) $c['user_id'],
                        ':b' => (string) $c['body'],
                        ':l' => (int) ($c['likes'] ?? 0),
                        ':d' => (int) ($c['dislikes'] ?? 0),
                        ':c' => (string) $c['created_at'],
                        ':u' => $c['updated_at'] ?? null,
                    ]);
                }

                $evStmt = $this->pdo->prepare('
                    INSERT INTO event_votes (id, user_id, event_id, vote_type)
                    VALUES (:id, :uid, :eid, :v)
                ');
                foreach ($eventVotes as $ev) {
                    $evStmt->execute([
                        ':id' => (int) $ev['id'],
                        ':uid' => (int) $ev['user_id'],
                        ':eid' => (int) $ev['event_id'],
                        ':v' => (string) $ev['vote_type'],
                    ]);
                }

                $cvStmt = $this->pdo->prepare('
                    INSERT INTO comment_votes (id, user_id, comment_id, vote_type)
                    VALUES (:id, :uid, :cid, :v)
                ');
                foreach ($commentVotes as $cv) {
                    $cvStmt->execute([
                        ':id' => (int) $cv['id'],
                        ':uid' => (int) $cv['user_id'],
                        ':cid' => (int) $cv['comment_id'],
                        ':v' => (string) $cv['vote_type'],
                    ]);
                }

                if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                    // @codeCoverageIgnoreStart
                    foreach (Database::pgsqlSequenceResetStatements() as $seqSql) {
                        $this->pdo->exec($seqSql);
                    }
                    // @codeCoverageIgnoreEnd
                }
            });
        } catch (\Throwable) {
            return ['ok' => false, 'error' => 'Backup restore failed due to invalid or conflicting database records.'];
        }

        return ['ok' => true];
    }
}
