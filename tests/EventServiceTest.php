<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\EventService;

final class EventServiceTest extends TestCase
{
    private PDO $pdo;
    private EventService $events;

    protected function setUp(): void
    {
        $this->pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($this->pdo);
        Database::seedDefaults($this->pdo, '2026-12-18 09:00:00');
        $this->events = new EventService($this->pdo);
    }

    public function testCreateValidationConflictAndReview(): void
    {
        $now = '2026-12-18 09:00:00';
        $this->assertFalse($this->events->createRequest(2, 'Hi', 'Desc', 'Media Lab', '2026-12-25 10:00:00', '2026-12-25 11:00:00', $now)['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', '', 'Media Lab', '2026-12-25 10:00:00', '2026-12-25 11:00:00', $now)['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', 'Desc', 'Unknown Room', '2026-12-25 10:00:00', '2026-12-25 11:00:00', $now)['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', 'Desc', 'Media Lab', '2026-12-25 12:00:00', '2026-12-25 10:00:00', $now)['ok']);

        // Conflict with seeded ongoing event (Main Auditorium, 2026-12-18 08:00-12:00)
        $this->assertFalse($this->events->createRequest(2, 'Overlap Event', 'Desc', 'Main Auditorium', '2026-12-18 10:00:00', '2026-12-18 11:00:00', $now)['ok']);

        // Create two overlapping pending requests, approve first, second approval must block!
        $r1 = $this->events->createRequest(2, 'Media Session 1', 'First slot', 'Media Lab', '2026-12-26 10:00:00', '2026-12-26 12:00:00', $now);
        $r2 = $this->events->createRequest(2, 'Media Session 2', 'Competing slot', 'Media Lab', '2026-12-26 11:00:00', '2026-12-26 13:00:00', $now);
        $this->assertTrue($r1['ok']);
        $this->assertTrue($r2['ok']);

        $this->assertFalse($this->events->reviewEvent((int) $r1['event_id'], 'invalid', '')['ok']);
        $this->assertFalse($this->events->reviewEvent(9999, 'active', '')['ok']);
        $this->assertTrue($this->events->reviewEvent((int) $r1['event_id'], 'active', 'Approved')['ok']);
        $this->assertFalse($this->events->reviewEvent((int) $r2['event_id'], 'active', 'Conflict')['ok']);
        $this->assertTrue($this->events->reviewEvent((int) $r2['event_id'], 'denied', 'Room busy')['ok']);
    }

    public function testListingWithdrawSyncAndVoting(): void
    {
        $this->assertCount(1, $this->events->listEvents('ongoing', 'Symposium', 'Main Auditorium'));
        $this->assertGreaterThanOrEqual(2, count($this->events->listByUser(2)));

        // Withdraw pending event #3; cannot withdraw non-existent or non-pending
        $this->assertFalse($this->events->withdrawRequest(9999, 2)['ok']);
        $this->assertFalse($this->events->withdrawRequest(1, 1)['ok']);
        $this->assertTrue($this->events->withdrawRequest(3, 2)['ok']);

        // Status sync transitions active -> ongoing -> completed
        $this->assertGreaterThanOrEqual(1, $this->events->syncStatuses('2026-12-20 14:30:00'));
        $this->assertSame('ongoing', $this->events->findById(2)['status']);
        $this->assertGreaterThanOrEqual(1, $this->events->syncStatuses('2026-12-21 00:00:00'));
        $this->assertSame('completed', $this->events->findById(2)['status']);

        // Voting: invalid, missing, like, switch to dislike, toggle off
        $this->assertFalse($this->events->vote(1, 2, 'invalid')['ok']);
        $this->assertFalse($this->events->vote(9999, 2, 'like')['ok']);
        $v1 = $this->events->vote(1, 2, 'like');
        $this->assertSame(1, $v1['likes']);
        $v2 = $this->events->vote(1, 2, 'dislike');
        $this->assertSame(0, $v2['likes']);
        $this->assertSame(1, $v2['dislikes']);
        $v3 = $this->events->vote(1, 2, 'dislike');
        $this->assertSame(0, $v3['dislikes']);
    }
}
