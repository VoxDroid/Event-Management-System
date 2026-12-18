<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\AdminService;
use VoxDroid\EMS\CommentService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\EventService;

final class AdminServiceTest extends TestCase
{
    public function testStatsUsersToggleAndValidatedBackupRestore(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $admin = new AdminService($pdo);

        $stats = $admin->dashboardStats();
        $this->assertSame([
            'users_total' => 2,
            'users_active' => 2,
            'events_total' => 4,
            'events_pending' => 1,
            'events_active' => 1,
            'events_ongoing' => 1,
            'events_completed' => 1,
            'comments_total' => 1,
        ], $stats);

        $this->assertCount(2, $admin->listUsers());
        $this->assertCount(1, $admin->listAllComments());

        // updateUser validations
        $this->assertFalse($admin->updateUser(2, 1, 'super', true, true, false)['ok']);
        $this->assertFalse($admin->updateUser(1, 1, 'user', true, true, false)['ok']);
        $this->assertFalse($admin->updateUser(1, 1, 'admin', false, true, true)['ok']);
        $this->assertFalse($admin->updateUser(999, 1, 'user', true, true, false)['ok']);
        $this->assertTrue($admin->updateUser(2, 1, 'user', true, true, true)['ok']);

        // toggleUserActive preserves can_review_request without overwriting
        $this->assertFalse($admin->toggleUserActive(1, 1)['ok']);
        $this->assertFalse($admin->toggleUserActive(999, 1)['ok']);
        $this->assertTrue($admin->toggleUserActive(2, 1)['ok']);
        $row = $pdo->query('SELECT is_active, can_review_request FROM users WHERE id = 2')->fetch();
        $this->assertSame(0, (int) $row['is_active']);
        $this->assertSame(1, (int) $row['can_review_request']);
        $this->assertTrue($admin->toggleUserActive(2, 1)['ok']);

        // Add votes so backup/restore preserves event_votes & comment_votes
        (new EventService($pdo))->vote(1, 2, 'like');
        (new CommentService($pdo))->vote(1, 2, 'like');

        // Export omits reset_token & restores cleanly
        $backup = $admin->exportBackupJson('2026-12-18T09:00:00Z');
        $this->assertStringNotContainsString('reset_token', $backup);

        // Invalid backup payloads rejected before mutation
        $this->assertFalse($admin->restoreBackupJson('not-json')['ok']);
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [['id' => 1]], 'events' => [], 'comments' => []]]))['ok']);
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => [
            'users' => [['id' => 1, 'username' => 'a', 'email' => 'a@b.c', 'password_hash' => 'x', 'role' => 'root', 'created_at' => '2026-01-01']],
            'events' => [],
            'comments' => [],
        ]]))['ok']);
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => [
            'users' => [['id' => 1, 'username' => 'a', 'email' => 'a@b.c', 'password_hash' => 'x', 'role' => 'user', 'is_active' => 1, 'created_at' => '2026-01-01']],
            'events' => [],
            'comments' => [],
        ]]))['ok']);
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => [
            'users' => [['id' => 1, 'username' => 'a', 'email' => 'a@b.c', 'password_hash' => 'x', 'role' => 'admin', 'is_active' => 1, 'created_at' => '2026-01-01']],
            'events' => [['id' => 1, 'user_id' => 1, 'title' => 'x', 'description' => 'd', 'facility' => 'Fake', 'status' => 'active', 'event_start' => '2026-01-01 09:00:00', 'event_end' => '2026-01-01 10:00:00', 'created_at' => '2026-01-01']],
            'comments' => [],
        ]]))['ok']);

        // Rollback test on FK failure inside restore transaction
        $badFk = json_encode(['tables' => [
            'users' => [['id' => 1, 'username' => 'admin', 'email' => 'admin@ems.local', 'password_hash' => 'x', 'role' => 'admin', 'is_active' => 1, 'created_at' => '2026-01-01']],
            'events' => [['id' => 1, 'user_id' => 999, 'title' => 'x', 'description' => 'd', 'facility' => 'Main Auditorium', 'status' => 'active', 'event_start' => '2026-01-01 00:00:00', 'event_end' => '2026-01-01 01:00:00', 'created_at' => '2026-01-01']],
            'comments' => [],
        ]]);
        $this->assertFalse($admin->restoreBackupJson($badFk)['ok']);
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // Valid restore succeeds & preserves votes
        $restored = $admin->restoreBackupJson($backup);
        $this->assertTrue($restored['ok']);
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM event_votes')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM comment_votes')->fetchColumn());

        // Delete user validations + cascade
        $this->assertFalse($admin->deleteUser(1, 1)['ok']);
        $this->assertFalse($admin->deleteUser(999, 1)['ok']);
        $this->assertTrue($admin->deleteUser(2, 1)['ok']);
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM comments WHERE user_id = 2')->fetchColumn());
    }

    public function testRestoreBackupValidationBranches(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        $admin = new AdminService($pdo);
        $baseUser = ['id' => 1, 'username' => 'admin', 'email' => 'a@ems.local', 'password_hash' => 'h', 'role' => 'admin', 'is_active' => 1, 'created_at' => '2026-12-18 09:00:00'];
        $baseEvent = ['id' => 1, 'user_id' => 1, 'title' => 'T', 'description' => 'D', 'facility' => 'Main Auditorium', 'status' => 'active', 'event_start' => '2026-12-18 09:00:00', 'event_end' => '2026-12-18 10:00:00', 'created_at' => '2026-12-18 09:00:00'];

        // Non-array votes
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [], 'comments' => [], 'event_votes' => 'bad']]))['ok']);
        // Malformed user
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [['id' => 1]], 'events' => [], 'comments' => []]]))['ok']);
        // Invalid user role
        $badRole = $baseUser; $badRole['role'] = 'superuser';
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$badRole], 'events' => [], 'comments' => []]]))['ok']);
        // No active admin
        $inactiveAdmin = $baseUser; $inactiveAdmin['is_active'] = 0;
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$inactiveAdmin], 'events' => [], 'comments' => []]]))['ok']);
        // Malformed event
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [['id' => 1]], 'comments' => []]]))['ok']);
        // Invalid event status
        $badEv = $baseEvent; $badEv['status'] = 'bogus';
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [$badEv], 'comments' => []]]))['ok']);
        // Invalid event timestamps
        $badTs = $baseEvent; $badTs['event_end'] = '2026-12-18 08:00:00';
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [$badTs], 'comments' => []]]))['ok']);
        // Malformed comment
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [$baseEvent], 'comments' => [['id' => 1]]]]))['ok']);
        // Malformed event_vote
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [$baseEvent], 'comments' => [], 'event_votes' => [['id' => 1, 'user_id' => 1, 'event_id' => 1, 'vote_type' => 'invalid']]]]))['ok']);
        // Malformed comment_vote
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [$baseEvent], 'comments' => [], 'comment_votes' => [['id' => 1, 'user_id' => 1, 'comment_id' => 1, 'vote_type' => 'invalid']]]]))['ok']);
        // FK violation rollback catch preserves existing rows
        $beforeUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $badFkEvent = $baseEvent; $badFkEvent['user_id'] = 9999;
        $this->assertFalse($admin->restoreBackupJson(json_encode(['tables' => ['users' => [$baseUser], 'events' => [$badFkEvent], 'comments' => []]]))['ok']);
        $this->assertSame($beforeUsers, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    }
}
