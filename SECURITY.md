# Security Policy

## Supported Versions

| Version | Supported |
| :--- | :--- |
| 2.0.x | Yes |
| 1.0.x | No (upgrade to 2.0.0) |

## Security Controls in v2.0.0

- Parameterized PDO prepared statements across all queries (`ATTR_EMULATE_PREPARES => false`).
- Per-session CSRF token validation (`hash_equals`) on every state-changing POST route.
- Strict output escaping (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8).
- Strict HTTP headers (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Content-Security-Policy`).
- Password hashing via `password_hash(..., PASSWORD_DEFAULT)` and `HttpOnly` / `SameSite=Lax` session cookies.

## Reporting a Vulnerability

Please report security issues privately through GitHub Security Advisories on `VoxDroid/Event-Management-System`. Do not disclose unpatched vulnerabilities in public issues.
