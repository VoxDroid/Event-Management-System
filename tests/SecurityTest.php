<?php

declare(strict_types=1);

namespace VoxDroid\EMS\Tests;

use PHPUnit\Framework\TestCase;
use VoxDroid\EMS\Security;

final class SecurityTest extends TestCase
{
    public function testEscapeAndCleanText(): void
    {
        $this->assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', Security::escape('<script>alert("x")</script>'));
        $this->assertSame('Hello World', Security::cleanText("  Hello\x00 World  ", 50));
        $this->assertSame('abcde', Security::cleanText('abcdefghij', 5));
    }

    public function testPasswordAndStrength(): void
    {
        $this->assertNotNull(Security::validatePasswordStrength('short1'));
        $this->assertNotNull(Security::validatePasswordStrength('onlyletters'));
        $this->assertNull(Security::validatePasswordStrength('StrongPass123'));

        $hash = Security::hashPassword('StrongPass123');
        $this->assertTrue(Security::verifyPassword('StrongPass123', $hash));
        $this->assertFalse(Security::verifyPassword('WrongPass123', $hash));
    }

    public function testCsrfAndHeaders(): void
    {
        $session = [];
        $tok = Security::csrfToken($session);
        $this->assertSame($tok, Security::csrfToken($session));
        $this->assertTrue(Security::verifyCsrf($session, $tok));
        $this->assertFalse(Security::verifyCsrf($session, 'bad'));
        $this->assertFalse(Security::verifyCsrf($session, null));
        $this->assertFalse(Security::verifyCsrf([], $tok));

        $headers = Security::headers();
        $this->assertSame('DENY', $headers['X-Frame-Options']);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
    }
}
