<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PDOException;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;

final class DatabaseTest extends TestCase
{
    public function testPrimaryKeyDefinitions(): void
    {
        $this->assertSame('SERIAL PRIMARY KEY', Database::primaryKeyDefinition('pgsql'));
        $this->assertSame('INT AUTO_INCREMENT PRIMARY KEY', Database::primaryKeyDefinition('mysql'));
        $this->assertSame('INTEGER PRIMARY KEY AUTOINCREMENT', Database::primaryKeyDefinition('sqlite'));
    }

    public function testFileBackedSqliteWalForeignKeysAndIdempotentSeed(): void
    {
        $dir = sys_get_temp_dir() . '/ems_db_test_' . bin2hex(random_bytes(4));
        $dbFile = $dir . '/ems.sqlite';
        try {
            $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => $dbFile]));
            Database::migrate($pdo);
            Database::migrate($pdo); // idempotent
            Database::seedDefaults($pdo, '2026-12-18 09:00:00');
            Database::seedDefaults($pdo, '2026-12-18 09:00:00'); // idempotent

            $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
            $this->assertSame(4, (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
            $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn());
            $this->assertSame(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn());

            $fkEnforced = false;
            try {
                $pdo->exec("INSERT INTO comments (event_id, user_id, body, created_at) VALUES (9999, 9999, 'orphan', '2026-12-18 09:00:00')");
            } catch (PDOException) {
                $fkEnforced = true;
            }
            $this->assertTrue($fkEnforced);
        } finally {
            foreach ([$dbFile, $dbFile . '-wal', $dbFile . '-shm'] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
    }

    public function testTransactionRollbackAndDriverHelpers(): void
    {
        $pdo = Database::connect(Config::fromArray(['DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']));
        Database::migrate($pdo);

        $mysqlIdx = Database::indexStatements('mysql');
        $this->assertCount(6, $mysqlIdx);
        $this->assertStringNotContainsString('IF NOT EXISTS', $mysqlIdx[0]);
        $this->assertTrue(Database::pdoOptions('mysql')[\PDO::MYSQL_ATTR_FOUND_ROWS]);
        $this->assertStringStartsWith('mysql:', Database::buildDsn(Config::fromArray(['DB_DRIVER' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_NAME' => 'ems'])));
        $this->assertStringStartsWith('pgsql:', Database::buildDsn(Config::fromArray(['DB_DRIVER' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '5432', 'DB_NAME' => 'ems'])));

        $pgsqlSeq = Database::pgsqlSequenceResetStatements();
        $this->assertCount(5, $pgsqlSeq);
        $this->assertStringContainsString('pg_get_serial_sequence', $pgsqlSeq[0]);

        // Verify transaction rolls back actual DB writes on exception
        $beforeCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $threw = false;
        try {
            Database::transaction($pdo, static function () use ($pdo): void {
                $pdo->exec("INSERT INTO users (username, email, password_hash, role, created_at) VALUES ('rb_user', 'rb@ems.local', 'h', 'user', '2026-12-18 09:00:00')");
                throw new \RuntimeException('simulated failure');
            });
        } catch (\RuntimeException) {
            $threw = true;
        }
        $this->assertTrue($threw);
        $this->assertFalse($pdo->inTransaction());
        $this->assertSame($beforeCount, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // Verify idempotent MySQL duplicate-index (1061) handling and rethrow on other SQL errors
        $dupPdo = new class('sqlite::memory:') extends \PDO {
            public function exec(string $statement): int|false
            {
                $e = new \PDOException('SQLSTATE[42000]: Syntax error or access violation: 1061 Duplicate key name');
                $e->errorInfo = ['42000', 1061, 'Duplicate key name'];
                throw $e;
            }
        };
        Database::applyIndexStatements($dupPdo, 'mysql', ['CREATE INDEX idx_dup ON events (status)']);

        $otherFailed = false;
        try {
            Database::applyIndexStatements($dupPdo, 'sqlite', ['CREATE INDEX idx_dup ON events (status)']);
        } catch (\PDOException) {
            $otherFailed = true;
        }
        $this->assertTrue($otherFailed);
    }
}
