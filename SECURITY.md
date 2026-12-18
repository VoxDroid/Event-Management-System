# Security Policy

## Supported Versions

| Version | Supported |
| :--- | :--- |
| 2.2.x | Yes |
| 2.1.x | Security fixes only (upgrade to 2.2.x) |
| 2.0.x | No (upgrade to 2.2.x) |
| 1.0.x | No (upgrade to 2.2.x) |

## Security Controls in v2.2.0

- Parameterized PDO prepared statements across all queries (`ATTR_EMULATE_PREPARES => false`) with `ESCAPE '!'` LIKE wildcard escaping.
- Per-session CSRF token validation (`hash_equals`) on every state-changing POST route, with token rotation and session ID regeneration on authentication transitions.
- Constant-time login verification, 72-byte bcrypt length cap, SHA-256 hashed password reset tokens, uniform out-of-band `/recover` responses, and `current_password` verification on profile edits.
- Strict output escaping (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8) and allowlisted CSS class mapping.
- Strict HTTP headers (`Content-Security-Policy` with `object-src 'none'` and zero inline styles/scripts, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `Cache-Control: no-store, private`, and HSTS over HTTPS).
- `HttpOnly`, `SameSite=Lax`, `use_strict_mode`, `use_only_cookies` session cookies and immediate session destruction on logout or account suspension.
- Production guards refusing `--seed-demo`, empty/root database credentials, and SQLite paths inside `public/`.

## Reporting a Vulnerability

Please report security issues privately through [GitHub Security Advisories](https://github.com/VoxDroid/Event-Management-System/security/advisories/new) on `VoxDroid/Event-Management-System`. Do not disclose unpatched vulnerabilities in public issues or pull requests.
