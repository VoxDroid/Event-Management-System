<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\CalendarService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class CalendarServiceTest extends TestCase
{
    public function testBuildMonthAndExportIcs(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $cal = new CalendarService($pdo);

        $grid = $cal->buildMonth(2026, 12);
        $this->assertSame('December 2026', $grid['label']);
        $this->assertCount(31, $grid['days']);
        $this->assertNotEmpty($grid['days'][17]['events']); // Dec 18

        $ics = $cal->exportIcs();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('Annual Systems Architecture Symposium', $ics);
        $this->assertStringContainsString('END:VCALENDAR', $ics);
    }
}
