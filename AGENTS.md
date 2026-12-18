# AGENTS.md — Event Management System

Engineering guidelines for contributors and coding agents working on `VoxDroid/Event-Management-System`.

## Stack & Structure
- **Runtime:** PHP 8.2+ (`declare(strict_types=1);`), PDO (`sqlite`, `mysql`, `pgsql`), Composer PSR-4 (`VoxDroid\EMS\`).
- **Frontend:** Vanilla CSS (`public/assets/css/{tokens,app}.css`), self-hosted JetBrainsMono Nerd Font (`public/assets/fonts/`), custom headless Blender 2D outline icons (`public/assets/icons/`), vanilla ES6 (`public/assets/js/app.js`).
- **Strict Constraints:** Zero emojis in UI/docs, zero inline `style=` or `onclick=` attributes (strict CSP `style-src 'self'; script-src 'self'`), zero external CDN dependencies.

## Mandatory Quality Gates
1. `composer lint` must pass with 0 syntax errors.
2. `composer test:coverage` must pass with **100.00% line coverage** across `src/`.
3. Every git commit and release tag must be strictly GPG-signed (`git commit -S`, `git tag -s`).
