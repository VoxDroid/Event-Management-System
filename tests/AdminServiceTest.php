<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\AdminService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class AdminServiceTest extends TestCase
{
    private PDO $pdo;
    private AdminService $admin;

    protected function setUp(): void
    {
        $this->pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($this->pdo);
        Database::seedDefaults($this->pdo, '2026-12-18 09:00:00');
        $this->admin = new AdminService($this->pdo);
    }

    public function testDashboardUsersAndBackupRestore(): void
    {
        $stats = $this->admin->dashboardStats();
        $this->assertSame(2, $stats['users_total']);
        $this->assertSame(4, $stats['events_total']);
        $this->assertCount(2, $this->admin->listUsers());
        $this->assertCount(1, $this->admin->listAllComments());

        // User management edge cases
        $this->assertFalse($this->admin->updateUser(2, 1, 'superhero', true, true, false)['ok']);
        $this->assertFalse($this->admin->updateUser(1, 1, 'user', true, true, false)['ok']);
        $this->assertFalse($this->admin->updateUser(999, 1, 'user', true, true, false)['ok']);
        $this->assertTrue($this->admin->updateUser(2, 1, 'user', false, true, false)['ok']);

        // Backup & restore
        $backup = $this->admin->exportBackupJson();
        $this->assertFalse($this->admin->restoreBackupJson('not-json')['ok']);

        // Delete user #2, then restore backup
        $this->assertFalse($this->admin->deleteUser(1, 1)['ok']);
        $this->assertFalse($this->admin->deleteUser(999, 1)['ok']);
        $this->assertTrue($this->admin->deleteUser(2, 1)['ok']);
        $this->assertSame(1, $this->admin->dashboardStats()['users_total']);

        $restored = $this->admin->restoreBackupJson($backup);
        $this->assertTrue($restored['ok']);
        $this->assertSame(2, $restored['restored']['users']);
        $this->assertSame(4, $restored['restored']['events']);
        $this->assertSame(1, $restored['restored']['comments']);
    }
}
