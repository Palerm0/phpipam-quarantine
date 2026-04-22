# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Planned
- Bulk registration via CSV import
- Email notifications when entries are about to expire
- Native integration path for potential phpIPAM upstream contribution

---

## [2.2.0] — 2026-04-21

### Fixed
- Settings modal now uses phpIPAM dark theme colors (previously rendered as white-on-white, invisible)
- Conflict warning panel now uses phpIPAM dark theme colors consistently
- Color fixes moved from ad-hoc sed edits to the source files themselves

### Changed
- Upgrade script is now smarter: detects whether the settings table already exists and skips the SQL migration if so. Safe to run on any previous installed version (v1, v2, v2.1).

### Notes
- No database migration required when upgrading from v2.0 or v2.1
- No functional changes compared to v2.1

---

## [2.1.0] — 2026-04-21

### Added
- Conflict detection at registration time: the tool now queries `ipaddresses` and `devices` tables before adding a name to quarantine
- Warning panel with clickable links to conflicting records (IP address detail pages and device pages)
- Two-step registration flow: first submit shows the conflict panel, second submit (with `confirmed=1` flag) commits the registration
- New `conflicts.php` helper module containing the conflict-query logic and IP formatting helper

### Changed
- `index.php` registration flow now includes an intermediate confirmation step when conflicts are detected

---

## [2.0.0] — 2026-04-20

### Added
- Fully English user interface (all Dutch strings translated, `_()` gettext wrappers retained for future i18n support)
- Configurable quarantine period (1 to 120 months) via an in-tool settings modal
- New `server_quarantine_settings` database table for storing configuration
- Settings button (cog icon) in the tool header
- Safety bounds: period is clamped to 1–120 months on both read and write

### Changed
- Quarantine period is now read from the database on every page load (was previously a hardcoded constant)

### Migration
- Running `server_quarantine.sql` is idempotent; new `server_quarantine_settings` table is added without touching existing data
- Default quarantine period of 7 months is preserved

---

## [1.0.0] — 2026-04-20

### Added
- Initial release
- Custom tool under `/app/tools/custom/server_quarantine/` with UI for registering, listing, and removing quarantined server names
- Auto-calculated expiry date based on 7-month quarantine period
- Live countdown per entry (months/days/hours) with progress bar
- Status badges: orange for in-quarantine, green for available
- Statistics bar (active count, available count, total count)
- Sorting: soonest-to-be-free shown first
- Duplicate detection via `UNIQUE KEY` on `server_name`
- Validation patches for `address-modify-submit.php` and `edit-result.php` — blocks quarantined hostnames from being used on IP addresses and devices
- Shared validation helper (`validation.php`) used by both patched files
- Idempotent `post-update.sh` script for re-applying patches after phpIPAM updates
- Automatic timestamped backups of patched files
- phpIPAM `$Database->insertObject()` / `$Database->deleteObject()` used for SQL injection safety
- Input validation with regex `[A-Za-z0-9._-]{1,128}` on server names
- XSS-safe output through `htmlspecialchars()` everywhere
- Failsafe design: if the quarantine table is missing, checks silently skip and phpIPAM keeps working

[Unreleased]: https://github.com/<your-org>/phpipam-quarantine/compare/v2.2.0...HEAD
[2.2.0]: https://github.com/<your-org>/phpipam-quarantine/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/<your-org>/phpipam-quarantine/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/<your-org>/phpipam-quarantine/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/<your-org>/phpipam-quarantine/releases/tag/v1.0.0
