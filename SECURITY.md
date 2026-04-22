# Security Policy

## Reporting a vulnerability

If you discover a security vulnerability in this project, **please do not open a public issue**. Instead, contact the maintainers privately so we can assess and fix the issue before public disclosure.

Contact (pick one):

- Open a private advisory on the hosting platform if supported
- Email the maintainer directly (address in the repository's metadata)

When reporting, please include:

- A description of the vulnerability
- Steps to reproduce, including affected version
- Any known mitigations or workarounds
- Whether you'd like credit in the fix announcement

We aim to respond within one week. Actual fix time depends on severity and the maintainer's availability (this is a volunteer-driven project).

## Security considerations for users

### Not shipped with phpIPAM's CSRF protection

This tool is a custom page under `/app/tools/custom/`, which phpIPAM treats as a user-contributed area. Unlike core phpIPAM modules, it does not participate in phpIPAM's built-in CSRF token system. This is consistent with how other custom tools work, but it means:

- A malicious page that a logged-in phpIPAM user visits could trigger a form submission to this tool
- Worst-case impact is adding, removing, or modifying quarantine entries — no elevation of privilege, no data exfiltration

If you run phpIPAM in an environment where CSRF is a significant concern, consider:

- Serving phpIPAM behind an authenticating reverse proxy with strict referer checks
- Using browser extensions that enforce `SameSite=Strict` cookies (phpIPAM 1.6+ already sets this by default)
- Adding CSRF tokens manually in a fork (contributions welcome)

### Validation patches modify core files

The optional validation patches (see [docs/INSTALL.md](docs/INSTALL.md)) modify two core phpIPAM files. This has two implications:

- **Integrity**: Any other code that reads those files (e.g. file integrity monitors) will detect changes. Add the marker `# SERVER_QUARANTINE_VALIDATION` to your allowlist
- **Updates**: When phpIPAM itself is updated, the patches are overwritten. Run `post-update.sh` after every phpIPAM update to re-apply

### Database considerations

- The tool requires `SELECT`, `INSERT`, `DELETE`, and `UPDATE` privileges on the `phpipam` database's own tables
- No elevated privileges are needed (no `GRANT`, no `ALTER` on other tables beyond its own)
- All queries use prepared statements through phpIPAM's `Database_PDO` wrapper
- User input is validated with a strict regex (`[A-Za-z0-9._-]{1,128}`) on the server name field
- All output is escaped with `htmlspecialchars()` before rendering

### Audit trail

Every entry in the `server_quarantine` table records `registered_by` (the phpIPAM username at registration time). There is currently no dedicated audit log for setting changes or deletions — this is a roadmap item for v2.3.
