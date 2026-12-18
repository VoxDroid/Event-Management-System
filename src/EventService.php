<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use DateTimeImmutable;
use PDO;

final class EventService
{
    public const VALID_STATUSES = ['pending', 'active', 'denied', 'ongoing', 'completed'];

    private const ALLOWED_TRANSITIONS = [
        'pending' => ['active', 'denied'],
        'active' => ['denied', 'completed'],
        'ongoing' => ['completed'],
        'denied' => [],
        'completed' => [],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function parseTimestamp(string $value): ?DateTimeImmutable
    {
        $trimmed = trim($value);
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d H:i'] as $fmt) {
            $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $trimmed);
            $errors = DateTimeImmutable::getLastErrors();
            if (
                $dt !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            ) {
                $year = (int) $dt->format('Y');
                if ($year >= 2000 && $year <= 2100) {
                    return $dt;
                }
            }
        }
        return null;
    }

    /**
     * @return array{ok: bool, error?: string, event_id?: int}
     */
    public function createRequest(
        int $userId,
        string $title,
        string $description,
        string $facility,
        string $start,
        string $end,
        string $now
    ): array {
        $title = Security::cleanText($title, 120);
        $description = Security::cleanText($description, 2000);
        $facility = Security::cleanText($facility, 100);

        if (mb_strlen($title, 'UTF-8') < 3) {
            return ['ok' => false, 'error' => 'Event title must be at least 3 characters.'];
        }
        if ($description === '') {
            return ['ok' => false, 'error' => 'Event description is required.'];
        }
        if (!in_array($facility, Database::FACILITIES, true)) {
            return ['ok' => false, 'error' => 'Selected facility is not valid.'];
        }

        $startDt = self::parseTimestamp($start);
        $endDt = self::parseTimestamp($end);
        if ($startDt === null || $endDt === null || $endDt <= $startDt) {
            return ['ok' => false, 'error' => 'Event end time must be after start time.'];
        }

        $diffSeconds = $endDt->getTimestamp() - $startDt->getTimestamp();
        if ($diffSeconds < 60) {
            return ['ok' => false, 'error' => 'Event duration must be at least 1 minute.'];
        }

        $startNorm = $startDt->format('Y-m-d H:i:s');
        $endNorm = $endDt->format('Y-m-d H:i:s');
        $durationMinutes = (int) round($diffSeconds / 60);

        return Database::transaction($this->pdo, function () use ($userId, $title, $description, $facility, $durationMinutes, $startNorm, $endNorm, $now): array {
            if ($this->hasFacilityConflict($facility, $startNorm, $endNorm)) {
                return ['ok' => false, 'error' => 'Selected facility is already booked during that time window.'];
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO events (user_id, title, description, facility, duration_minutes, status, event_start, event_end, likes, dislikes, remarks, created_at)
                VALUES (:uid, :t, :d, :f, :dur, :st, :s, :e, 0, 0, :rem, :c)
            ');
            $stmt->execute([
                ':uid' => $userId,
                ':t' => $title,
                ':d' => $description,
                ':f' => $facility,
                ':dur' => $durationMinutes,
                ':st' => 'pending',
                ':s' => $startNorm,
                ':e' => $endNorm,
                ':rem' => '',
                ':c' => $now,
            ]);

            return ['ok' => true, 'event_id' => (int) $this->pdo->lastInsertId()];
        });
    }

    public function hasFacilityConflict(string $facility, string $start, string $end, ?int $excludeEventId = null): bool
    {
        $startDt = self::parseTimestamp($start);
        $endDt = self::parseTimestamp($end);
        if ($startDt === null || $endDt === null || $endDt <= $startDt) {
            throw new \InvalidArgumentException('Invalid conflict check interval.');
        }

        $sql = "
            SELECT COUNT(*) FROM events
            WHERE facility = :f
              AND status IN ('active', 'ongoing')
              AND event_start < :end
              AND event_end > :start
        ";
        $params = [
            ':f' => $facility,
            ':start' => $startDt->format('Y-m-d H:i:s'),
            ':end' => $endDt->format('Y-m-d H:i:s'),
        ];
        if ($excludeEventId !== null) {
            $sql .= ' AND id != :eid';
            $params[':eid'] = $excludeEventId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listEvents(?string $status = null, ?string $query = null, ?string $facility = null): array
    {
        $sql = '
            SELECT e.*, u.username AS organizer
            FROM events e
            JOIN users u ON u.id = e.user_id
            WHERE 1=1
        ';
        $params = [];

        if ($status !== null && $status !== '' && in_array($status, self::VALID_STATUSES, true)) {
            $sql .= ' AND e.status = :status';
            $params[':status'] = $status;
        }
        if ($facility !== null && $facility !== '') {
            $sql .= ' AND e.facility = :facility';
            $params[':facility'] = $facility;
        }
        if ($query !== null && trim($query) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($query), 'UTF-8'));
            $sql .= " AND (LOWER(e.title) LIKE :q1 ESCAPE '!' OR LOWER(e.description) LIKE :q2 ESCAPE '!' OR LOWER(e.facility) LIKE :q3 ESCAPE '!')";
            $like = '%' . $escaped . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql .= ' ORDER BY e.event_start ASC, e.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByUser(int $userId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT e.*, u.username AS organizer
            FROM events e
            JOIN users u ON u.id = e.user_id
            WHERE e.user_id = :uid
            ORDER BY e.created_at DESC, e.id DESC
        ');
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $eventId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT e.*, u.username AS organizer
            FROM events e
            JOIN users u ON u.id = e.user_id
            WHERE e.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $eventId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function reviewEvent(int $eventId, string $decision, string $remarks): array
    {
        if (!in_array($decision, ['active', 'denied', 'completed'], true)) {
            return ['ok' => false, 'error' => 'Invalid review status.'];
        }

        return Database::transaction($this->pdo, function () use ($eventId, $decision, $remarks): array {
            $event = $this->findById($eventId);
            if ($event === null) {
                return ['ok' => false, 'error' => 'Event not found.'];
            }

            $currentStatus = (string) $event['status'];
            if (!in_array($decision, self::ALLOWED_TRANSITIONS[$currentStatus] ?? [], true)) {
                return ['ok' => false, 'error' => 'Invalid status transition from ' . $currentStatus . ' to ' . $decision . '.'];
            }

            if ($decision === 'active' && $this->hasFacilityConflict(
                (string) $event['facility'],
                (string) $event['event_start'],
                (string) $event['event_end'],
                $eventId
            )) {
                return ['ok' => false, 'error' => 'Cannot approve: facility conflicts with an existing scheduled event.'];
            }

            $stmt = $this->pdo->prepare('UPDATE events SET status = :s, remarks = :r WHERE id = :id AND status = :expected');
            $stmt->execute([
                ':s' => $decision,
                ':r' => Security::cleanText($remarks, 255),
                ':id' => $eventId,
                ':expected' => $currentStatus,
            ]);
            if ($stmt->rowCount() === 0) {
                return ['ok' => false, 'error' => 'Event status changed concurrently; please retry.']; // @codeCoverageIgnore
            }

            return ['ok' => true];
        });
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function withdrawRequest(int $eventId, int $userId): array
    {
        $stmt = $this->pdo->prepare("DELETE FROM events WHERE id = :id AND user_id = :uid AND status = 'pending'");
        $stmt->execute([':id' => $eventId, ':uid' => $userId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'Only your own pending requests can be withdrawn.'];
        }
        return ['ok' => true];
    }

    public function syncStatuses(string $now): int
    {
        return Database::transaction($this->pdo, function () use ($now): int {
            $updated = 0;

            $s1 = $this->pdo->prepare("
                UPDATE events SET status = 'ongoing'
                WHERE status = 'active' AND event_start <= :n1 AND event_end > :n2
            ");
            $s1->execute([':n1' => $now, ':n2' => $now]);
            $updated += $s1->rowCount();

            $s2 = $this->pdo->prepare("
                UPDATE events SET status = 'completed'
                WHERE status IN ('active', 'ongoing') AND event_end <= :n
            ");
            $s2->execute([':n' => $now]);
            $updated += $s2->rowCount();

            return $updated;
        });
    }

    /**
     * @return array{ok: bool, error?: string, likes?: int, dislikes?: int}
     */
    public function vote(int $eventId, int $userId, string $voteType): array
    {
        if (!in_array($voteType, ['like', 'dislike'], true)) {
            return ['ok' => false, 'error' => 'Invalid vote type.'];
        }

        return Database::transaction($this->pdo, function () use ($eventId, $userId, $voteType): array {
            $event = $this->findById($eventId);
            if ($event === null) {
                return ['ok' => false, 'error' => 'Event not found.'];
            }

            $existing = $this->pdo->prepare('SELECT id, vote_type FROM event_votes WHERE user_id = :u AND event_id = :e');
            $existing->execute([':u' => $userId, ':e' => $eventId]);
            $row = $existing->fetch();

            if ($row === false) {
                $this->pdo->prepare('INSERT INTO event_votes (user_id, event_id, vote_type) VALUES (:u, :e, :v)')
                    ->execute([':u' => $userId, ':e' => $eventId, ':v' => $voteType]);
            } elseif ((string) $row['vote_type'] === $voteType) {
                $this->pdo->prepare('DELETE FROM event_votes WHERE id = :id')
                    ->execute([':id' => (int) $row['id']]);
            } else {
                $this->pdo->prepare('UPDATE event_votes SET vote_type = :v WHERE id = :id')
                    ->execute([':v' => $voteType, ':id' => (int) $row['id']]);
            }

            $cntStmt = $this->pdo->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN vote_type = 'like' THEN 1 ELSE 0 END), 0) AS likes,
                    COALESCE(SUM(CASE WHEN vote_type = 'dislike' THEN 1 ELSE 0 END), 0) AS dislikes
                FROM event_votes
                WHERE event_id = :eid
            ");
            $cntStmt->execute([':eid' => $eventId]);
            $counts = $cntStmt->fetch();
            $likes = (int) ($counts['likes'] ?? 0);
            $dislikes = (int) ($counts['dislikes'] ?? 0);

            $this->pdo->prepare('UPDATE events SET likes = :l, dislikes = :d WHERE id = :id')
                ->execute([':l' => $likes, ':d' => $dislikes, ':id' => $eventId]);

            return ['ok' => true, 'likes' => $likes, 'dislikes' => $dislikes];
        });
    }
}
