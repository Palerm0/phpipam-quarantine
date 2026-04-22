#!/bin/bash
# ============================================================================
# Server Quarantine - Install / upgrade script
# ============================================================================
# Version:  2.2.0
# Repo:     https://github.com/<your-org>/phpipam-quarantine
# License:  GPL-3.0-or-later (see LICENSE in repository root)
#
# Installs or upgrades the custom tool component. Does NOT install the
# optional core validation patches - for those, see scripts/post-update.sh.
#
# Safe to run multiple times. Detects whether tables already exist and
# skips the SQL migration if so.
#
# Usage:
#   sudo ./install.sh
#
# Environment variables (optional, override defaults):
#   PHPIPAM_ROOT   Path to phpIPAM install     (default: /var/www/phpipam)
#   WEB_USER       Web server user             (default: www-data)
#   WEB_GROUP      Web server group            (default: www-data)
#   REPO_ROOT      Path to the cloned repo     (default: auto-detected)
# ============================================================================

set -euo pipefail

# ---------------- Configuration ---------------------------------------------
PHPIPAM_ROOT="${PHPIPAM_ROOT:-/var/www/phpipam}"
TOOL_DIR="${PHPIPAM_ROOT}/app/tools/custom/server_quarantine"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"
REPO_ROOT="${REPO_ROOT:-$(dirname "${SCRIPT_DIR}")}"
TOOL_SRC="${REPO_ROOT}/tool"

# ---------------- Output helpers --------------------------------------------
log()  { echo -e "\033[0;36m[INFO]\033[0m  $*"; }
ok()   { echo -e "\033[0;32m[OK]\033[0m    $*"; }
warn() { echo -e "\033[0;33m[WARN]\033[0m  $*"; }
err()  { echo -e "\033[0;31m[ERROR]\033[0m $*" >&2; }

# ---------------- Sanity checks ---------------------------------------------
if [[ $EUID -ne 0 ]]; then
    err "This script must be run as root (use sudo)."
    exit 1
fi

if [[ ! -d "${PHPIPAM_ROOT}" ]]; then
    err "phpIPAM root not found: ${PHPIPAM_ROOT}"
    err "Set PHPIPAM_ROOT env var if your install is elsewhere."
    exit 1
fi

if [[ ! -d "${TOOL_SRC}" ]]; then
    err "Source directory not found: ${TOOL_SRC}"
    err "Run this script from the cloned repository."
    exit 1
fi

for f in index.php conflicts.php validation.php server_quarantine.sql; do
    if [[ ! -f "${TOOL_SRC}/${f}" ]]; then
        err "Missing source file: ${TOOL_SRC}/${f}"
        exit 1
    fi
done

log "phpIPAM root:  ${PHPIPAM_ROOT}"
log "Source:        ${TOOL_SRC}"
log "Target:        ${TOOL_DIR}"

# ---------------- Prompt for DB credentials ---------------------------------
read -rp "phpIPAM DB user [phpipam]: " DB_USER
DB_USER="${DB_USER:-phpipam}"
read -rsp "phpIPAM DB password: " DB_PASS
echo

# Test DB connection before doing anything
if ! mariadb -u "${DB_USER}" -p"${DB_PASS}" -e "SELECT 1;" phpipam >/dev/null 2>&1; then
    err "Cannot connect to database 'phpipam' as user '${DB_USER}'."
    err "Check credentials and try again."
    exit 1
fi
ok "Database connection verified"

# ---------------- SQL migration (idempotent) --------------------------------
SETTINGS_EXISTS=$(mariadb -u "${DB_USER}" -p"${DB_PASS}" phpipam -sN -e \
    "SELECT COUNT(*) FROM information_schema.tables
     WHERE table_schema='phpipam' AND table_name='server_quarantine_settings';" 2>/dev/null || echo "0")

if [[ "${SETTINGS_EXISTS}" == "0" ]]; then
    log "Running SQL migration (idempotent)..."
    mariadb -u "${DB_USER}" -p"${DB_PASS}" phpipam < "${TOOL_SRC}/server_quarantine.sql"
    ok "SQL migration applied"
else
    ok "Settings table already exists - SQL migration skipped"
fi

# ---------------- File placement --------------------------------------------
mkdir -p "${TOOL_DIR}"

# Backup existing files (if any) before overwriting
TS=$(date +%Y%m%d-%H%M%S)
for f in index.php conflicts.php validation.php; do
    if [[ -f "${TOOL_DIR}/${f}" ]]; then
        cp "${TOOL_DIR}/${f}" "${TOOL_DIR}/${f}.bak-${TS}"
        ok "Backed up existing ${f} -> ${f}.bak-${TS}"
    fi
done

log "Copying tool files..."
cp "${TOOL_SRC}/index.php"      "${TOOL_DIR}/"
cp "${TOOL_SRC}/conflicts.php"  "${TOOL_DIR}/"
cp "${TOOL_SRC}/validation.php" "${TOOL_DIR}/"

chown -R "${WEB_USER}:${WEB_GROUP}" "${TOOL_DIR}"
chmod 755 "${TOOL_DIR}"
chmod 644 "${TOOL_DIR}"/*.php
ok "Files installed with correct ownership and permissions"

# ---------------- PHP syntax check ------------------------------------------
log "Running PHP syntax check..."
for f in index.php conflicts.php validation.php; do
    if php -l "${TOOL_DIR}/${f}" >/dev/null 2>&1; then
        ok "  ${f}"
    else
        err "  ${f} has syntax errors!"
        php -l "${TOOL_DIR}/${f}"
        exit 1
    fi
done

# ---------------- Reload Apache ---------------------------------------------
if systemctl is-active --quiet apache2; then
    systemctl reload apache2
    ok "Apache reloaded"
else
    warn "apache2 service is not active - reload skipped"
    warn "If you use Nginx or another web server, reload it manually."
fi

# ---------------- Final instructions ----------------------------------------
echo ""
ok "Installation complete."
echo ""
log "Next steps:"
echo "  1. Edit ${PHPIPAM_ROOT}/config.php and set:"
echo "       \$private_subpages = array('server_quarantine');"
echo "     (If you already have other custom tools, add 'server_quarantine'"
echo "      to the existing array instead of replacing it.)"
echo ""
echo "  2. Reload Apache: sudo systemctl reload apache2"
echo ""
echo "  3. Log out and back in to phpIPAM to refresh the sidebar menu."
echo "     The tool appears under: Tools -> Custom tools -> Server_quarantine"
echo ""
echo "  4. Optional: to enable hard-block enforcement of quarantined names"
echo "     on IP addresses and devices, run scripts/post-update.sh"
