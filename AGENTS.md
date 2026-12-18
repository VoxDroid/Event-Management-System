# AGENTS.md — Event Management System

Engineering guidelines for contributors and coding agents working on `VoxDroid/Event-Management-System`.

## Stack & Structure
- **Runtime:** PHP 8.2+ (`declare(strict_types=1);`), PDO (`sqlite`, `mysql`, `pgsql`), Composer PSR-4 (`VoxDroid\EMS\`).
- **Frontend:** Vanilla CSS (`public/assets/css/{tokens,app}.css`), self-hosted JetBrainsMono Nerd Font (`public/assets/fonts/`), custom headless Blender 3D emblem & 2D outline icons (`public/assets/icons/`), vanilla ES6 (`public/assets/js/app.js`).
- **Strict Constraints:** Zero emojis in UI/docs, zero inline `style=` or `onclick=` attributes (strict CSP `style-src 'self'; script-src 'self'; object-src 'none'`), zero external CDN dependencies.

## Mandatory Quality Gates
1. `composer validate --strict` and `composer lint` must pass with 0 syntax errors across `src/`, `tests/`, `templates/`, `config/`, `public/index.php`, and `bin/ems`.
2. `composer test:coverage-gate` must pass in randomized order (`executionOrder="random"`, `UTC`) with **100.00% class, method, and line coverage** across `src/`.
3. Every git commit and release tag must be strictly GPG-signed (`git commit -S`, `git tag -s`).
