<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\EventService;
use VoxDroid\EMS\Router;
use VoxDroid\EMS\Security;

final class StressAndSecurityTest extends TestCase
{
    public function testSqlInjectionWildcardsAndMultiViewXssHardening(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $router = new Router($pdo, dirname(__DIR__) . '/templates');

        $session = ['user_id' => 1];
        $tok = Security::csrfToken($session);

        // Stacked, boolean, UNION, and LIKE wildcard SQLi payloads
        foreach (["'; DROP TABLE users; --", "' OR '1'='1", "' UNION SELECT 1,2,3,4,5,6,7,8,9,10,11,12,13,14 --", "%%%"] as $sqli) {
            $res = $router->dispatch('GET', '/', ['q' => $sqli], [], $session, '2026-12-18 09:00:00');
            $this->assertSame(200, $res['status']);
        }
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // Stored XSS payload in event title & description must be escaped across home, detail, calendar, and admin
        $xss = '<script>alert("xss")</script><img src=x onerror=alert(1)>';
        $createRes = $router->dispatch('POST', '/request', [], [
            'csrf_token' => $tok,
            'title' => $xss,
            'description' => $xss,
            'facility' => 'Media Lab',
            'event_start' => '2026-12-28 09:00:00',
            'event_end' => '2026-12-28 10:00:00',
        ], $session, '2026-12-18 09:00:00');
        $this->assertSame(302, $createRes['status']);

        $routes = [
            ['/', []],
            ['/event', ['id' => '5']],
            ['/calendar', ['year' => '2026', 'month' => '12']],
            ['/admin', []],
        ];
        foreach ($routes as [$path, $query]) {
            $page = $router->dispatch('GET', $path, $query, [], $session, '2026-12-18 09:00:00');
            $this->assertSame(200, $page['status']);
            $this->assertStringNotContainsString('<script>alert("xss")</script>', $page['body']);
            $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $page['body']);
            if ($path !== '/calendar') {
                $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $page['body']);
            }
        }
    }

    public function testStressTestFiveHundredActiveEventsAndRealConflictIntegrity(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $events = new EventService($pdo);

        for ($i = 0; $i < 500; $i++) {
            $dayOffset = intdiv($i, 6) + 1;
            $fac = Database::FACILITIES[$i % count(Database::FACILITIES)];
            $date = (new \DateTimeImmutable('2027-01-01'))->modify("+{$dayOffset} days")->format('Y-m-d');
            $r = $events->createRequest(2, "Load Event #{$i}", "Stress description {$i}", $fac, "{$date} 09:00:00", "{$date} 10:00:00", '2026-12-18 09:00:00');
            $this->assertTrue($r['ok']);
            $this->assertTrue($events->reviewEvent((int) $r['event_id'], 'active', 'Batch approved')['ok']);
        }

        $this->assertCount(504, $events->listEvents());
        // Real overlap against active 500-event pool must fail
        $overlap = $events->createRequest(2, 'Collide', 'Should conflict', Database::FACILITIES[0], '2027-01-02 09:30:00', '2027-01-02 10:30:00', '2026-12-18 09:00:00');
        $this->assertFalse($overlap['ok']);
        // Exact adjacent slot must succeed
        $adjacent = $events->createRequest(2, 'Adjacent', 'Should pass', Database::FACILITIES[0], '2027-01-02 10:00:00', '2027-01-02 11:00:00', '2026-12-18 09:00:00');
        $this->assertTrue($adjacent['ok']);
    }
}
