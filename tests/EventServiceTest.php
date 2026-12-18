<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use InvalidArgumentException;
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

    public function testCreateRequestValidationsStrictDatesAndConflicts(): void
    {
        $this->assertFalse($this->events->createRequest(2, 'Hi', 'Desc', 'Main Auditorium', '2026-12-25 10:00:00', '2026-12-25 11:00:00', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', '', 'Main Auditorium', '2026-12-25 10:00:00', '2026-12-25 11:00:00', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', 'Desc', 'Fake Room', '2026-12-25 10:00:00', '2026-12-25 11:00:00', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', 'Desc', 'Main Auditorium', '2026-02-31 10:00:00', '2026-03-04 11:00:00', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', 'Desc', 'Main Auditorium', '2026-12-25 10:00:00', '2026-12-25 10:00:00', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->events->createRequest(2, 'Valid Title', 'Desc', 'Main Auditorium', '2026-12-25 10:00:00', '2026-12-25 10:00:20', '2026-12-18 09:00:00')['ok']);

        // Overlaps seeded ongoing event in Main Auditorium (08:00-12:00)
        $this->assertFalse($this->events->createRequest(2, 'Overlap', 'Desc', 'Main Auditorium', '2026-12-18 10:00:00', '2026-12-18 11:00:00', '2026-12-18 09:00:00')['ok']);

        // Adjacent non-overlapping slot (12:00-13:00) succeeds with exact duration
        $ok = $this->events->createRequest(2, 'Adj', 'Adjacent slot', 'Main Auditorium', '2026-12-18T12:00', '2026-12-18T13:00', '2026-12-18 09:00:00');
        $this->assertTrue($ok['ok']);
        $ev = $this->events->findById((int) $ok['event_id']);
        $this->assertSame(60, (int) $ev['duration_minutes']);

        $this->expectException(InvalidArgumentException::class);
        $this->events->hasFacilityConflict('Main Auditorium', '2026-12-18 12:00:00', '2026-12-18 10:00:00');
    }

    public function testListReviewStateMachineWithdrawSyncAndVotes(): void
    {
        $this->assertCount(1, $this->events->listEvents('active', 'Facility', 'Conference Suite A'));
        // LIKE wildcard % must be escaped, not match all rows
        $this->assertCount(0, $this->events->listEvents(null, '%', null));
        $this->assertCount(2, $this->events->listByUser(2));

        // Review validations & state machine
        $this->assertFalse($this->events->reviewEvent(3, 'invalid', '')['ok']);
        $this->assertFalse($this->events->reviewEvent(999, 'active', '')['ok']);
        // Cannot resurrect completed event #4
        $this->assertFalse($this->events->reviewEvent(4, 'active', '')['ok']);

        // Two overlapping pending events; approving second must fail on conflict
        $e1 = $this->events->createRequest(2, 'Conf A', 'Desc', 'Media Lab', '2026-12-26 10:00:00', '2026-12-26 12:00:00', '2026-12-18 09:00:00');
        $e2 = $this->events->createRequest(2, 'Conf B', 'Desc', 'Media Lab', '2026-12-26 11:00:00', '2026-12-26 13:00:00', '2026-12-18 09:00:00');
        $this->assertTrue($this->events->reviewEvent((int) $e1['event_id'], 'active', 'OK')['ok']);
        $this->assertFalse($this->events->reviewEvent((int) $e2['event_id'], 'active', 'No')['ok']);

        // Cross-user pending withdrawal fails; owner withdrawal succeeds & deletes row
        $this->assertFalse($this->events->withdrawRequest((int) $e2['event_id'], 1)['ok']);
        $this->assertTrue($this->events->withdrawRequest((int) $e2['event_id'], 2)['ok']);
        $this->assertNull($this->events->findById((int) $e2['event_id']));

        // Sync statuses
        $this->assertSame(2, $this->events->syncStatuses('2026-12-20 14:30:00')); // active #2 -> ongoing, ongoing #1 -> completed? Wait: #1 ends 12-18 12:00 so #1 -> completed & #2 -> ongoing = 2
        $this->assertSame('completed', $this->events->findById(1)['status']);
        $this->assertSame('ongoing', $this->events->findById(2)['status']);

        // Voting
        $this->assertFalse($this->events->vote(1, 2, 'bad')['ok']);
        $this->assertFalse($this->events->vote(999, 2, 'like')['ok']);
        $v1 = $this->events->vote(1, 2, 'like');
        $this->assertSame(1, $v1['likes']);
        $v2 = $this->events->vote(1, 2, 'dislike');
        $this->assertSame(0, $v2['likes']);
        $this->assertSame(1, $v2['dislikes']);
        $v3 = $this->events->vote(1, 2, 'dislike');
        $this->assertSame(0, $v3['dislikes']);
    }
}
