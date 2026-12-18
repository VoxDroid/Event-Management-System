<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class AuthService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{ok: bool, error?: string, user_id?: int}
     */
    public function register(string $username, string $email, string $password, string $now): array
    {
        $username = Security::cleanText($username, 50);
        $email = strtolower(Security::cleanText($email, 120));

        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            return ['ok' => false, 'error' => 'Username must be 3-50 characters (letters, numbers, _, ., -).'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }
        $pwErr = Security::validatePasswordStrength($password);
        if ($pwErr !== null) {
            return ['ok' => false, 'error' => $pwErr];
        }

        $check = $this->pdo->prepare('SELECT id FROM users WHERE username = :u OR email = :e LIMIT 1');
        $check->execute([':u' => $username, ':e' => $email]);
        if ($check->fetch()) {
            return ['ok' => false, 'error' => 'Username or email is already registered.'];
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO users (username, email, password_hash, role, can_request_event, can_review_request, can_delete_user, is_active, created_at)
            VALUES (:u, :e, :p, :r, 1, 0, 0, 1, :c)
        ');
        $stmt->execute([
            ':u' => $username,
            ':e' => $email,
            ':p' => Security::hashPassword($password),
            ':r' => 'user',
            ':c' => $now,
        ]);

        return ['ok' => true, 'user_id' => (int) $this->pdo->lastInsertId()];
    }

    /**
     * @return array{ok: bool, error?: string, suspended?: bool, user?: array<string, mixed>}
     */
    public function login(string $identifier, string $password): array
    {
        $identifier = Security::cleanText($identifier, 120);
        if ($identifier === '' || $password === '') {
            return ['ok' => false, 'error' => 'Username/email and password are required.'];
        }

        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = :id OR email = :email LIMIT 1');
        $stmt->execute([':id' => $identifier, ':email' => strtolower($identifier)]);
        $user = $stmt->fetch();

        if (!$user || !Security::verifyPassword($password, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'Invalid credentials.'];
        }

        if ((int) $user['is_active'] !== 1) {
            return ['ok' => false, 'suspended' => true, 'error' => 'This account is currently suspended.'];
        }

        return ['ok' => true, 'user' => $user];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array{ok: bool, error?: string, token?: string}
     */
    public function createResetToken(string $email, string $now): array
    {
        $email = strtolower(Security::cleanText($email, 120));
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :e LIMIT 1');
        $stmt->execute([':e' => $email]);
        $user = $stmt->fetch();
        if (!$user) {
            return ['ok' => false, 'error' => 'No account found with that email address.'];
        }

        $token = bin2hex(random_bytes(24));
        $expires = date('Y-m-d H:i:s', strtotime($now) + 3600);
        $this->pdo->prepare('UPDATE users SET reset_token = :t, reset_expires_at = :ex WHERE id = :id')
            ->execute([':t' => $token, ':ex' => $expires, ':id' => (int) $user['id']]);

        return ['ok' => true, 'token' => $token];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function resetPassword(string $token, string $newPassword, string $now): array
    {
        $token = trim($token);
        $pwErr = Security::validatePasswordStrength($newPassword);
        if ($pwErr !== null) {
            return ['ok' => false, 'error' => $pwErr];
        }

        $stmt = $this->pdo->prepare('SELECT id, reset_expires_at FROM users WHERE reset_token = :t LIMIT 1');
        $stmt->execute([':t' => $token]);
        $user = $stmt->fetch();
        if (!$user || (string) $user['reset_expires_at'] < $now) {
            return ['ok' => false, 'error' => 'Reset token is invalid or has expired.'];
        }

        $this->pdo->prepare('UPDATE users SET password_hash = :p, reset_token = NULL, reset_expires_at = NULL WHERE id = :id')
            ->execute([
                ':p' => Security::hashPassword($newPassword),
                ':id' => (int) $user['id'],
            ]);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function updateProfile(int $userId, string $email, ?string $newPassword): array
    {
        $email = strtolower(Security::cleanText($email, 120));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }

        $dup = $this->pdo->prepare('SELECT id FROM users WHERE email = :e AND id != :id LIMIT 1');
        $dup->execute([':e' => $email, ':id' => $userId]);
        if ($dup->fetch()) {
            return ['ok' => false, 'error' => 'Email is already in use by another account.'];
        }

        if ($newPassword !== null && $newPassword !== '') {
            $pwErr = Security::validatePasswordStrength($newPassword);
            if ($pwErr !== null) {
                return ['ok' => false, 'error' => $pwErr];
            }
            $this->pdo->prepare('UPDATE users SET email = :e, password_hash = :p WHERE id = :id')
                ->execute([':e' => $email, ':p' => Security::hashPassword($newPassword), ':id' => $userId]);
            return ['ok' => true];
        }

        $this->pdo->prepare('UPDATE users SET email = :e WHERE id = :id')
            ->execute([':e' => $email, ':id' => $userId]);
        return ['ok' => true];
    }
}
