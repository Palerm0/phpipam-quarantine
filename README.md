# phpIPAM Server Name Quarantine

A [phpIPAM](https://phpipam.net/) custom tool that blocks decommissioned server names from being reused for a configurable period (default 7 months). Prevents accidental collisions with stale DNS caches, monitoring history, and log references after a server has been retired.

**Status:** Production-ready, actively maintained.
**Latest release:** v2.2.0 — see [CHANGELOG.md](CHANGELOG.md)
**Tested on:** phpIPAM 1.7.4 with PHP 8.3 and Apache 2.4

---

## Why this tool?

When a server is decommissioned, its hostname may still live on in DNS caches, monitoring dashboards, configuration management, and log archives for months. If the same hostname is reissued to a new server too quickly, you get silent cross-contamination — alerts from the new server routed to the old server's dashboards, DNS clients resolving to the wrong IP, and confused on-call engineers at 3 AM.

This tool gives network administrators a simple way to *quarantine* a hostname for a defined cool-down period, with active enforcement inside phpIPAM.

## Features

- **Register and track** decommissioned server names with a live countdown and progress bar
- **Configurable quarantine period** (1 to 120 months) via an in-tool settings modal
- **Conflict detection** at registration time — warns if the name is still in use somewhere in phpIPAM, with clickable links to the referenced IPs/devices
- **Hard enforcement** *(optional)* — blocks the name from being (re)used as an IP-address hostname or device hostname via core patches
- **Case-insensitive matching**
- **Dark-theme compatible** UI matching phpIPAM's look and feel
- **Audit trail** — tracks who registered what and when
- **Failsafe by design** — if the tool's tables are missing, phpIPAM keeps functioning normally

## Two-layer architecture

The tool is intentionally split into two independent layers, so you can pick the level of integration you want:

| Layer | What it touches | Survives phpIPAM updates? |
|-------|-----------------|---------------------------|
| **Custom tool** (required) | Only `/app/tools/custom/server_quarantine/` + 2 new DB tables | ✅ Yes |
| **Validation patches** (optional) | Two phpIPAM core files via an idempotent patch script | ⚠ No — re-apply via `post-update.sh` after each phpIPAM update |

Without the patches the tool still works fine — you just don't get automatic enforcement. With the patches, anyone trying to reuse a quarantined name gets an immediate error message.

## Quick start

```bash
# On your phpIPAM server
git clone https://github.com/<your-org>/phpipam-quarantine.git
cd phpipam-quarantine

# Install the custom tool (DB migration + file placement)
sudo ./scripts/install.sh

# Enable in /var/www/phpipam/config.php:
#   $private_subpages = array('server_quarantine');

# Reload Apache
sudo systemctl reload apache2
```

For full installation instructions including the optional validation patches, see [docs/INSTALL.md](docs/INSTALL.md).

## Screenshots

![Main interface](docs/screenshots/01-main.png)
*The Server Quarantine tool with registered entries and countdown badges*

![Settings modal](docs/screenshots/02-settings.png)
*Configurable quarantine period in the settings modal*

![Conflict warning](docs/screenshots/03-conflict.png)
*Warning shown when trying to quarantine a name that's still in active use*

![Enforcement error](docs/screenshots/04-block.png)
*Error shown when trying to reuse a quarantined hostname on an IP address or device*

## Requirements

- phpIPAM 1.7.x (tested on 1.7.4)
- PHP 7.2+ (PHP 8.x recommended)
- MariaDB 10.2+ or MySQL 5.7+
- Apache with `mod_rewrite` (Nginx works but is untested)
- Shell access with `sudo` privileges

## Documentation

- [Installation guide](docs/INSTALL.md) — step-by-step for Linux administrators
- [Changelog](CHANGELOG.md) — version history
- [Contributing](CONTRIBUTING.md) — how to report issues and submit pull requests
- [Security](SECURITY.md) — reporting security issues and security considerations

## Roadmap

- **v2.3** — Bulk-registration (CSV import), email notifications when entries expire
- **v3.0** *(potential phpIPAM PR)* — Native integration: settings via phpIPAM's `settings` table, admin module instead of custom tool, no core patches needed, full translation support via `.po` files. See [issue tracker](../../issues) for discussion.

## License

This project is licensed under the GNU General Public License v3.0 — the same license as phpIPAM itself. See [LICENSE](LICENSE) for the full text.

## Acknowledgements

- The [phpIPAM](https://github.com/phpipam/phpipam) team for a solid and extensible IPAM platform
- Everyone who contributed feedback and testing
