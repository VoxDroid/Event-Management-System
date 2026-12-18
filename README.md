<div align="center">
  <img width="160" src="assets/icon/EMS_Icon.png" alt="EMS Logo">
  <h1>EMS — Event Management System</h1>
  <p>Open-source PHP event scheduling, conflict-checked facility management, RBAC, and interactive calendar platform.</p>
  <p>
    <a href="https://voxdroid.github.io/Event-Management-System/">Live Showcase</a>
    &middot;
    <a href="https://github.com/VoxDroid/Event-Management-System/releases">Releases</a>
    &middot;
    <a href="CHANGELOG.md">Changelog</a>
    &middot;
    <a href="LICENSE">MIT License</a>
  </p>
</div>

## Overview

**EMS v2.1.0** keeps its lightweight, zero-framework **PHP 8.2+ / PDO (SQLite, MySQL, PostgreSQL) / Apache & Nginx** stack while overhauling the architecture, security posture, test coverage, and visual design:

- **Apple HIG Neutral UI & Motion:** Self-hosted **JetBrainsMono Nerd Font**, frosted translucent glass navigation, three refined monochrome themes (`Graphite` Obsidian, `Paper` Alabaster, `Nordic` Titanium), smooth Apple-curve transitions, zero emojis, and zero Bootstrap/jQuery bloat.
- **Studio-Lit 3D & Precision Blender Iconography:** 3D satin-aluminum hexagonal emblem with brushed titanium outline ring plus 18 continuous-spline SF-Symbols-grade in-app icons rendered reproducibly via `scripts/blender/render_icons.py`.
- **Conflict-Free Facility Scheduling:** Real-time `/api/conflict` endpoint plus server-side overlap checks on request submission and administrator approval.
- **Interactive Calendar & iCal Export:** Month grid with per-day event scheduling and RFC 5545 `.ics` export (`/calendar.ics`).
- **Hardened Security:** CSRF tokens on every POST form, strict CSP and security headers, PDO prepared statements everywhere, Argon2id/bcrypt password hashing, account suspension enforcement, and HTML output escaping.
- **100% Line & Method Coverage:** 22 PHPUnit tests (696 assertions) covering 100.00% of `src/` classes, methods, and lines via PCOV, including SQLi/XSS break tests and a 500-event load stress test.

## Screenshots

| Event Operations (Graphite) | Facility Calendar (Paper) | Administration Console (Nordic) |
| :---: | :---: | :---: |
| ![Dashboard Graphite](assets/preview/dashboard_graphite.png) | ![Calendar Paper](assets/preview/calendar_paper.png) | ![Admin Nordic](assets/preview/admin_nordic.png) |

## Directory Structure

```text
Event-Management-System/
├── bin/ems                     # CLI utility (init, sync, backup, stats)
├── config/app.php              # Environment-driven configuration loader
├── database/migrations/        # Portable SQLite / MySQL / PostgreSQL schema reference
├── public/                     # Web root (index.php, .htaccess, assets/css, fonts, icons, js)
├── scripts/blender/            # Headless Blender icon rendering pipeline
├── src/                        # PSR-4 VoxDroid\EMS\ services and HTTP Router (100% covered)
├── templates/                  # Server-rendered PHP views (strict CSP, zero inline styles)
├── tests/                      # PHPUnit 11 unit, integration, security & stress suites
└── assets/                     # Brand icon and 2x Retina preview screenshots
```

## Quick Start

### Prerequisites

- PHP 8.2+ with `pdo_sqlite` (or `pdo_mysql` / `pdo_pgsql`), `mbstring`, `xml`, `json`
- Composer 2.x

### Run Locally (Zero-Config SQLite)

```bash
git clone https://github.com/VoxDroid/Event-Management-System.git
cd Event-Management-System
cp .env.example .env
composer install
php bin/ems init
php -S 127.0.0.1:8080 -t public
```

Open `http://127.0.0.1:8080`. Default seeded development accounts:

- **Administrator:** `admin` / `AdminPass!2026`
- **Organizer:** `elena` / `Organizer!2026`

> Change seeded credentials immediately before deploying to any shared or public server.

### Production (Apache / Nginx + MySQL or PostgreSQL)

1. Point your virtual host document root to `public/` (`public/.htaccess` enables `mod_rewrite` and security headers on Apache).
2. Configure `.env` with `DB_DRIVER=mysql` or `DB_DRIVER=pgsql` along with `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
3. Run `php bin/ems init` to create tables idempotently.

## Testing & Verification

```bash
composer lint
composer test
composer test:coverage
```

## Rebuilding Custom Blender Icons

```bash
blender --background --python scripts/blender/render_icons.py
```

## License

Licensed under the [MIT License](LICENSE).
