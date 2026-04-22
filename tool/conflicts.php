<?php
/**
 * ============================================================================
 * Server Quarantine - Conflict check helper
 * ============================================================================
 * Version:  2.2.0
 * Repo:     https://github.com/<your-org>/phpipam-quarantine
 * License:  GPL-3.0-or-later (see LICENSE in repository root)
 *
 * Finds existing usages of a hostname in phpIPAM's ipaddresses and devices
 * tables. Used by the Register form to warn users before quarantining a
 * name that's still in active use.
 * ============================================================================
 */

/**
 * Find all existing references to a hostname in phpIPAM data.
 *
 * Returns an array with two keys:
 *   - 'ips'     => array of rows (id, ip_addr, hostname, subnetId, sectionId, subnet_desc, section_name)
 *   - 'devices' => array of rows (id, hostname, ip_addr, description)
 *
 * Matching is case-insensitive. Returns empty arrays on DB error (failsafe).
 *
 * @param string $hostname
 * @param object $Database  phpIPAM Database_PDO
 * @return array ['ips' => [...], 'devices' => [...]]
 */
function server_quarantine_find_conflicts($hostname, $Database) {
    $result = ['ips' => [], 'devices' => []];

    $hostname = trim((string)$hostname);
    if ($hostname === '') return $result;

    // Check ipaddresses (with subnet/section join for the clickable link)
    try {
        $sql = '
            SELECT
                ip.id,
                ip.ip_addr,
                ip.hostname,
                ip.subnetId,
                s.sectionId,
                s.description AS subnet_desc,
                sec.name       AS section_name
            FROM ipaddresses ip
            LEFT JOIN subnets  s   ON s.id   = ip.subnetId
            LEFT JOIN sections sec ON sec.id = s.sectionId
            WHERE LOWER(ip.hostname) = LOWER(?)
            ORDER BY ip.id ASC
        ';
        $rows = $Database->getObjectsQuery('ipaddresses', $sql, [$hostname]);
        if (is_array($rows)) {
            $result['ips'] = $rows;
        }
    } catch (Exception $e) {
        // Table missing or query failed — skip silently
    }

    // Check devices
    try {
        $rows = $Database->getObjectsQuery(
            'devices',
            'SELECT id, hostname, ip_addr, description
             FROM devices
             WHERE LOWER(hostname) = LOWER(?)
             ORDER BY id ASC',
            [$hostname]
        );
        if (is_array($rows)) {
            $result['devices'] = $rows;
        }
    } catch (Exception $e) {
        // skip
    }

    return $result;
}

/**
 * Convert a decimal IP (as stored in phpIPAM) to dotted notation.
 * Uses phpIPAM's Subnets class if available, falls back to long2ip for v4.
 *
 * @param mixed $decimal_ip
 * @param object|null $Subnets phpIPAM Subnets instance (optional)
 * @return string
 */
function server_quarantine_format_ip($decimal_ip, $Subnets = null) {
    if ($Subnets && method_exists($Subnets, 'transform_to_dotted')) {
        return $Subnets->transform_to_dotted($decimal_ip);
    }
    // Fallback for IPv4 only
    if (is_numeric($decimal_ip) && $decimal_ip <= 4294967295) {
        return long2ip((int)$decimal_ip);
    }
    return (string)$decimal_ip;
}
