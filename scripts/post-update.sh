#!/bin/bash
# ============================================================================
# Server Quarantine - Core validation patches (post-update script)
# ============================================================================
# Version:  2.2.0
# Repo:     https://github.com/<your-org>/phpipam-quarantine
# License:  GPL-3.0-or-later (see LICENSE in repository root)
#
# This script applies (or re-applies) the optional validation patches to
# phpIPAM core files, enabling hard-block enforcement of quarantined
# hostnames on IP addresses and devices.
#
# Run this script:
#   1. After the initial install.sh completes (if you want hard-block)
#   2. After every phpIPAM update (git pull / tarball extract) to re-apply
#      the patches, which are overwritten by phpIPAM's own files
#
# The script is idempotent: already-patched files are detected via a marker
# comment and left alone. Safe to run multiple times.
#
# Recommended install location (outside the phpipam tree):
#   sudo cp scripts/post-update.sh /opt/phpipam-custom/
#   sudo chmod +x /opt/phpipam-custom/post-update.sh
#
# Environment variables (optional, override defaults):
#   PHPIPAM_ROOT   Path to phpIPAM install  (default: /var/www/phpipam)
#   WEB_USER       Web server user           (default: www-data)
#   WEB_GROUP      Web server group          (default: www-data)
# ============================================================================

set -euo pipefail

# ---------------- Configuration ---------------------------------------------
PHPIPAM_ROOT="${PHPIPAM_ROOT:-/var/www/phpipam}"
TOOL_DIR="${PHPIPAM_ROOT}/app/tools/custom/server_quarantine"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"

ADDR_SUBMIT="${PHPIPAM_ROOT}/app/subnets/addresses/address-modify-submit.php"
DEVICE_EDIT="${PHPIPAM_ROOT}/app/admin/devices/edit-result.php"

MARKER="# SERVER_QUARANTINE_VALIDATION"
CALL_MARKER="# SERVER_QUARANTINE_VALIDATION_CALL"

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
    exit 1
fi

if [[ ! -d "${TOOL_DIR}" ]]; then
    err "Custom tool directory missing: ${TOOL_DIR}"
    err "Run scripts/install.sh first to install the custom tool."
    exit 1
fi

if [[ ! -f "${TOOL_DIR}/validation.php" ]]; then
    err "validation.php missing in ${TOOL_DIR}"
    err "Re-run scripts/install.sh to fix."
    exit 1
fi

log "phpIPAM root: ${PHPIPAM_ROOT}"

# ---------------- 1. Restore custom-tool permissions ------------------------
log "Restoring custom tool ownership and permissions..."
chown -R "${WEB_USER}:${WEB_GROUP}" "${TOOL_DIR}"
find "${TOOL_DIR}" -type d -exec chmod 755 {} \;
find "${TOOL_DIR}" -type f -name "*.php" -exec chmod 644 {} \;
ok "Permissions OK"

# ---------------- 2. Patch address-modify-submit.php ------------------------
patch_address_submit() {
    local f="$1"
    log "Patching ${f}"

    if [[ ! -f "${f}" ]]; then
        err "  File not found: ${f}"
        return 1
    fi

    if grep -qF "${MARKER}" "${f}"; then
        ok "  Already patched - skipping"
        return 0
    fi

    cp "${f}" "${f}.bak-$(date +%Y%m%d-%H%M%S)"

    # Step 1: insert require_once after the functions.php include
    sed -i "/require_once.*functions\/functions\.php/a \\
\\
${MARKER}\\
require_once(dirname(__FILE__) . '/../../tools/custom/server_quarantine/validation.php');" "${f}"

    # Step 2: insert check before each modify_address() call
    python3 - "${f}" <<'PYEOF'
import sys, re

path = sys.argv[1]
with open(path, 'r') as fh:
    code = fh.read()

pattern = re.compile(
    r"(^([ \t]*)(if\s*\(\s*!?\$Addresses->modify_address\s*\())",
    re.MULTILINE
)

check_snippet = (
    r"\2# SERVER_QUARANTINE_VALIDATION_CALL\n"
    r"\2if (($action == 'add' || $action == 'edit') && isset($POST->hostname)) {\n"
    r"\2    server_quarantine_check_hostname($POST->hostname, $Database, $Result);\n"
    r"\2}\n"
    r"\1"
)

new_code, n = pattern.subn(check_snippet, code)
if n == 0:
    print(f"  WARNING: no modify_address() calls found in {path}", file=sys.stderr)
    sys.exit(1)

with open(path, 'w') as fh:
    fh.write(new_code)
print(f"  {n} check(s) inserted")
PYEOF

    ok "  ${f} patched"
}

patch_address_submit "${ADDR_SUBMIT}"

# ---------------- 3. Patch edit-result.php (devices) ------------------------
patch_device_edit() {
    local f="$1"
    log "Patching ${f}"

    if [[ ! -f "${f}" ]]; then
        err "  File not found: ${f}"
        return 1
    fi

    if grep -qF "${MARKER}" "${f}"; then
        ok "  Already patched - skipping"
        return 0
    fi

    cp "${f}" "${f}.bak-$(date +%Y%m%d-%H%M%S)"

    # Step 1: insert require_once after the functions.php include
    sed -i "/require_once.*functions\/functions\.php/a \\
\\
${MARKER}\\
require_once(dirname(__FILE__) . '/../../tools/custom/server_quarantine/validation.php');" "${f}"

    # Step 2: insert check before object_modify("devices", ...) call
    python3 - "${f}" <<'PYEOF'
import sys, re

path = sys.argv[1]
with open(path, 'r') as fh:
    code = fh.read()

pattern = re.compile(
    r"(^([ \t]*)(if\s*\(\s*\$Admin->object_modify\s*\(\s*[\"']devices[\"']))",
    re.MULTILINE
)

check_snippet = (
    r"\2# SERVER_QUARANTINE_VALIDATION_CALL\n"
    r"\2if (($POST->action == 'add' || $POST->action == 'edit') && isset($POST->hostname)) {\n"
    r"\2    server_quarantine_check_hostname($POST->hostname, $Database, $Result);\n"
    r"\2}\n"
    r"\1"
)

new_code, n = pattern.subn(check_snippet, code)
if n == 0:
    print(f"  WARNING: no object_modify(\"devices\") call found in {path}", file=sys.stderr)
    sys.exit(1)

with open(path, 'w') as fh:
    fh.write(new_code)
print(f"  {n} check(s) inserted")
PYEOF

    ok "  ${f} patched"
}

patch_device_edit "${DEVICE_EDIT}"

# ---------------- 4. PHP syntax check ---------------------------------------
log "Running PHP syntax check on modified files..."
for f in "${ADDR_SUBMIT}" "${DEVICE_EDIT}" "${TOOL_DIR}/validation.php" "${TOOL_DIR}/index.php"; do
    if php -l "${f}" >/dev/null 2>&1; then
        ok "  ${f}"
    else
        err "  ${f} has syntax errors!"
        php -l "${f}"
        exit 1
    fi
done

# ---------------- 5. Restore ownership --------------------------------------
chown "${WEB_USER}:${WEB_GROUP}" "${ADDR_SUBMIT}" "${DEVICE_EDIT}"

# ---------------- 6. Reload Apache ------------------------------------------
if systemctl is-active --quiet apache2; then
    systemctl reload apache2
    ok "Apache reloaded"
else
    warn "apache2 service is not active - reload skipped"
fi

echo ""
ok "Validation patches applied successfully."
log "Tip: log out and back in to phpIPAM to flush OPcache and session cache."
