# Changelog

All notable changes to **Event Management System (EMS)** are documented in this file.

## [2.2.2] - 2026-12-19

### Docker Deployment & Live Multi-DB CI
- Added production-ready `Dockerfile` (multi-stage Composer + hardened `php:8.4-apache` with `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql`, `opcache`, `mod_rewrite`, `mod_headers`, and `/api/health` `HEALTHCHECK`), `docker/apache-vhost.conf`, `docker/entrypoint.sh`, `.dockerignore`, and `docker-compose.yml` with zero-config SQLite plus `mysql` (MySQL 8.4) and `postgres` (PostgreSQL 16) profiles.
- Added `scripts/test_multidb.php` and expanded `.github/workflows/ci.yml` with live `MySQL 8.4` integration, live `PostgreSQL 16` integration, and a live `Docker — Apache + PHP 8.4` container smoke test.

## [2.2.1] - 2026-12-18

### Security & Admin RBAC Hardening
- Gated `update_user` and `toggle_user_active` admin actions behind super-admin privileges (`can_delete_user === 1 && can_review_request === 1`), preventing restricted administrators from escalating privileges or modifying other admins.
- Updated `templates/admin.php` to submit backup exports via CSRF-protected `POST /admin` (`action=export_backup`) and user activation toggles via `action=toggle_user_active`, preserving granular user permissions.
- Normalized bare `/api` path handling to return JSON `404 Not Found`.

### Multi-Database Portability & Accessibility
- Added idempotent MySQL duplicate-index (`1061`) handling in `Database::applyIndexStatements()`, PostgreSQL `SERIAL` sequence resynchronization and canonical `Y-m-d H:i:s` timestamp normalization in `AdminService::restoreBackupJson()`, optimistic `rowCount()` concurrency verification in `EventService::reviewEvent()`, and synced `database/migrations/schema.sql`.
- Improved WCAG 1.4.11 & screen-reader compliance: `--border-control` borders on inputs/buttons, `forced-colors`-safe `:focus` outlines, fixed calendar `cal-wrap` / unmatched `</div>` structure, added `aria-current="page"` on admin tabs, `aria-label` on search and vote buttons, `role="status"` on admin remarks, `autocomplete="username"` on registration, and pre-return `AbortController.abort()` in `app.js`.
- Cleaned up `scripts/blender/render_icons.py` (docstring order, deduplicated PIL import, `zero_transparent_rgb()` on app icons, `try/finally` temp cleanup), upgraded `composer test:coverage-gate` to enforce both 100% line and method coverage, and strengthened mutation-resilience assertions across the test suite.

## [2.2.0] - 2026-12-18

