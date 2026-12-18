<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\AuthService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class AuthServiceTest extends TestCase
{
    private PDO $pdo;
    private AuthService $auth;

    protected function setUp(): void
    {
        $this->pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($this->pdo);
        Database::seedDefaults($this->pdo, '2026-12-18 09:00:00');
        $this->auth = new AuthService($this->pdo);
    }

    public function testRegisterValidationsAndSuccess(): void
    {
        $this->assertFalse($this->auth->register('a', 'ok@ems.local', 'Pass1234', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->auth->register('valid_user', 'not-an-email', 'Pass1234', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->auth->register('valid_user', 'ok@ems.local', 'weak', '2026-12-18 09:00:00')['ok']);
        $this->assertFalse($this->auth->register('admin', 'other@ems.local', 'Pass1234', '2026-12-18 09:00:00')['ok']);

        $res = $this->auth->register('kai_dev', 'kai@ems.local', 'Secure99', '2026-12-18 09:00:00');
        $this->assertTrue($res['ok']);
        $this->assertNotNull($this->auth->findById((int) $res['user_id']));
        $this->assertNull($this->auth->findById(9999));
    }

    public function testLoginAndSuspension(): void
    {
        $this->assertFalse($this->auth->login('', '')['ok']);
        $this->assertFalse($this->auth->login('admin', 'wrong')['ok']);

        $ok = $this->auth->login('admin@ems.local', 'AdminPass!2026');
        $this->assertTrue($ok['ok']);

        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE username = 'elena'");
        $susp = $this->auth->login('elena', 'Organizer!2026');
        $this->assertFalse($susp['ok']);
        $this->assertTrue($susp['suspended'] ?? false);
    }

    public function testResetPasswordLifecycleAndProfileUpdate(): void
    {
        $this->assertFalse($this->auth->createResetToken('nobody@ems.local', '2026-12-18 09:00:00')['ok']);
        $tokRes = $this->auth->createResetToken('elena@ems.local', '2026-12-18 09:00:00');
        $this->assertTrue($tokRes['ok']);

        $this->assertFalse($this->auth->resetPassword($tokRes['token'], 'bad', '2026-12-18 09:10:00')['ok']);
        $this->assertFalse($this->auth->resetPassword('wrong-token', 'NewPass123', '2026-12-18 09:10:00')['ok']);
        $this->assertFalse($this->auth->resetPassword($tokRes['token'], 'NewPass123', '2026-12-18 11:00:00')['ok']);
        $this->assertTrue($this->auth->resetPassword($tokRes['token'], 'NewPass123', '2026-12-18 09:30:00')['ok']);
        $this->assertTrue($this->auth->login('elena', 'NewPass123')['ok']);

        // Profile updates
        $this->assertFalse($this->auth->updateProfile(2, 'bad-email', null)['ok']);
        $this->assertFalse($this->auth->updateProfile(2, 'admin@ems.local', null)['ok']);
        $this->assertFalse($this->auth->updateProfile(2, 'elena2@ems.local', 'weak')['ok']);
        $this->assertTrue($this->auth->updateProfile(2, 'elena2@ems.local', null)['ok']);
        $this->assertTrue($this->auth->updateProfile(2, 'elena3@ems.local', 'UpdatedPass9')['ok']);
        $this->assertTrue($this->auth->login('elena3@ems.local', 'UpdatedPass9')['ok']);
    }
}
