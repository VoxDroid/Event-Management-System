<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class CommentService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForEvent(int $eventId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT c.*, u.username AS author, u.role
            FROM comments c
            JOIN users u ON u.id = c.user_id
            WHERE c.event_id = :eid
            ORDER BY c.created_at DESC, c.id DESC
        ');
        $stmt->execute([':eid' => $eventId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array{ok: bool, error?: string, comment_id?: int}
     */
    public function add(int $eventId, int $userId, string $body, string $now): array
    {
        $clean = Security::cleanText($body, 1000);
        if ($clean === '') {
            return ['ok' => false, 'error' => 'Comment cannot be empty.'];
        }

        $check = $this->pdo->prepare('SELECT id FROM events WHERE id = :id');
        $check->execute([':id' => $eventId]);
        if ($check->fetch() === false) {
            return ['ok' => false, 'error' => 'Event not found.'];
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO comments (event_id, user_id, body, likes, dislikes, created_at)
            VALUES (:eid, :uid, :b, 0, 0, :c)
        ');
        $stmt->execute([':eid' => $eventId, ':uid' => $userId, ':b' => $clean, ':c' => $now]);

        return ['ok' => true, 'comment_id' => (int) $this->pdo->lastInsertId()];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function edit(int $commentId, int $userId, string $body, string $now): array
    {
        $clean = Security::cleanText($body, 1000);
        if ($clean === '') {
            return ['ok' => false, 'error' => 'Comment cannot be empty.'];
        }

        $stmt = $this->pdo->prepare('UPDATE comments SET body = :b, updated_at = :u WHERE id = :id AND user_id = :uid');
        $stmt->execute([':b' => $clean, ':u' => $now, ':id' => $commentId, ':uid' => $userId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'You can only edit your own comments.'];
        }

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function delete(int $commentId, int $userId, bool $isAdmin): array
    {
        if ($isAdmin) {
            $stmt = $this->pdo->prepare('DELETE FROM comments WHERE id = :id');
            $stmt->execute([':id' => $commentId]);
        } else {
            $stmt = $this->pdo->prepare('DELETE FROM comments WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $commentId, ':uid' => $userId]);
        }
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'Comment not found or permission denied.'];
        }
        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string, likes?: int, dislikes?: int}
     */
    public function vote(int $commentId, int $userId, string $voteType): array
    {
        if (!in_array($voteType, ['like', 'dislike'], true)) {
            return ['ok' => false, 'error' => 'Invalid vote type.'];
        }

        return Database::transaction($this->pdo, function () use ($commentId, $userId, $voteType): array {
            $stmt = $this->pdo->prepare('SELECT id FROM comments WHERE id = :id');
            $stmt->execute([':id' => $commentId]);
            if ($stmt->fetch() === false) {
                return ['ok' => false, 'error' => 'Comment not found.'];
            }

            $existing = $this->pdo->prepare('SELECT id, vote_type FROM comment_votes WHERE user_id = :u AND comment_id = :c');
            $existing->execute([':u' => $userId, ':c' => $commentId]);
            $row = $existing->fetch();

            if ($row === false) {
                $this->pdo->prepare('INSERT INTO comment_votes (user_id, comment_id, vote_type) VALUES (:u, :c, :v)')
                    ->execute([':u' => $userId, ':c' => $commentId, ':v' => $voteType]);
            } elseif ((string) $row['vote_type'] === $voteType) {
                $this->pdo->prepare('DELETE FROM comment_votes WHERE id = :id')
                    ->execute([':id' => (int) $row['id']]);
            } else {
                $this->pdo->prepare('UPDATE comment_votes SET vote_type = :v WHERE id = :id')
                    ->execute([':v' => $voteType, ':id' => (int) $row['id']]);
            }

            $cntStmt = $this->pdo->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN vote_type = 'like' THEN 1 ELSE 0 END), 0) AS likes,
                    COALESCE(SUM(CASE WHEN vote_type = 'dislike' THEN 1 ELSE 0 END), 0) AS dislikes
                FROM comment_votes
                WHERE comment_id = :cid
            ");
            $cntStmt->execute([':cid' => $commentId]);
            $counts = $cntStmt->fetch();
            $likes = (int) ($counts['likes'] ?? 0);
            $dislikes = (int) ($counts['dislikes'] ?? 0);

            $this->pdo->prepare('UPDATE comments SET likes = :l, dislikes = :d WHERE id = :id')
                ->execute([':l' => $likes, ':d' => $dislikes, ':id' => $commentId]);

            return ['ok' => true, 'likes' => $likes, 'dislikes' => $dislikes];
        });
    }
}
