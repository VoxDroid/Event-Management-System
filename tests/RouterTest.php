<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\AuthService;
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

    public function testPublicRoutesApisAndHttpEdgeCases(): void
    {
        $session = [];

        // Malformed path with null byte -> 400
        $badPath = $this->router->dispatch('GET', "/bad\0path", [], [], $session, $this->now);
        $this->assertSame(400, $badPath['status']);

        // Array query params must not cause warnings or crashes
        $arrQuery = $this->router->dispatch('GET', '/', ['q' => ['nested'], 'status' => ['bad'], 'facility' => ['x']], [], $session, $this->now);
        $this->assertSame(200, $arrQuery['status']);

        $r = $this->router->dispatch('GET', '/index.php', ['q' => 'Symposium', 'status' => 'ongoing', 'facility' => 'Main Auditorium'], [], $session, $this->now);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('Annual Systems Architecture Symposium', $r['body']);

        $cal = $this->router->dispatch('GET', '/calendar', ['year' => '2026', 'month' => '12'], [], $session, $this->now);
        $this->assertSame(200, $cal['status']);

        $calArr = $this->router->dispatch('GET', '/calendar', ['year' => ['2026'], 'month' => 'not-an-int'], [], $session, $this->now);
        $this->assertSame(200, $calArr['status']);

        $ics = $this->router->dispatch('GET', '/calendar.ics', [], [], $session, $this->now);
        $this->assertSame(200, $ics['status']);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics['body']);
        $this->assertStringContainsString('DTSTAMP:20261218T090000Z', $ics['body']);

        // /api/health GET ok, POST 403 without CSRF, POST with CSRF -> 405 Method Not Allowed
        $health = $this->router->dispatch('GET', '/api/health', [], [], $session, $this->now);
        $this->assertSame(200, $health['status']);
        $healthJson = json_decode($health['body'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('ok', $healthJson['status']);
        $this->assertArrayNotHasKey('time', $healthJson);

        $badApiPath = $this->router->dispatch('GET', "/api/bad\0path", [], [], $session, $this->now);
        $this->assertSame(400, $badApiPath['status']);
        $this->assertSame('application/json; charset=utf-8', $badApiPath['headers']['Content-Type']);

        $apiNotFound = $this->router->dispatch('GET', '/api/unknown', [], [], $session, $this->now);
        $this->assertSame(404, $apiNotFound['status']);
        $this->assertSame('application/json; charset=utf-8', $apiNotFound['headers']['Content-Type']);

        $apiPostUnauth = $this->router->dispatch('POST', '/api/health', [], [], $session, $this->now);
        $this->assertSame(405, $apiPostUnauth['status']);
        $this->assertSame('GET, HEAD', $apiPostUnauth['headers']['Allow']);
        $this->assertSame('application/json; charset=utf-8', $apiPostUnauth['headers']['Content-Type']);

        $tok = Security::csrfToken($session);
        $apiMethodFail = $this->router->dispatch('POST', '/api/health', [], ['csrf_token' => $tok], $session, $this->now);
        $this->assertSame(405, $apiMethodFail['status']);
        $this->assertSame('GET, HEAD', $apiMethodFail['headers']['Allow']);
        $this->assertSame('application/json; charset=utf-8', $apiMethodFail['headers']['Content-Type']);

        $conflictMethodFail = $this->router->dispatch('POST', '/api/conflict', [], ['csrf_token' => $tok], $session, $this->now);
        $this->assertSame(405, $conflictMethodFail['status']);
        $this->assertSame('GET, HEAD', $conflictMethodFail['headers']['Allow']);

        $badConf = $this->router->dispatch('GET', '/api/conflict', ['facility' => 'Unknown', 'start' => 'bad', 'end' => 'bad'], [], $session, $this->now);
        $this->assertSame(400, $badConf['status']);

        $okConf = $this->router->dispatch('GET', '/api/conflict', [
            'facility' => 'Main Auditorium',
            'start' => '2026-12-18 09:00:00',
            'end' => '2026-12-18 10:00:00',
        ], [], $session, $this->now);
        $this->assertSame(200, $okConf['status']);
        $this->assertStringContainsString('"conflict":true', $okConf['body']);

        // GET /logout -> 405 Method Not Allowed (text/plain)
        $logoutGet = $this->router->dispatch('GET', '/logout', [], [], $session, $this->now);
        $this->assertSame(405, $logoutGet['status']);
        $this->assertSame('POST', $logoutGet['headers']['Allow']);

        $notFound = $this->router->dispatch('GET', '/does-not-exist', [], [], $session, $this->now);
        $this->assertSame(404, $notFound['status']);
    }

    public function testAuthFlowsCsrfRotationAndSuspensionGuards(): void
    {
        $session = [];
        // CSRF reject on HTML route
        $csrfFail = $this->router->dispatch('POST', '/login', [], ['identifier' => 'admin', 'password' => 'AdminPass!2026'], $session, $this->now);
        $this->assertSame(403, $csrfFail['status']);

        $tok = Security::csrfToken($session);

        // GET auth forms
        $this->assertSame(200, $this->router->dispatch('GET', '/login', [], [], $session, $this->now)['status']);
        $this->assertSame(200, $this->router->dispatch('GET', '/register', [], [], $session, $this->now)['status']);
        $this->assertSame(200, $this->router->dispatch('GET', '/recover', [], [], $session, $this->now)['status']);

        // Failed login + success login (rotates CSRF token and sets regenerate_session)
        $this->assertSame(401, $this->router->dispatch('POST', '/login', [], ['csrf_token' => $tok, 'identifier' => 'admin', 'password' => 'bad'], $session, $this->now)['status']);
        $loginOk = $this->router->dispatch('POST', '/login', [], ['csrf_token' => $tok, 'identifier' => 'admin', 'password' => 'AdminPass!2026'], $session, $this->now);
        $this->assertSame(302, $loginOk['status']);
        $this->assertTrue($loginOk['regenerate_session'] ?? false);
        $newTok = Security::csrfToken($session);
        $this->assertNotSame($tok, $newTok);

        // Logout with rotated CSRF token destroys session
        $logoutRes = $this->router->dispatch('POST', '/logout', [], ['csrf_token' => $newTok], $session, $this->now);
        $this->assertSame(302, $logoutRes['status']);
        $this->assertTrue($logoutRes['destroy_session'] ?? false);
        $this->assertSame([], $session);

        // Register fail + success (rotates CSRF token)
        $tok = Security::csrfToken($session);
        $this->assertSame(422, $this->router->dispatch('POST', '/register', [], ['csrf_token' => $tok, 'username' => 'x', 'email' => 'bad', 'password' => '1'], $session, $this->now)['status']);
        $regOk = $this->router->dispatch('POST', '/register', [], ['csrf_token' => $tok, 'username' => 'mira', 'email' => 'mira@ems.local', 'password' => 'MiraPass99'], $session, $this->now);
        $this->assertSame(302, $regOk['status']);
        $this->assertTrue($regOk['regenerate_session'] ?? false);
        $tok = Security::csrfToken($session);

        // Recover returns uniform 200 for unknown and known email, never leaking token in body
        $recUnknown = $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'email' => 'none@ems.local'], $session, $this->now);
        $this->assertSame(200, $recUnknown['status']);
        $this->assertStringContainsString('recovery instructions have been issued', $recUnknown['body']);

        $recOk = $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'email' => 'mira@ems.local'], $session, $this->now);
        $this->assertSame(200, $recOk['status']);
        $this->assertStringNotContainsString('Recovery token issued:', $recOk['body']);

        // Issue out-of-band token via AuthService to test reset form fail + success
        $auth = new AuthService($this->pdo);
        $issued = $auth->createResetToken('mira@ems.local', $this->now);
        $this->assertTrue($issued['ok']);
        $this->assertSame(422, $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'reset_token' => 'bad', 'new_password' => 'NewPass123'], $session, $this->now)['status']);
        $resetOk = $this->router->dispatch('POST', '/recover', [], ['csrf_token' => $tok, 'reset_token' => $issued['token'], 'new_password' => 'NewPass123'], $session, $this->now);
        $this->assertSame(302, $resetOk['status']);
        $this->assertSame('/login', $resetOk['headers']['Location']);
        $this->assertTrue($resetOk['regenerate_session'] ?? false);

        // Stale deleted user session resets cleanly
        $session = ['user_id' => 9999];
        $this->assertSame(200, $this->router->dispatch('GET', '/', [], [], $session, $this->now)['status']);
        $this->assertArrayNotHasKey('user_id', $session);

        // Suspended user blocked on HTML (403 + destroy_session) and JSON API (403 + destroy_session)
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE id = 2");
        $session = ['user_id' => 2];
        $suspHtml = $this->router->dispatch('GET', '/', [], [], $session, $this->now);
        $this->assertSame(403, $suspHtml['status']);
        $this->assertTrue($suspHtml['destroy_session'] ?? false);
        $this->assertArrayNotHasKey('user_id', $session);

        $session = ['user_id' => 2];
        $suspApi = $this->router->dispatch('GET', '/api/health', [], [], $session, $this->now);
        $this->assertSame(403, $suspApi['status']);
        $this->assertTrue($suspApi['destroy_session'] ?? false);
        $this->assertSame('application/json; charset=utf-8', $suspApi['headers']['Content-Type']);
    }

    public function testEventDetailUserRequestsProfileAndAdminRoutes(): void
    {
        $session = [];
        // Unauth redirects / guards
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
        $this->assertSame(302, $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'vote_event', 'vote_type' => 'like'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'add_comment', 'body' => 'Hello EMS'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'edit_comment', 'comment_id' => '2', 'body' => 'Edited EMS'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'vote_comment', 'comment_id' => '2', 'vote_type' => 'like'], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'delete_comment', 'comment_id' => '2'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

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
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(200, $this->router->dispatch('GET', '/my-requests', [], [], $session, $this->now)['status']);
        $this->assertSame(302, $this->router->dispatch('POST', '/my-requests', [], ['csrf_token' => $tok, 'action' => 'withdraw', 'event_id' => '5'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        // Permission check for can_request_event = 0
        $this->pdo->exec("UPDATE users SET can_request_event = 0 WHERE id = 2");
        $this->assertSame(403, $this->router->dispatch('GET', '/request', [], [], $session, $this->now)['status']);

        // Profile GET + POST fail (missing/wrong current_password) + POST ok
        $this->assertSame(200, $this->router->dispatch('GET', '/profile', [], [], $session, $this->now)['status']);
        $this->assertSame(422, $this->router->dispatch('POST', '/profile', [], ['csrf_token' => $tok, 'email' => 'bad', 'current_password' => 'wrong'], $session, $this->now)['status']);
        $profOk = $this->router->dispatch('POST', '/profile', [], [
            'csrf_token' => $tok,
            'email' => 'elena_new@ems.local',
            'current_password' => 'Organizer!2026',
            'new_password' => 'ElenaPass!2027',
        ], $session, $this->now);
        $this->assertSame(302, $profOk['status']);
        $this->assertTrue($profOk['regenerate_session'] ?? false);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        // Admin console GET tabs + POST export_backup + POST actions
        $session = ['user_id' => 1];
        $tok = Security::csrfToken($session);
        foreach (['events', 'users', 'comments', 'database'] as $tab) {
            $this->assertSame(200, $this->router->dispatch('GET', '/admin', ['tab' => $tab], [], $session, $this->now)['status']);
        }
        $backupResp = $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'export_backup'], $session, $this->now);
        $this->assertSame(200, $backupResp['status']);
        $this->assertSame('application/json; charset=utf-8', $backupResp['headers']['Content-Type']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'review_event', 'event_id' => '3', 'decision' => 'active', 'remarks' => 'OK'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'toggle_user_active', 'user_id' => '2'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'update_user', 'user_id' => '2', 'role' => 'user', 'is_active' => '1', 'can_request_event' => '1'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_comment', 'comment_id' => '1'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_user', 'user_id' => '2'], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
        unset($session['flash']);

        $this->assertSame(302, $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'restore_backup', 'backup_json' => $backupResp['body']], $session, $this->now)['status']);
        $this->assertSame('success', $session['flash']['type']);
    }

    public function testErrorFlashBranchesAndGranularAdminPermissions(): void
    {
        $session = ['user_id' => 2];
        $tok = Security::csrfToken($session);

        // Event comment add/edit/delete error branches (reset flash before each assertion)
        unset($session['flash']);
        $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'add_comment', 'body' => ''], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'edit_comment', 'comment_id' => '999', 'body' => 'x'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/event', [], ['csrf_token' => $tok, 'event_id' => '1', 'action' => 'delete_comment', 'comment_id' => '999'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        // Withdraw error branch
        unset($session['flash']);
        $this->router->dispatch('POST', '/my-requests', [], ['csrf_token' => $tok, 'action' => 'withdraw', 'event_id' => '999'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        // Admin error branches
        $session = ['user_id' => 1];
        $tok = Security::csrfToken($session);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'review_event', 'event_id' => '999', 'decision' => 'active'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'toggle_user_active', 'user_id' => '1'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'update_user', 'user_id' => '999', 'role' => 'user'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_user', 'user_id' => '1'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_comment', 'comment_id' => '999'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'restore_backup', 'backup_json' => 'invalid'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);

        // Granular admin permission guards (can_review_request = 0, can_delete_user = 0)
        $this->pdo->exec("UPDATE users SET can_review_request = 0, can_delete_user = 0 WHERE id = 1");
        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'review_event', 'event_id' => '3', 'decision' => 'active'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->assertStringContainsString('permission to review', $session['flash']['text']);

        unset($session['flash']);
        $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'delete_user', 'user_id' => '2'], $session, $this->now);
        $this->assertSame('error', $session['flash']['type']);
        $this->assertStringContainsString('permission to delete', $session['flash']['text']);

        unset($session['flash']);
        $expDenied = $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'export_backup'], $session, $this->now);
        $this->assertSame(302, $expDenied['status']);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $resDenied = $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'restore_backup', 'backup_json' => '{}'], $session, $this->now);
        $this->assertSame(302, $resDenied['status']);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $togDenied = $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'toggle_user_active', 'user_id' => '2'], $session, $this->now);
        $this->assertSame(302, $togDenied['status']);
        $this->assertSame('error', $session['flash']['type']);

        unset($session['flash']);
        $updDenied = $this->router->dispatch('POST', '/admin', [], ['csrf_token' => $tok, 'action' => 'update_user', 'user_id' => '2', 'role' => 'admin', 'is_active' => '1'], $session, $this->now);
        $this->assertSame(302, $updDenied['status']);
        $this->assertSame('error', $session['flash']['type']);

        // Bare /api returns JSON 404
        $bareApi = $this->router->dispatch('GET', '/api', [], [], $session, $this->now);
        $this->assertSame(404, $bareApi['status']);
        $this->assertSame('application/json; charset=utf-8', $bareApi['headers']['Content-Type']);
    }
}
