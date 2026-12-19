# Contributing / Contribuir

Thanks for your interest in DevOnMux. / Gracias por tu interés en DevOnMux.

## Ground rules / Reglas básicas
- Never commit secrets: no `config/`, `.env`, API keys, database credentials, backups or personal data. The `.gitignore` helps, but check `git status` before every commit.
- Keep the core small: one entry point, one router, few classes, no build step.
- Security-sensitive changes (auth, file writes, AI context, exports) must mask secrets and internal paths everywhere: screen, API, errors, reports, exports and AI context.
- Destructive actions need confirmation and a prior backup.
- Interface text goes in both `lang/en.php` and `lang/es.php`.

## Workflow / Flujo
1. Fork and create a branch from `main`.
2. Make a focused change; update README/manual if behaviour changes.
3. Test on a local PHP 8.1+ server with MySQL/MariaDB; verify first load as a new visitor and logged in as admin.
4. Open a pull request describing what changed, what you tested and what you did not test.

## Reporting bugs / Reportar fallos
Open an issue with version, PHP/MySQL versions, steps to reproduce and the exact error message — with secrets and internal paths removed.
