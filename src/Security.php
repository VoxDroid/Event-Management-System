<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

final class Security
{
    public const MAX_PASSWORD_BYTES = 72;

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function cleanText(string $value, int $maxLength = 2000): string
    {
        $normalized = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $trimmed = trim($normalized);
        if (mb_strlen($trimmed, 'UTF-8') > $maxLength) {
            return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
        }
        return $trimmed;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function validatePasswordStrength(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            return 'Password must not exceed 72 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Password must include both letters and numbers.';
        }
        return null;
    }

    /**
     * @param array<string, mixed> $session
     */
    public static function csrfToken(array &$session): string
    {
        if (!isset($session['csrf_token']) || !is_string($session['csrf_token']) || strlen($session['csrf_token']) < 32) {
            $session['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $session['csrf_token'];
    }

    /**
     * @param array<string, mixed> $session
     */
    public static function verifyCsrf(array $session, ?string $token): bool
    {
        if (!isset($session['csrf_token']) || !is_string($session['csrf_token']) || $token === null || $token === '') {
            return false;
        }
        return hash_equals($session['csrf_token'], $token);
    }

    /**
     * @return array<string, string>
     */
    public static function headers(): array
    {
        return [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; font-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        ];
    }
}