### Security & Authentication Hardening
- Hardened `AuthService` with constant-time dummy-hash login verification, uniform authentication error messages, SHA-256 hashed password reset tokens verified via `hash_equals()`, and mandatory `current_password` verification on profile updates.
- Removed reset-token disclosure from `POST /recover` (uniform 200 response for all emails), added CSRF token rotation on login/register, enforced `regenerate_session` and `destroy_session` lifecycle flags in `public/index.php`, and immediately wiped suspended user sessions.
- Converted admin database backup export to CSRF-protected `POST /admin` (`action=export_backup`), excluded reset token columns from backup JSON, added `toggle_user_active` preserving granular permissions, and enforced `can_review_request` and `can_delete_user` RBAC checks.
- Tightened HTTP security headers (`object-src 'none'`, removed `data:` from `img-src`, added `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `Cache-Control: no-store, private`, and HSTS on HTTPS/trusted proxy requests).
- Hardened `Config` `.env` parsing and validation (UTF-8 BOM, `export ` prefix, quote/escape handling, SQLite webroot/traversal/`file:`/null-byte guard, production non-root DB check) and `bin/ems` (`PHP_SAPI === 'cli'` guard, `--seed-demo` opt-in blocked in production).

### Scheduling, Database & RFC 5545 Compliance
- Added strict `EventService::parseTimestamp()` validation (years 2000-2100, zero DateTime warnings, >= 1 minute duration), transactional `createRequest()`, `reviewEvent()`, `syncStatuses()`, and `vote()`, explicit status state-machine transitions, atomic `withdrawRequest()`, and `ESCAPE '!'` LIKE wildcard escaping.
- Added SQLite `PRAGMA busy_timeout = 5000`, `PRAGMA journal_mode = WAL` (file-backed), `0750` storage directory permissions, 6 secondary indexes, and transactional `restoreBackupJson()` with active-admin and role/status/facility allowlist validation.
- Fixed `CalendarService` midnight-boundary event bleed and upgraded `exportIcs()` to full RFC 5545 compliance (UTC `DTSTART`/`DTEND`, mandatory `DTSTAMP`, backslash-first escaping, and UTF-8-safe 75-octet line folding).
- Hardened `Router` with strict scalar/int parameter parsing (eliminating array-to-string warnings), `400` malformed path handling, `405 Method Not Allowed` with `Allow` header, and minimal `/api/health`.

### Accessibility, Blender Pipeline & CI/CD
- Upgraded UI for WCAG AA / 1.4.11 compliance (`color-scheme`, high-contrast `--focus-ring` and Paper muted/danger tokens, global `:focus-visible`, `forced-colors: active`, skip-link, `aria-current="page"`, `aria-pressed`, `role="alert"`/`status`, `AbortController` conflict checks, and fixed reduced-motion & mobile layout rules).
- Committed `scripts/blender/sources/original_EMS_Icon.png` for 100% self-contained Blender builds, expanded emblem orthographic framing, zeroed transparent-pixel RGB bleed, and optically centered all 18 UI icons.
- Upgraded PHPUnit 11 suite to `executionOrder="random"`, `date.timezone=UTC`, and **25 tests / 1,421 assertions** maintaining **100.00% Classes, Methods, and Lines** PCOV coverage.
- Pinned GitHub Actions to 40-char commit SHAs with `persist-credentials: false`, split `release.yml` into least-privilege `verify` and `publish` jobs, added `.github/dependabot.yml` and `.gitattributes`, and routed security reports exclusively to private GitHub Security Advisories.

## [2.1.0] - 2026-12-18

### Apple HIG Design & Motion Overhaul
- Replaced high-saturation multi-color palette with an **Apple Human Interface Guidelines (HIG)** neutral monochrome design system across three curated themes: **Graphite** (Obsidian Dark), **Paper** (Alabaster Light), and **Nordic** (Natural Titanium).
- Added frosted translucent glass navigation (`backdrop-filter: saturate(180%) blur(22px)`) with scroll-elevated depth, tactile pill CTAs, subtle neutral status micro-dots, staggered entrance animations (`cubic-bezier(0.22, 1, 0.36, 1)`), smooth theme transitions, and full `prefers-reduced-motion` support.
- Hardened mobile layout (`390px` viewport) with wrapping topbar actions and zero horizontal overflow.

### Studio 3D & SF-Symbols-Grade Blender Iconography
- Rebuilt `scripts/blender/render_icons.py` using Cycles studio lighting and OpenCV contour extrusion to generate a dimensional 3D satin-aluminum hexagonal monogram `EMS_Icon.png` / `ems-logo.png` faithful to the original emblem with a brushed titanium outer outline ring.
- Replaced all 18 in-app UI icons with mathematically filleted, continuous-spline Blender Cycles renders sized cleanly at `18px` across navigation, KPI cards, buttons, and event metadata.

## [2.0.0] - 2026-12-18

### Architecture & Security
- Rebuilt repository layout into a clean PSR-4 PHP 8.2+ project (`src/`, `public/`, `templates/`, `tests/`, `bin/ems`, `config/`, `database/migrations/`).
- Removed committed `vendor/` directory and ~60 legacy Bootstrap/FontAwesome/jQuery files.
- Added portable PDO support across SQLite, MySQL, and PostgreSQL with idempotent migrations and portable JSON database backup/restore.
- Enforced CSRF token verification on all POST routes, strict CSP/security headers, prepared statements, password strength validation, and server-side facility overlap conflict detection.
- Added RFC 5545 iCalendar (`.ics`) export and real-time `/api/conflict` and `/api/health` endpoints.

### Design & Iconography
- Overhauled UI with self-hosted **JetBrainsMono Nerd Font**, 1px hairline grid layout, zero emojis, and three WCAG-AA themes (`Graphite`, `Paper`, `Nordic`).
- Created reproducible headless Blender 3.4 script (`scripts/blender/render_icons.py`) generating the hexagonal `EMS_Icon.png` emblem and all 18 in-app 2D smooth-outline icons.

### Testing & CI/CD
- Added PHPUnit 11 test suite (22 tests, 696 assertions) with PCOV enforcing **100.00% class, method, and line coverage** across `src/`.
- Added GitHub Actions CI matrix (PHP 8.2, 8.3, 8.4) and tag-triggered release workflow with `SHA256SUMS.txt`.
- Published dedicated `gh-pages` showcase branch.

## [1.0.0] - 2025-04-17

### Added
- Initial procedural PHP release with MySQL event scheduling, user profiles, calendar, comments, and admin panels.
