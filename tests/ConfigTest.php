<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Config;

final class ConfigTest extends TestCase
{
    public function testDefaultsAndDriverDsns(): void
    {
        $sqlite = Config::fromArray([], '/srv/app');
        $this->assertSame('sqlite', $sqlite->dbDriver);
        $this->assertSame('sqlite:/srv/app/storage/ems.sqlite', $sqlite->dsn());

        $mysql = Config::fromArray([
            'DB_DRIVER' => '  MYSQL  ',
            'APP_ENV' => 'production',
            'DB_HOST' => 'db.internal',
            'DB_PORT' => '3307',
            'DB_NAME' => 'ems_db',
            'DB_USER' => 'ems_app',
            'DB_PASS' => 'StrongSecret99',
        ]);
        $this->assertSame('mysql:host=db.internal;port=3307;dbname=ems_db;charset=utf8mb4', $mysql->dsn());

        $pgsql = Config::fromArray(['DB_DRIVER' => 'pgsql', 'DB_PORT' => '']);
        $this->assertSame(5432, $pgsql->dbPort);
        $this->assertSame('pgsql:host=127.0.0.1;port=5432;dbname=event_management_system', $pgsql->dsn());
    }

    public function testValidationRejectsUnsafeConfig(): void
    {
        $cases = [
            ['DB_DRIVER' => 'oracle'],
            ['APP_ENV' => 'invalid_env'],
            ['APP_URL' => 'ftp://example.com'],
            ['APP_TIMEZONE' => 'Mars/Olympus'],
            ['APP_SESSION_NAME' => '123456'],
            ['DB_PORT' => 'abc'],
            ['DB_PORT' => '99999'],
            ['DB_HOST' => '127.0.0.1;sslmode=disable'],
            ['DB_NAME' => 'ems;DROP TABLE users'],
            ['DB_DRIVER' => 'mysql', 'APP_ENV' => 'production', 'DB_USER' => 'root', 'DB_PASS' => 'secret'],
            ['DB_DRIVER' => 'pgsql', 'APP_ENV' => 'production', 'DB_USER' => 'ems_app', 'DB_PASS' => ''],
            ['DB_SQLITE_PATH' => ''],
            ['DB_SQLITE_PATH' => 'file:evil.sqlite'],
            ['DB_SQLITE_PATH' => '../../etc/passwd'],
            ['DB_SQLITE_PATH' => 'public/ems.sqlite'],
        ];

        foreach ($cases as $env) {
            $threw = false;
            try {
                Config::fromArray($env);
            } catch (InvalidArgumentException) {
                $threw = true;
            }
            $this->assertTrue($threw, 'Expected InvalidArgumentException for ' . json_encode($env));
        }
    }

    public function testParseEnvFileEdgeCases(): void
    {
        $this->assertSame([], Config::parseEnvFile('/nonexistent/path/.env'));

        $tmp = sys_get_temp_dir() . '/ems_test_' . bin2hex(random_bytes(4)) . '.env';
        try {
            file_put_contents(
                $tmp,
                "\xEF\xBB\xBF# comment\n"
                . "export APP_ENV=staging # inline comment\n"
                . "APP_NAME=\"EMS \\\"Pro\\\"\"\n"
                . "DB_PASS='a=b=c'\n"
                . "SINGLE_QUOTE=\"\n"
                . "123BAD=skip\n"
                . "NOEQUALS\n"
            );
            $parsed = Config::parseEnvFile($tmp);
            $this->assertSame('staging', $parsed['APP_ENV']);
            $this->assertSame('EMS "Pro"', $parsed['APP_NAME']);
            $this->assertSame('a=b=c', $parsed['DB_PASS']);
            $this->assertSame('"', $parsed['SINGLE_QUOTE']);
            $this->assertArrayNotHasKey('123BAD', $parsed);
        } finally {
            @unlink($tmp);
        }
    }
}
