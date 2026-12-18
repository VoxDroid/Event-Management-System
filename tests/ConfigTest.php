<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;

final class ConfigTest extends TestCase
{
    public function testFromArrayDefaultsAndDrivers(): void
    {
        $sqlite = Config::fromArray([]);
        $this->assertSame('sqlite', $sqlite->dbDriver);
        $this->assertSame('sqlite:storage/ems.sqlite', $sqlite->dsn());
        $this->assertSame(3306, $sqlite->dbPort);

        $mysql = Config::fromArray([
            'DB_DRIVER' => 'mysql',
            'DB_HOST' => 'db.local',
            'DB_PORT' => '3307',
            'DB_NAME' => 'ems_prod',
            'DB_USER' => 'ems',
            'DB_PASS' => 'secret',
            'APP_URL' => 'https://ems.example.com/',
        ]);
        $this->assertSame('mysql:host=db.local;port=3307;dbname=ems_prod;charset=utf8mb4', $mysql->dsn());
        $this->assertSame('https://ems.example.com', $mysql->appUrl);

        $pgsql = Config::fromArray(['DB_DRIVER' => 'pgsql', 'DB_HOST' => 'pg.local', 'DB_NAME' => 'ems_pg']);
        $this->assertSame(5432, $pgsql->dbPort);
        $this->assertSame('pgsql:host=pg.local;port=5432;dbname=ems_pg', $pgsql->dsn());
    }

    public function testUnsupportedDriverThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Config::fromArray(['DB_DRIVER' => 'oracle']);
    }

    public function testParseEnvFile(): void
    {
        $this->assertSame([], Config::parseEnvFile('/tmp/does-not-exist-ems.env'));

        $tmp = sys_get_temp_dir() . '/ems_test_' . bin2hex(random_bytes(4)) . '.env';
        file_put_contents($tmp, "# comment\nINVALID_LINE\nAPP_NAME=\"Custom EMS\"\nDB_DRIVER='sqlite'\nDB_SQLITE_PATH=:memory:\n");
        $parsed = Config::parseEnvFile($tmp);
        unlink($tmp);

        $this->assertSame('Custom EMS', $parsed['APP_NAME']);
        $this->assertSame('sqlite', $parsed['DB_DRIVER']);
        $this->assertSame(':memory:', $parsed['DB_SQLITE_PATH']);
    }
}
