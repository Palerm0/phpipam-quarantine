# Contributing to phpIPAM Server Name Quarantine

Thanks for your interest in improving this project. This document explains how to report issues, propose changes, and get your contributions merged.

## Quick checklist before contributing

- Read the [README](README.md) and [CHANGELOG](CHANGELOG.md) first — your question or idea may already be answered
- Search [existing issues](../../issues) to avoid duplicates
- For non-trivial changes, open an issue first to discuss the approach

## Reporting bugs

File an issue with as much of the following as possible:

- phpIPAM version (`git -C /var/www/phpipam describe --tags`)
- This tool's version (check your installed `index.php` for the version header, or see [CHANGELOG.md](CHANGELOG.md))
- PHP version (`php -v`)
- Database engine and version (MariaDB/MySQL)
- Reproduction steps (the shorter, the better)
- Expected behavior
- Actual behavior with exact error messages
- Relevant excerpt from `/var/log/apache2/phpipam_error.log` (a recent `tail -100` usually suffices)

For security issues, please see [SECURITY.md](SECURITY.md) — do not use the public issue tracker.

## Requesting features

Before writing code, please open a feature-request issue describing:

- The problem you're trying to solve (not the solution)
- Concrete examples of when this feature would be useful
- Whether you're willing to implement it yourself

Features that impose extra dependencies (composer, JS libraries, etc.) need strong justification. This tool intentionally ships with a small surface area.

## Pull requests

### Setup

1. Fork the repository on your hosting platform of choice
2. Clone your fork locally
3. Create a branch from `main` with a descriptive name:
   ```
   git checkout -b feature/bulk-csv-import
   git checkout -b fix/settings-modal-focus
   ```

### Coding conventions

- **PHP style** — follow the style of the existing code: 4-space indentation, opening brace on same line for functions and control structures, `snake_case` for variables and functions
- **SQL** — use `utf8mb4` charset, `InnoDB` engine, and `IF NOT EXISTS` / `INSERT IGNORE` to keep scripts idempotent
- **Bash scripts** — start with `set -euo pipefail`, use `log`/`ok`/`err` color helpers for consistent output, and ensure the script can be run multiple times without side effects
- **User-facing strings** — always wrap with phpIPAM's `_()` gettext function, even though we don't ship translation files yet. This keeps the door open for future i18n
- **Security** — always use prepared statements through `$Database->getObjectQuery()`, `$Database->insertObject()`, etc. Always escape output with `htmlspecialchars()`. Never interpolate user input directly into SQL or HTML

### Testing

Before submitting a PR, manually verify that:

1. The tool still loads after your changes (`php -l` on changed files, then load in browser)
2. Registration, deletion, and settings still work
3. If your change affects the core patches, `post-update.sh` still succeeds on a clean phpIPAM installation
4. No new PHP errors or warnings appear in `phpipam_error.log`

### Commit messages

Use clear, descriptive commit messages. The first line is a short summary (50 chars or less); if more detail is needed, add a blank line and then free-form text:

```
Add CSV import for bulk registration

Extends the Register form with an optional file-upload widget.
CSV is parsed server-side with one name per line. Existing
validation (regex, duplicate check, conflict detection) runs
on every row; invalid rows are reported in a summary table.

Closes #42
```

Reference related issues with `Fixes #NN`, `Closes #NN`, or `Refs #NN` as appropriate.

### Submitting the PR

- Target the `main` branch unless a maintainer directs otherwise
- Update [CHANGELOG.md](CHANGELOG.md) under the `[Unreleased]` section
- If the change is user-facing, include a screenshot or short description in the PR body
- Keep the PR focused — one logical change per PR is much easier to review than a big mixed PR

## License

By contributing, you agree that your contributions will be licensed under the GNU General Public License v3.0, matching the rest of the project. See [LICENSE](LICENSE).

## Questions?

If you're stuck or unsure whether your idea is a good fit, open a discussion or a draft PR and ask. Friendly questions are always welcome.
