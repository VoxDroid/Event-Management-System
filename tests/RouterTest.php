<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\Router;
use VoxDroid\EMS\Security;

final class RouterTest extends TestCase
{
    private PDO $pdo;
    private Router $router;
    private string $now = '2026-12-18 09:00:00';

    protected function setUp(): void
    {
        $this->pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($this->pdo);
        Database::seedDefaults($this->pdo, $this->now);
        $this->router = new Router($this->pdo, dirname(__DIR__) . '/templates');
    }

    public function testPublicRoutesAndApis(): void
    {
        $session = [];
        $r = $this->router->dispatch('GET', '/index.php', ['q' => 'Symposium', 'status' => 'ongoing', 'facility' => 'Main Auditorium'], [], $session, $this->now);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Annual Systems Architecture Symposium', $r['body']);

        $cal = $this->router->dispatch('GET', '/calendar', ['year' => '2026', 'month' => '12'], [], $session, $this->now);
        $this->assertSame(200, $cal['status']);

        $ics = $this->router->dispatch('GET', '/calendar.ics', [], [], $session, $this->now);
        $this->assertSame(200, $ics['status']);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics['body']);

        $health = $this->router->dispatch('GET', '/api/health', [], [], $session, $this->now);
        $this->assertSame(200, $health['status']);

        $badConf = $this->router->dispatch('GET', '/api/conflict', [], [], $session, $this->now);
        $this->assertSame(400, $badConf['status']);

        $okConf = $this->router->dispatch('GET', '/api/conflict', [
            'facility' => 'Main Auditorium',
            'start' => '2026-12-18 09:00:00',
            'end' => '2026-12-18 10:00:00',
        ], [], $session, $this->now);
        $this->assertSame(200, $okConf['status']);
        $this->assertStringContainsString('"conflict":true', $okConf['body']);

