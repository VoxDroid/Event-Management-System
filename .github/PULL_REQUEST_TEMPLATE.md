# Pull Request Template

Thank you for contributing to the Event Management System (EMS)! Ensure your changes align with [CONTRIBUTING.md](../CONTRIBUTING.md), [AGENTS.md](../AGENTS.md), and the [Code of Conduct](../CODE_OF_CONDUCT.md).

## Description

- **What does this PR do?**
- **Why is this change needed?**
- **Related issue (if applicable):** e.g., `Fixes #123`

## Type of Change

- [ ] Bug fix (non-breaking change that fixes an issue)
- [ ] New feature (non-breaking change that adds functionality)
- [ ] Security hardening
- [ ] Breaking change
- [ ] Documentation or CI update
- [ ] Refactoring

## Testing & Verification

- [ ] `composer validate --strict` passes
- [ ] `composer lint` passes with zero syntax errors
- [ ] `composer test:coverage-gate` passes with **100.00% class, method, and line coverage**
- [ ] UI changes verified across `Graphite`, `Paper`, and `Nordic` themes on desktop and mobile (`390px`)
- **Environment:** (e.g., PHP 8.2 / 8.3 / 8.4, SQLite / MySQL / PostgreSQL)

## Security & Standards Checklist

- [ ] All SQL queries use parameterized PDO prepared statements
- [ ] All state-changing routes verify CSRF tokens via `Security::verifyCsrf`
- [ ] No inline `style=` or `onclick=` attributes (strict CSP compliance)
- [ ] All commits are GPG-signed (`git commit -S`)
- [ ] No sensitive credentials, tokens, or unpatched vulnerability details included (report vulnerabilities privately via GitHub Security Advisories)