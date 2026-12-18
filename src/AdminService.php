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
     * @return array<string, int>
     */
    public function dashboardStats(): array
    {
        return [
            'users_total' => (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'users_active' => (int) $this->pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn(),
            'events_total' => (int) $this->pdo->query('SELECT COUNT(*) FROM events')->fetchColumn(),
            'events_pending' => (int) $this->pdo->query("SELECT COUNT(*) FROM events WHERE status = 'pending'")->fetchColumn(),
            'events_active' => (int) $this->pdo->query("SELECT COUNT(*) FROM events WHERE status = 'active'")->fetchColumn(),
            'events_ongoing' => (int) $this->pdo->query("SELECT COUNT(*) FROM events WHERE status = 'ongoing'")->fetchColumn(),
            'events_completed' => (int) $this->pdo->query("SELECT COUNT(*) FROM events WHERE status = 'completed'")->fetchColumn(),
            'comments_total' => (int) $this->pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listUsers(): array
    {
        return $this->pdo->query('
            SELECT id, username, email, role, can_request_event, can_review_request, can_delete_user, is_active, created_at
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
    public function updateUser(int $targetUserId, int $actorUserId, string $role, bool $isActive, bool $canRequest, bool $canReview): array
    {
        if (!in_array($role, ['user', 'admin'], true)) {
            return ['ok' => false, 'error' => 'Invalid role.'];
        }
        if ($targetUserId === $actorUserId && (!$isActive || $role !== 'admin')) {
            return ['ok' => false, 'error' => 'Administrators cannot demote or suspend their own account.'];
        }

        $stmt = $this->pdo->prepare('
            UPDATE users
            SET role = :r, is_active = :a, can_request_event = :req, can_review_request = :rev
            WHERE id = :id
        ');
        $stmt->execute([
            ':r' => $role,
            ':a' => $isActive ? 1 : 0,
            ':req' => $canRequest ? 1 : 0,
            ':rev' => $canReview ? 1 : 0,
            ':id' => $targetUserId,
        ]);

        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function deleteUser(int $targetUserId, int $actorUserId): array
    {
        if ($targetUserId === $actorUserId) {
            return ['ok' => false, 'error' => 'You cannot delete your own administrator account.'];
        }
        $stmt = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute([':id' => $targetUserId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }
        return ['ok' => true];
    }

    /**
     * Export portable JSON backup of users, events, and comments.
     */
    public function exportBackupJson(): string
    {
        $payload = [
            'schema_version' => '2.0.0',
            'exported_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'users' => $this->pdo->query('SELECT * FROM users ORDER BY id ASC')->fetchAll(),
            'events' => $this->pdo->query('SELECT * FROM events ORDER BY id ASC')->fetchAll(),
            'comments' => $this->pdo->query('SELECT * FROM comments ORDER BY id ASC')->fetchAll(),
        ];

        return (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Restore from portable JSON backup inside a transaction.
     *
     * @return array{ok: bool, error?: string, restored?: array<string, int>}
     */
    public function restoreBackupJson(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['users'], $data['events'], $data['comments'])) {
            return ['ok' => false, 'error' => 'Invalid backup JSON payload.'];
        }

        $this->pdo->beginTransaction();
        $this->pdo->exec('DELETE FROM comment_votes');
        $this->pdo->exec('DELETE FROM event_votes');
        $this->pdo->exec('DELETE FROM comments');
        $this->pdo->exec('DELETE FROM events');
        $this->pdo->exec('DELETE FROM users');

        $insUser = $this->pdo->prepare('
            INSERT INTO users (id, username, email, password_hash, role, can_request_event, can_review_request, can_delete_user, is_active, created_at)
            VALUES (:id, :u, :e, :p, :r, :req, :rev, :del, :act, :c)
        ');
        foreach ($data['users'] as $u) {
            $insUser->execute([
                ':id' => (int) $u['id'],
                ':u' => (string) $u['username'],
                ':e' => (string) $u['email'],
                ':p' => (string) $u['password_hash'],
                ':r' => (string) $u['role'],
                ':req' => (int) $u['can_request_event'],
                ':rev' => (int) $u['can_review_request'],
                ':del' => (int) $u['can_delete_user'],
                ':act' => (int) $u['is_active'],
                ':c' => (string) $u['created_at'],
            ]);
        }

        $insEvent = $this->pdo->prepare('
            INSERT INTO events (id, user_id, title, description, facility, duration_minutes, status, event_start, event_end, likes, dislikes, remarks, created_at)
            VALUES (:id, :uid, :t, :d, :f, :dur, :s, :st, :en, :l, :dl, :rem, :c)
        ');
        foreach ($data['events'] as $e) {
            $insEvent->execute([
                ':id' => (int) $e['id'],
                ':uid' => (int) $e['user_id'],
                ':t' => (string) $e['title'],
                ':d' => (string) $e['description'],
                ':f' => (string) $e['facility'],
                ':dur' => (int) $e['duration_minutes'],
                ':s' => (string) $e['status'],
                ':st' => (string) $e['event_start'],
                ':en' => (string) $e['event_end'],
                ':l' => (int) $e['likes'],
                ':dl' => (int) $e['dislikes'],
                ':rem' => (string) $e['remarks'],
                ':c' => (string) $e['created_at'],
            ]);
        }

        $insComment = $this->pdo->prepare('
            INSERT INTO comments (id, event_id, user_id, body, likes, dislikes, created_at, updated_at)
            VALUES (:id, :eid, :uid, :b, :l, :dl, :c, :u)
        ');
        foreach ($data['comments'] as $c) {
            $insComment->execute([
                ':id' => (int) $c['id'],
                ':eid' => (int) $c['event_id'],
                ':uid' => (int) $c['user_id'],
                ':b' => (string) $c['body'],
                ':l' => (int) $c['likes'],
                ':dl' => (int) $c['dislikes'],
                ':c' => (string) $c['created_at'],
                ':u' => $c['updated_at'] ?? null,
            ]);
        }

        $this->pdo->commit();

        return [
            'ok' => true,
            'restored' => [
                'users' => count($data['users']),
                'events' => count($data['events']),
                'comments' => count($data['comments']),
            ],
        ];
    }
}