        $notFound = $this->router->dispatch('GET', '/does-not-exist', [], [], $session, $this->now);
        $this->assertSame(404, $notFound['status']);
    }

    public function testAuthFlowsCsrfAndGuards(): void
    {
        $session = [];
        // CSRF reject
        $csrfFail = $this->router->dispatch('POST', '/login', [], ['identifier' => 'admin', 'password' => 'AdminPass!2026'], $session, $this->now);
        $this->assertSame(403, $csrfFail['status']);

        $tok = Security::csrfToken($session);

        // GET auth forms
        $this->assertSame(200, $this->router->dispatch('GET', '/login', [], [], $session, $this->now)['status']);
        $this->assertSame(200, $this->router->dispatch('GET', '/register', [], [], $session, $this->now)['status']);
        $this->assertSame(200, $this->router->dispatch('GET', '/recover', [], [], $session, $this->now)['status']);

        // Failed login + success login
        $this->assertSame(401, $this->router->dispatch('POST', '/login', [], ['csrf_token' => $tok, 'identifier' => 'admin', 'password' => 'bad'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/login', [], ['csrf_token' => $tok, 'identifier' => 'admin', 'password' => 'AdminPass!2026'], $session, $this->now)['status']);

        // Logout
        $this->assertSame(302, $this->router->dispatch('POST', '/logout', [], ['csrf_token' => $tok], $session, $this->now)['status']);

        // Register fail + success
        $tok = Security::csrfToken($session);
        $this->assertSame(422, $this->router->dispatch('POST', '/register', [], ['csrf_token' => $tok, 'username' => 'x', 'email' => 'bad', 'password' => '1'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/register', [], ['csrf_token' => $tok, 'username' => 'mira', 'email' => 'mira@ems.local', 'password' => 'MiraPass99'], $session, $this->now)['status']);

        // Recover fail + token + reset fail + reset ok
        $this->assertSame(404, $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'email' => 'none@ems.local'], $session, $this->now)['status']);
        $recOk = $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'email' => 'mira@ems.local'], $session, $this->now);
        $this->assertSame(200, $recOk['status']);
        preg_match('/Recovery token issued: ([a-f0-9]+)/', $recOk['body'], $m);
        $this->assertSame(422, $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'reset_token' => 'bad', 'new_password' => 'NewPass123'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'reset_token' => $m[1], 'new_password' => 'NewPass123'], $session, $this->now)['status']);

        // Stale deleted user session resets cleanly + suspended user blocked
        $session = ['user_id' => 9999];
        $this->assertSame(200, $this->router->dispatch('GET', '/', [], [], $session, $this->now)['status']);
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE id = 2");
        $session = ['user_id' => 2];
        $this->assertSame(403, $this->router->dispatch('GET', '/', [], [], $session, $this->now)['status']);
    }

    public function testEventDetailUserRequestsProfileAndAdminRoutes(): void
    {
        $session = [];
        // Unauth redirects
        $this->assertSame(302, $this->router->dispatch('GET', '/request', [], [], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('GET', '/my-requests', [], [], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('GET', '/profile', [], [], $session, $this->now)['status']);
        $this->assertSame(403, $this->router->dispatch('GET', '/admin', [], [], $session, $this->now)['status']);
        $this->assertSame(404, $this->router->dispatch('GET', '/event', ['id' => '9999'], [], $session, $this->now)['status']);

        $tok = Security::csrfToken($session);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'vote_event', 'vote_type' => 'like'], $session, $this->now)['status']);

        // Sign in as regular user #2
        $session = ['user_id' => 2];
        $tok = Security::csrfToken($session);

        $this->assertSame(200, $this->router->dispatch('GET', '/event', ['id' => '1'], [], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'vote_event', 'vote_type' => 'like'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'add_comment', 'body' => 'Hello EMS'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'edit_comment', 'comment_id' => '2', 'body' => 'Edited EMS'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'vote_comment', 'comment_id' => '2', 'vote_type' => 'like'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'delete_comment', 'comment_id' => '2'], $session, $this->now)['status']);

        // Request event + withdraw
        $this->assertSame(200, $this->router->dispatch('GET', '/request', [], [], $session, $this->now)['status']);
        $this->assertSame(422, $this->router->dispatch('POST', '/request', [], ['csrf_token' => $tok, 'title' => 'x'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/request', [], [
            'csrf_token' => $tok,
            'title' => 'Design Review',
            'description' => 'UI architecture check',
            'facility' => 'Media Lab',
            'event_start' => '2026-12-27 10:00:00',
            'event_end' => '2026-12-27 11:30:00',
        ], $session, $this->now)['status']);
        $this->assertSame(200, $this->router->dispatch('GET', '/my-requests', [], [], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/my-requests', [], ['csrf_token' => $tok, 'action' => 'withdraw', 'event_id' => '5'], $session, $this->now)['status']);

        // Permission check for can_request_event = 0
        $this->pdo->exec("UPDATE users SET can_request_event = 0 WHERE id = 2");
        $this->assertSame(403, $this->router->dispatch('GET', '/request', [], [], $session, $this->now)['status']);

        // Profile GET + POST fail + POST ok
        $this->assertSame(200, $this->router->dispatch('GET', '/profile', [], [], $session, $this->now)['status']);
        $this->assertSame(422, $this->router->dispatch('POST', '/profile', [], ['csrf_token' => $tok, 'email' => 'bad'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/profile', [], ['csrf_token' => $tok, 'email' => 'elena_new@ems.local'], $session, $this->now)['status']);

        // Admin console GET tabs + export + POST actions
        $session = ['user_id' => 1];
        $tok = Security::csrfToken($session);
        foreach (['events', 'users', 'comments', 'database'] as $tab) {
            $this->assertSame(200, $this->router->dispatch('GET', '/admin', ['tab' => $tab], [], $session, $this->now)['status']);
        }
        $backupResp = $this->router->dispatch('GET', '/admin', ['export' => 'backup'], [], $session, $this->now);
        $this->assertSame(200, $backupResp['status']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'review_event', 'event_id' => '3', 'decision' => 'active', 'remarks' => 'OK'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'update_user', 'user_id' => '2', 'role' => 'user', 'is_active' => '1', 'can_request_event' => '1'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_comment', 'comment_id' => '1'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_user', 'user_id' => '2'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'restore_backup', 'backup_json' => $backupResp['body']], $session, $this->now)['status']);
    }

    public function testErrorFlashBranchesAcrossUserAndAdminPostActions(): void
    {
        $session = ['user_id' => 2];
        $tok = Security::csrfToken($session);

        // Event comment add/edit/delete error branches
        $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'add_comment', 'body' => ''], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'edit_comment', 'comment_id' => '999', 'body' => 'x'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->router->dispatch('POST', '/event', ['id' => '1'], ['csrf_token' => $tok, 'action' => 'delete_comment', 'comment_id' => '999'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        // Withdraw error branch
        $this->router->dispatch('POST', '/my-requests', [], ['csrf_token' => $tok, 'action' => 'withdraw', 'event_id' => '999'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        // Admin error branches
        $session = ['user_id' => 1];
        $tok = Security::csrfToken($session);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'review_event', 'event_id' => '999', 'decision' => 'active'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'update_user', 'user_id' => '999', 'role' => 'user'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_user', 'user_id' => '1'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_comment', 'comment_id' => '999'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'restore_backup', 'backup_json' => 'invalid'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
    }
}
