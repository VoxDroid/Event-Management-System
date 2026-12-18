<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\EventService;
use VoxDroid\EMS\Router;
use VoxDroid\EMS\Security;

final class StressAndSecurityTest extends TestCase
{
    public function testSqlInjectionAndXssHardening(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $router = new Router($pdo, dirname(__DIR__) . '/templates');

        $session = ['user_id' => 1];
        $tok = Security::csrfToken($session);

        // SQLi payload in search query
        $sqli = "'; DROP TABLE users; --";
        $res = $router->dispatch('GET', '/', ['q' => $sqli], [], $session, '2026-12-18 09:00:00');
        $this->assertSame(200, $res['status']);
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // Stored XSS payload in event title & description must be HTML-escaped on output
        $xss = '<script>alert("xss")</script><img src=x onerror=alert(1)>';
        $router->dispatch('POST', '/request', [], [
            'csrf_token' => $tok,
            'title' => $xss,
            'description' => $xss,
            'facility' => 'Media Lab',
            'event_start' => '2026-12-28 09:00:00',
            'event_end' => '2026-12-28 10:00:00',
        ], $session, '2026-12-18 09:00:00');

        $page = $router->dispatch('GET', '/', [], [], $session, '2026-12-18 09:00:00');
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $page['body']);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $page['body']);
    }

    public function testStressTestFiveHundredEventsAndConflictIntegrity(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $events = new EventService($pdo);

        $t0 = microtime(true);
        for ($i = 0; $i < 500; $i++) {
            $dayOffset = intdiv($i, 6) + 1;
            $fac = Database::FACILITIES[$i % count(Database::FACILITIES)];
            $date = date('Y-m-d', strtotime("2027-01-01 +{$dayOffset} days"));
            $r = $events->createRequest(2, "Load Event #{$i}", "Stress description {$i}", $fac, "{$date} 09:00:00", "{$date} 10:00:00", '2026-12-18 09:00:00');
            $this->assertTrue($r['ok']);
        }
        $elapsed = microtime(true) - $t0;

        $this->assertCount(504, $events->listEvents());
        $this->assertLessThan(5.0, $elapsed, '500 event insertions should complete well under 5 seconds');
    }
}
