<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\CalendarService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\EventService;

final class CalendarServiceTest extends TestCase
{
    public function testBuildMonthClampingHalfOpenMidnightAndRfc5545Ics(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $events = new EventService($pdo);

        // Midnight boundary event ending 2026-12-19 00:00:00 must NOT bleed into Dec 19
        $ev = $events->createRequest(
            2,
            'Late Session; With, Backslash \\ and Long Summary Text That Exceeds Seventy Five Octets Easily',
            "Line 1\\path\r\nLine 2; semi, comma",
            'Media Lab',
            '2026-12-18 22:00:00',
            '2026-12-19 00:00:00',
            '2026-12-18 09:00:00'
        );
        $events->reviewEvent((int) $ev['event_id'], 'active', 'Approved');

        $cal = new CalendarService($pdo);
        $clamped = $cal->buildMonth(99999, 13);
        $this->assertSame(2100, $clamped['year']);
        $this->assertSame(12, $clamped['month']);

        $dec = $cal->buildMonth(2026, 12);
        $this->assertSame('December 2026', $dec['label']);
        $dec18Ids = array_column($dec['days'][17]['events'], 'id');
        $dec19Ids = array_column($dec['days'][18]['events'], 'id');
        $this->assertContains((int) $ev['event_id'], $dec18Ids);
        $this->assertNotContains((int) $ev['event_id'], $dec19Ids);

        $ics = $cal->exportIcs('2026-12-18 09:00:00');
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('DTSTAMP:20261218T090000Z', $ics);
        $this->assertStringContainsString('DTSTART:20261218T220000Z', $ics);
        $this->assertStringContainsString('DTEND:20261219T000000Z', $ics);
        $this->assertStringContainsString('Line 1\\\\path\\nLine 2\\; semi\\, comma', $ics);
        $this->assertStringNotContainsString('Open Source Hardware Workshop', $ics); // pending excluded

        // Verify 75-octet RFC 5545 folding on every line
        foreach (explode("\r\n", trim($ics)) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), "Unfolded line exceeded 75 octets: {$line}");
        }
    }
}
