<?php
/**
 * ============================================================================
 * Server Quarantine - Shared validation helper
 * ============================================================================
 * Version:  2.2.0
 * Repo:     https://github.com/<your-org>/phpipam-quarantine
 * License:  GPL-3.0-or-later (see LICENSE in repository root)
 *
 * Included by the patched address-modify-submit.php and edit-result.php.
 * All quarantine-check logic lives here so we don't have to patch multiple
 * places if the logic changes.
 *
 * Dependencies (must be in scope at call-site):
 *   - $Database  (Database_PDO instance)
 *   - $Result    (Result class instance)
 * ============================================================================
 */

/**
 * Check whether a hostname is in quarantine. Shows an error message and
 * aborts the request if it is.
 *
 * @param string $hostname   the hostname to check
 * @param object $Database   phpIPAM Database_PDO
 * @param object $Result     phpIPAM Result object
 * @return void              (aborts via $Result->show with $exit=true)
 */
function server_quarantine_check_hostname($hostname, $Database, $Result) {
    // Empty = nothing to check
    if ($hostname === null) return;
    $hostname = trim((string)$hostname);
    if ($hostname === '') return;

    try {
        // Case-insensitive match, only entries that haven't expired
        $row = $Database->getObjectQuery(
            'server_quarantine',
            'SELECT `server_name`, `expires_at` FROM `server_quarantine`
             WHERE LOWER(`server_name`) = LOWER(?)
               AND `expires_at` > NOW()
             LIMIT 1',
            [$hostname]
        );
    } catch (Exception $e) {
        // Table may not exist yet (tool not installed) - skip silently.
        return;
    }

    if (!$row) return;

    // Blocked! Show error and abort the request.
    $expires_fmt = (new DateTime($row->expires_at))->format('d-m-Y');
    $msg = sprintf(
        _('Hostname "%s" is in quarantine and cannot be reused. Available again from %s.'),
        htmlspecialchars($hostname),
        $expires_fmt
    );
    // true = exit() after showing; popup-friendly for AJAX responses
    $Result->show('danger', $msg, true);
}
