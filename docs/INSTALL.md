# Installation Guide

Complete step-by-step installation of the phpIPAM Server Name Quarantine tool. This guide is written for experienced Linux administrators — it assumes familiarity with `sudo`, editing config files, and basic MariaDB/MySQL operations.

## Contents

- [Requirements](#requirements)
- [Layer 1: Custom tool (required)](#layer-1-custom-tool-required)
- [Layer 2: Validation patches (optional)](#layer-2-validation-patches-optional)
- [Verification](#verification)
- [Uninstall](#uninstall)
- [Updating phpIPAM after install](#updating-phpipam-after-install)
- [Troubleshooting](#troubleshooting)

---

## Requirements

- Working phpIPAM 1.7.x installation (tested on 1.7.4)
- PHP 7.2 or higher (PHP 8.x recommended)
- MariaDB 10.2+ or MySQL 5.7+ with `utf8mb4` support
- Apache 2.4 with `mod_rewrite` (Nginx works but is untested)
- Shell access with `sudo` privileges
- The phpIPAM database user credentials (from `config.php`)

### Assumptions

- phpIPAM is installed at `/var/www/phpipam` (set `PHPIPAM_ROOT` env var if not)
- Web server runs as `www-data` (set `WEB_USER` / `WEB_GROUP` env vars if not, e.g. `apache` on RHEL)
- You can make a direct database connection as the `phpipam` user

---

## Layer 1: Custom tool (required)

The custom tool lives under `/app/tools/custom/server_quarantine/` and adds two database tables. No phpIPAM core files are modified. This layer **survives phpIPAM updates** automatically.

### 1. Clone the repository

Clone anywhere with filesystem access from the phpIPAM server. A separate working directory (outside `/var/www/phpipam`) keeps the repo cleanly separated from the running application:

```bash
sudo mkdir -p /opt/phpipam-quarantine
sudo chown "$USER:$USER" /opt/phpipam-quarantine
git clone https://github.com/<your-org>/phpipam-quarantine.git /opt/phpipam-quarantine
cd /opt/phpipam-quarantine
```

### 2. Run the install script

```bash
sudo ./scripts/install.sh
```

The script will:

1. Verify the phpIPAM installation path exists
2. Prompt for database user (default `phpipam`) and password
3. Test the database connection before doing anything
4. Run the SQL migration (idempotent — skipped if tables already exist)
5. Copy tool files to `/var/www/phpipam/app/tools/custom/server_quarantine/`
6. Set ownership to `www-data:www-data` and correct file modes
7. Run `php -l` on every installed file to verify syntax
8. Reload Apache

Existing files (if any) are backed up with a timestamp suffix (`index.php.bak-YYYYMMDD-HHMMSS`) before being overwritten.

### 3. Enable the tool in `config.php`

```bash
sudo nano /var/www/phpipam/config.php
```

Find the `$private_subpages` line:

```php
$private_subpages = array();
```

Change it to:

```php
$private_subpages = array('server_quarantine');
```

> **Already using other custom tools?** Add `'server_quarantine'` to the existing array instead of replacing it:
> ```php
> $private_subpages = array('existing_tool', 'server_quarantine');
> ```

Save and close the file.

### 4. Reload and verify

```bash
sudo systemctl reload apache2
```

In your browser:

1. Hard-refresh phpIPAM (`Ctrl+Shift+R` / `Cmd+Shift+R`)
2. Log out and log back in — phpIPAM only renders the sidebar menu at login time
3. Navigate to **Tools → Custom tools → Server_quarantine**

> **Menu not showing?** See [Troubleshooting](#troubleshooting) below.

---

## Layer 2: Validation patches (optional)

The validation patches modify two phpIPAM core files to block quarantined hostnames from being (re)used on IP addresses and devices. Without these patches, the custom tool still works — you just won't get enforcement.

**Trade-off:** The patches are overwritten when phpIPAM itself is updated (`git pull` or tarball extract). The `post-update.sh` script is designed to be re-run after every phpIPAM update to restore them. It's idempotent — already-patched files are detected and skipped.

### 1. Install the post-update script

Place the script outside the phpIPAM tree so it survives phpIPAM updates:

```bash
sudo mkdir -p /opt/phpipam-custom
sudo cp /opt/phpipam-quarantine/scripts/post-update.sh /opt/phpipam-custom/
sudo chmod +x /opt/phpipam-custom/post-update.sh
```

### 2. Apply the patches

```bash
sudo /opt/phpipam-custom/post-update.sh
```

Expected output:

```
[INFO]  Patching /var/www/phpipam/app/subnets/addresses/address-modify-submit.php
  2 check(s) inserted
[OK]    ... patched
[INFO]  Patching /var/www/phpipam/app/admin/devices/edit-result.php
  1 check(s) inserted
[OK]    ... patched
[INFO]  Running PHP syntax check on modified files...
[OK]    ... (4 files)
[OK]    Apache reloaded
[OK]    Validation patches applied successfully.
```

Before each patch is applied, a timestamped backup of the original core file is created alongside it (e.g. `address-modify-submit.php.bak-20260421-090530`). These are your rollback snapshots.

---

## Verification

After installation, run through these six tests to confirm everything works end to end:

### Test 1 — Basic registration

1. Navigate to the tool
2. Register a test name: `TEST-QUARANTINE-01`
3. Confirm a new entry appears with a countdown badge (e.g. "6 mo 30 d")

### Test 2 — Configurable period

1. Click **Settings** (cog icon, top right)
2. Change to `3` months and save
3. Register a second name: `TEST-QUARANTINE-02`
4. Confirm the new entry's "Free on" date is ~3 months from today
5. Change the setting back to `7`

### Test 3 — Conflict detection

1. In any subnet, add an IP address with hostname `CONFLICT-TEST-01`
2. Return to the quarantine tool and try to register `CONFLICT-TEST-01`
3. Expect a yellow warning panel listing the IP address with a clickable link
4. Click "Cancel" (or "Yes, register anyway" if you want to force it)

### Test 4 — Hard-block on IP address (patches only)

1. Register `BLOCK-TEST-01` in the quarantine tool
2. Go to any subnet and try to add an IP with hostname `BLOCK-TEST-01`
3. Expect a red error: *"Hostname 'BLOCK-TEST-01' is in quarantine and cannot be reused. Available again from \<date\>."*
4. The IP record is not saved

### Test 5 — Hard-block on device (patches only)

1. Go to **Administration → Devices → + Add device**
2. Set hostname to `BLOCK-TEST-01`, fill in an IP, click Add
3. Expect the same red error message

### Test 6 — Expired entries show as Available

Insert a test entry with an expiry date in the past:

```bash
sudo mariadb -u phpipam -p phpipam -e \
  "INSERT INTO server_quarantine (server_name, registered_at, expires_at, registered_by, note)
   VALUES ('EXPIRED-TEST', '2024-01-01 12:00:00', '2024-08-01 12:00:00', 'test', 'manually expired');"
```

Refresh the tool. `EXPIRED-TEST` should show with a green "Available" badge. It should no longer be hard-blocked (try to add a device with that hostname — it should succeed).

Clean up the test entries:

```bash
sudo mariadb -u phpipam -p phpipam -e \
  "DELETE FROM server_quarantine WHERE server_name LIKE 'TEST-%' OR server_name LIKE 'CONFLICT-%' OR server_name LIKE 'BLOCK-%' OR server_name = 'EXPIRED-TEST';"
```

---

## Updating phpIPAM after install

Once this tool is installed, your phpIPAM update procedure changes slightly:

```bash
cd /var/www/phpipam
sudo -u www-data git pull
sudo -u www-data git submodule update --init --recursive
# New step: re-apply patches (no-op if not installed)
sudo /opt/phpipam-custom/post-update.sh
sudo systemctl reload apache2
```

If you only have Layer 1 (custom tool, no patches), you can skip the `post-update.sh` line — the custom tool's files in `/app/tools/custom/` are untouched by phpIPAM updates.

---

## Uninstall

To fully remove the tool (both layers):

```bash
# 1. Restore original core files from backups (if patches were applied)
ls /var/www/phpipam/app/subnets/addresses/*.bak-*
ls /var/www/phpipam/app/admin/devices/*.bak-*

# Replace <TS> with your oldest backup timestamp (from before you ever applied patches)
sudo cp /var/www/phpipam/app/subnets/addresses/address-modify-submit.php.bak-<TS> \
        /var/www/phpipam/app/subnets/addresses/address-modify-submit.php
sudo cp /var/www/phpipam/app/admin/devices/edit-result.php.bak-<TS> \
        /var/www/phpipam/app/admin/devices/edit-result.php

# 2. Remove the custom tool files
sudo rm -rf /var/www/phpipam/app/tools/custom/server_quarantine/

# 3. Remove from config.php
sudo nano /var/www/phpipam/config.php
# Change: $private_subpages = array('server_quarantine');
# To:     $private_subpages = array();

# 4. Drop database tables (WARNING: destroys all quarantine entries)
sudo mariadb -u phpipam -p phpipam -e \
  "DROP TABLE IF EXISTS server_quarantine, server_quarantine_settings;"

# 5. Remove the out-of-tree script
sudo rm -rf /opt/phpipam-custom/

# 6. Reload Apache
sudo systemctl reload apache2
```

If you want to keep your quarantine data but remove the tool temporarily, skip step 4 — the tables can be safely left behind and re-activated later.

---

## Troubleshooting

### Tool doesn't appear in the menu

Check in order:

```bash
# 1. Files present?
ls -la /var/www/phpipam/app/tools/custom/server_quarantine/

# 2. config.php correct?
sudo grep "private_subpages" /var/www/phpipam/config.php
# Expected: $private_subpages = array('server_quarantine');
# Make sure there's NO // at the start of the line.

# 3. Apache reloaded after config change?
sudo systemctl reload apache2

# 4. PHP OPcache flushed?
sudo systemctl restart apache2   # restart, not just reload
```

Then **log out and log back in** in phpIPAM — the sidebar menu is only rendered at login.

### "400 Bad Request" when opening the tool

phpIPAM checks whether `server_quarantine` is in `$private_subpages`. If it's not (or the line is commented out), you get a 400. See the step above.

### Hard-block isn't working

Verify the patches were actually applied:

```bash
sudo grep "SERVER_QUARANTINE_VALIDATION" \
  /var/www/phpipam/app/subnets/addresses/address-modify-submit.php \
  /var/www/phpipam/app/admin/devices/edit-result.php
```

You should see at minimum:
- 1 `# SERVER_QUARANTINE_VALIDATION` (the include) per file
- 2 `# SERVER_QUARANTINE_VALIDATION_CALL` in `address-modify-submit.php`
- 1 `# SERVER_QUARANTINE_VALIDATION_CALL` in `edit-result.php`

If any are missing, re-run `sudo /opt/phpipam-custom/post-update.sh`.

Still nothing? Check the log:

```bash
sudo tail -50 /var/log/apache2/phpipam_error.log
```

### Error message text not displaying correctly

phpIPAM caches rendered pages. After installing or patching:

1. Hard-refresh the browser (`Ctrl+Shift+R`)
2. Log out and log back in
3. If still stuck, restart Apache to flush OPcache: `sudo systemctl restart apache2`

### Settings modal shows white-on-white text

This was a v2.0/v2.1 bug. If you're on v2.2.0 or later, it's fixed. Check `index.php` and confirm the version header shows 2.2.0.

---

## Getting help

- Search [existing issues](../../issues)
- Open a new issue with the info requested in [CONTRIBUTING.md](../CONTRIBUTING.md#reporting-bugs)
- For security concerns, see [SECURITY.md](../SECURITY.md)
