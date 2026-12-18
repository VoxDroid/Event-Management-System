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

    public function testPasswordStrengthAndHashBoundaries(): void
    {
        $this->assertNotNull(Security::validatePasswordStrength('Abcdef1')); // 7 chars fails
        $this->assertNull(Security::validatePasswordStrength('Abcdef12')); // 8 chars passes
        $this->assertNull(Security::validatePasswordStrength(str_repeat('a1', 36))); // 72 bytes passes
        $this->assertNotNull(Security::validatePasswordStrength(str_repeat('a1', 36) . 'x')); // 73 bytes > 72 fails
        $this->assertNotNull(Security::validatePasswordStrength('onlyletters'));
        $this->assertNotNull(Security::validatePasswordStrength('12345678'));
        $this->assertNull(Security::validatePasswordStrength('StrongPass123'));

        $hash = Security::hashPassword('StrongPass123');
        $this->assertTrue(Security::verifyPassword('StrongPass123', $hash));
        $this->assertFalse(Security::verifyPassword('WrongPass123', $hash));
        $this->assertSame(64, strlen(Security::hashToken('sample-token')));
    }

    public function testCsrfAndSecurityHeaders(): void
    {
        $session = ['csrf_token' => 'short'];
        $tok = Security::csrfToken($session);
        $this->assertGreaterThanOrEqual(64, strlen($tok));
        $this->assertSame($tok, Security::csrfToken($session));
        $this->assertTrue(Security::verifyCsrf($session, $tok));
        $this->assertFalse(Security::verifyCsrf($session, 'bad'));
        $this->assertFalse(Security::verifyCsrf($session, ''));
        $this->assertFalse(Security::verifyCsrf($session, null));
        $this->assertFalse(Security::verifyCsrf([], $tok));

        $headers = Security::headers();
        $this->assertSame('DENY', $headers['X-Frame-Options']);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
        $this->assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy']);
        $this->assertSame('no-store, private', $headers['Cache-Control']);
        $this->assertSame('same-origin', $headers['Cross-Origin-Opener-Policy']);
        $this->assertStringContainsString("object-src 'none'", $headers['Content-Security-Policy']);
        $this->assertStringNotContainsString('data:', $headers['Content-Security-Policy']);
    }
}
