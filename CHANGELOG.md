# Changelog

All notable changes to **Event Management System (EMS)** are documented in this file.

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
