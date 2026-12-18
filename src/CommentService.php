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
            SELECT c.*, u.username AS author, u.role AS author_role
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
        $body = Security::cleanText($body, 1000);
        if ($body === '') {
            return ['ok' => false, 'error' => 'Comment cannot be empty.'];
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO comments (event_id, user_id, body, likes, dislikes, created_at)
            VALUES (:e, :u, :b, 0, 0, :c)
        ');
        $stmt->execute([':e' => $eventId, ':u' => $userId, ':b' => $body, ':c' => $now]);

        return ['ok' => true, 'comment_id' => (int) $this->pdo->lastInsertId()];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function edit(int $commentId, int $userId, string $body, string $now): array
    {
        $body = Security::cleanText($body, 1000);
        if ($body === '') {
            return ['ok' => false, 'error' => 'Comment cannot be empty.'];
        }

        $stmt = $this->pdo->prepare('SELECT user_id FROM comments WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $commentId]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['user_id'] !== $userId) {
            return ['ok' => false, 'error' => 'You can only edit your own comments.'];
        }

        $this->pdo->prepare('UPDATE comments SET body = :b, updated_at = :u WHERE id = :id')
            ->execute([':b' => $body, ':u' => $now, ':id' => $commentId]);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function delete(int $commentId, int $actorId, bool $isAdmin): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM comments WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $commentId]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'error' => 'Comment not found.'];
        }
        if (!$isAdmin && (int) $row['user_id'] !== $actorId) {
            return ['ok' => false, 'error' => 'Not authorized to delete this comment.'];
        }

        $this->pdo->prepare('DELETE FROM comments WHERE id = :id')->execute([':id' => $commentId]);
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

        $exists = $this->pdo->prepare('SELECT id FROM comments WHERE id = :id LIMIT 1');
        $exists->execute([':id' => $commentId]);
        if (!$exists->fetch()) {
            return ['ok' => false, 'error' => 'Comment not found.'];
        }

        $existing = $this->pdo->prepare('SELECT id, vote_type FROM comment_votes WHERE user_id = :u AND comment_id = :c');
        $existing->execute([':u' => $userId, ':c' => $commentId]);
        $row = $existing->fetch();

        if ($row === false) {
            $this->pdo->prepare('INSERT INTO comment_votes (user_id, comment_id, vote_type) VALUES (:u, :c, :v)')
                ->execute([':u' => $userId, ':c' => $commentId, ':v' => $voteType]);
        } elseif ((string) $row['vote_type'] === $voteType) {
            $this->pdo->prepare('DELETE FROM comment_votes WHERE id = :id')->execute([':id' => (int) $row['id']]);
        } else {
            $this->pdo->prepare('UPDATE comment_votes SET vote_type = :v WHERE id = :id')
                ->execute([':v' => $voteType, ':id' => (int) $row['id']]);
        }

        $likes = (int) $this->pdo->query("SELECT COUNT(*) FROM comment_votes WHERE comment_id = {$commentId} AND vote_type = 'like'")->fetchColumn();
        $dislikes = (int) $this->pdo->query("SELECT COUNT(*) FROM comment_votes WHERE comment_id = {$commentId} AND vote_type = 'dislike'")->fetchColumn();
        $this->pdo->prepare('UPDATE comments SET likes = :l, dislikes = :d WHERE id = :id')
            ->execute([':l' => $likes, ':d' => $dislikes, ':id' => $commentId]);

        return ['ok' => true, 'likes' => $likes, 'dislikes' => $dislikes];
    }
}
