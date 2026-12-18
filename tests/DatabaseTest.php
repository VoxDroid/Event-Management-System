<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class DatabaseTest extends TestCase
{
    public function testPrimaryKeyDefinitionsForAllDrivers(): void
    {
        $this->assertSame('SERIAL PRIMARY KEY', Database::primaryKeyDefinition('pgsql'));
        $this->assertSame('INT AUTO_INCREMENT PRIMARY KEY', Database::primaryKeyDefinition('mysql'));
        $this->assertSame('INTEGER PRIMARY KEY AUTOINCREMENT', Database::primaryKeyDefinition('sqlite'));
    }

    public function testConnectCreatesDirectoryAndMigratesAndSeedsIdempotently(): void
    {
        $dir = sys_get_temp_dir() . '/ems_db_test_' . bin2hex(random_bytes(4));
        $dbPath = $dir . '/nested/test.sqlite';
        $cfg = Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => $dbPath]);

        $pdo = Database::connect($cfg);
        Database::migrate($pdo);
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');
        Database::seedDefaults($pdo, '2026-12-18 09:00:00');

        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame(4, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn());

        unset($pdo);
        @unlink($dbPath);
        @rmdir($dir . '/nested');
        @rmdir($dir);
    }
}
