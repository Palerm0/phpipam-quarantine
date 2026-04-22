<?php
/**
 * ============================================================================
 * Server Name Quarantine - phpIPAM Custom Tool
 * ============================================================================
 * Version:  2.2.0
 * Repo:     https://github.com/<your-org>/phpipam-quarantine
 * License:  GPL-3.0-or-later (see LICENSE in repository root)
 * Location: /app/tools/custom/server_quarantine/index.php
 *
 * Register decommissioned server names. Names are blocked from reuse for
 * a configurable number of months (default: 7).
 *
 * Features:
 *   - English interface with gettext wrappers for future i18n
 *   - Configurable quarantine period via settings modal
 *   - Conflict detection at registration time (with clickable links)
 *   - Settings stored in `server_quarantine_settings` table
 *   - Dark-theme UI matching phpIPAM's default look
 * ============================================================================
 */

# Auth check - user must be logged in
$User->check_user_session();

# --- Load settings from DB ---------------------------------------------------
# Default value in case settings table does not exist yet
$QUARANTINE_MONTHS = 7;

try {
    $setting = $Database->getObjectQuery(
        'server_quarantine_settings',
        'SELECT `setting_value` FROM `server_quarantine_settings` WHERE `setting_key` = ? LIMIT 1',
        ['quarantine_months']
    );
    if ($setting && is_numeric($setting->setting_value)) {
        $QUARANTINE_MONTHS = (int)$setting->setting_value;
        // Safety bounds: 1 to 120 months
        if ($QUARANTINE_MONTHS < 1)   $QUARANTINE_MONTHS = 1;
        if ($QUARANTINE_MONTHS > 120) $QUARANTINE_MONTHS = 120;
    }
} catch (Exception $e) {
    // Table may not exist yet (fresh install, first visit)
    // Use default and continue
}

# Load conflict-checking helper
require_once(dirname(__FILE__) . '/conflicts.php');

# --- Handle POST actions -----------------------------------------------------
$feedback = null;
$feedback_type = null;
$pending_confirmation = null;  // Array with data if we need to show confirm screen

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Add new server name
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $server_name = trim($_POST['server_name'] ?? '');
        $note        = trim($_POST['note'] ?? '');
        $confirmed   = isset($_POST['confirmed']) && $_POST['confirmed'] === '1';

        if ($server_name === '') {
            $feedback = _('Server name cannot be empty');
            $feedback_type = 'danger';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{1,128}$/', $server_name)) {
            $feedback = _('Invalid characters in server name (allowed: A-Z, 0-9, dot, underscore, dash)');
            $feedback_type = 'danger';
        } else {
            // Check for conflicts in ipaddresses and devices (unless already confirmed)
            $conflicts = $confirmed ? ['ips' => [], 'devices' => []]
                                    : server_quarantine_find_conflicts($server_name, $Database);

            $has_conflicts = !empty($conflicts['ips']) || !empty($conflicts['devices']);

            if ($has_conflicts) {
                // Show confirmation screen - don't insert yet
                $pending_confirmation = [
                    'server_name' => $server_name,
                    'note'        => $note,
                    'conflicts'   => $conflicts,
                ];
            } else {
                // No conflicts (or confirmed) - proceed with insert
                try {
                    $now     = new DateTime();
                    $expires = clone $now;
                    $expires->modify("+{$QUARANTINE_MONTHS} months");

                    $values = [
                        'server_name'   => $server_name,
                        'registered_at' => $now->format('Y-m-d H:i:s'),
                        'expires_at'    => $expires->format('Y-m-d H:i:s'),
                        'registered_by' => $User->user->username ?? null,
                        'note'          => $note !== '' ? $note : null,
                    ];
                    $Database->insertObject('server_quarantine', $values);

                    $feedback = sprintf(_('Server name "%s" registered, available from %s'),
                        htmlspecialchars($server_name),
                        $expires->format('d-m-Y'));
                    $feedback_type = 'success';
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), '1062') !== false) {
                        $feedback = sprintf(_('Server name "%s" is already in the list'), htmlspecialchars($server_name));
                    } else {
                        $feedback = _('Save failed: ') . htmlspecialchars($e->getMessage());
                    }
                    $feedback_type = 'danger';
                }
            }
        }
    }

    // Delete entry
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $Database->deleteObject('server_quarantine', $id);
                $feedback = _('Entry removed');
                $feedback_type = 'success';
            } catch (Exception $e) {
                $feedback = _('Delete failed: ') . htmlspecialchars($e->getMessage());
                $feedback_type = 'danger';
            }
        }
    }

    // Update settings
    if (isset($_POST['action']) && $_POST['action'] === 'save_settings') {
        $new_months = (int)($_POST['quarantine_months'] ?? 0);
        if ($new_months < 1 || $new_months > 120) {
            $feedback = _('Quarantine period must be between 1 and 120 months');
            $feedback_type = 'danger';
        } else {
            try {
                // UPSERT: update existing or insert new
                $Database->runQuery(
                    'INSERT INTO `server_quarantine_settings` (`setting_key`, `setting_value`)
                     VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)',
                    ['quarantine_months', (string)$new_months]
                );
                $QUARANTINE_MONTHS = $new_months;
                $feedback = sprintf(_('Quarantine period set to %d months. Existing entries keep their original expiry date.'), $new_months);
                $feedback_type = 'success';
            } catch (Exception $e) {
                $feedback = _('Failed to save settings: ') . htmlspecialchars($e->getMessage());
                $feedback_type = 'danger';
            }
        }
    }
}

# --- Fetch entries (sorted by soonest-free first) ----------------------------
$entries = [];
try {
    $entries = $Database->getObjectsQuery(
        'server_quarantine',
        'SELECT * FROM `server_quarantine` ORDER BY `expires_at` ASC'
    );
} catch (Exception $e) {
    $feedback = _('Database error: table `server_quarantine` may not exist. Run server_quarantine.sql.');
    $feedback_type = 'danger';
}

# --- Helpers -----------------------------------------------------------------

/**
 * Calculate time remaining between now and expiry date.
 */
function sq_time_remaining($expires_at_str) {
    $expires = new DateTime($expires_at_str);
    $now     = new DateTime();
    $expired = $expires <= $now;

    if ($expired) {
        return ['expired' => true, 'label' => _('Available'), 'class' => 'success'];
    }

    $diff = $now->diff($expires);
    if ($diff->y > 0) {
        $label = sprintf('%d y %d m', $diff->y, $diff->m);
    } elseif ($diff->m > 0) {
        $label = sprintf('%d ' . _('mo') . ' %d ' . _('d'), $diff->m, $diff->d);
    } elseif ($diff->d > 0) {
        $label = sprintf('%d ' . _('d') . ' %d ' . _('h'), $diff->d, $diff->h);
    } else {
        $label = sprintf('%d ' . _('h') . ' %d ' . _('m'), $diff->h, $diff->i);
    }
    return ['expired' => false, 'label' => $label, 'class' => 'warning'];
}

/** Progress of quarantine period as percentage 0-100. */
function sq_progress($registered_at_str, $expires_at_str) {
    $start = (new DateTime($registered_at_str))->getTimestamp();
    $end   = (new DateTime($expires_at_str))->getTimestamp();
    $now   = time();
    if ($end <= $start) return 100;
    $pct = (($now - $start) / ($end - $start)) * 100;
    return max(0, min(100, (int)$pct));
}

/** Statistics for the header. */
$count_active    = 0;
$count_available = 0;
foreach ($entries as $e) {
    if (sq_time_remaining($e->expires_at)['expired']) $count_available++;
    else $count_active++;
}
?>

<h4 style="display:inline-block;">
    <i class="fa fa-hourglass-half"></i> <?php print _('Server Name Quarantine'); ?>
</h4>

<!-- Settings button (top right) -->
<button type="button" class="btn btn-sm btn-default pull-right" data-toggle="modal" data-target="#sqSettingsModal">
    <i class="fa fa-cog"></i> <?php print _('Settings'); ?>
</button>

<hr style="clear:both;">

<p class="text-muted">
    <?php printf(_('Decommissioned server names are blocked from reuse for %d months.'), $QUARANTINE_MONTHS); ?>
</p>

<!-- Feedback from action -->
<?php if ($feedback): ?>
    <div class="alert alert-<?php print htmlspecialchars($feedback_type); ?>" style="margin-top:10px;">
        <?php print $feedback; ?>
    </div>
<?php endif; ?>

<!-- Statistics bar -->
<div class="row" style="margin-bottom:15px;">
    <div class="col-md-4">
        <div class="well well-sm" style="margin-bottom:0;">
            <i class="fa fa-clock-o" style="color:#f0ad4e;"></i>
            <strong style="color:#333;"><?php print _('In quarantine'); ?>:</strong>
            <span style="color:#333;"><?php print $count_active; ?></span>
        </div>
    </div>
    <div class="col-md-4">
        <div class="well well-sm" style="margin-bottom:0;">
            <i class="fa fa-check-circle" style="color:#5cb85c;"></i>
            <strong style="color:#333;"><?php print _('Available'); ?>:</strong>
            <span style="color:#333;"><?php print $count_available; ?></span>
        </div>
    </div>
    <div class="col-md-4">
        <div class="well well-sm" style="margin-bottom:0;">
            <i class="fa fa-database" style="color:#777;"></i>
            <strong style="color:#333;"><?php print _('Total'); ?>:</strong>
            <span style="color:#333;"><?php print count($entries); ?></span>
        </div>
    </div>
</div>

<?php if ($pending_confirmation): ?>
    <!-- ================================================================
         Conflict confirmation screen: shown when user tried to register
         a name that still has active references elsewhere in phpIPAM.
         ================================================================ -->
    <div class="panel panel-warning" style="margin-bottom:20px; background:#3a5068; border-color:#f0ad4e;">
        <div class="panel-heading" style="background:#f0ad4e; color:#2b3e50; border-color:#e08e0b;">
            <h4 class="panel-title" style="margin:0; color:#2b3e50;">
                <i class="fa fa-exclamation-triangle"></i>
                <?php printf(_('Server name "%s" is still in use'),
                    htmlspecialchars($pending_confirmation['server_name'])); ?>
            </h4>
        </div>
        <div class="panel-body" style="background:#3a5068; color:#e0e0e0;">
            <p>
                <?php print _('This name is currently registered in phpIPAM at the following locations. Review the references below before quarantining this name.'); ?>
            </p>

            <?php if (!empty($pending_confirmation['conflicts']['ips'])): ?>
                <h5 style="color:#fff;"><i class="fa fa-sitemap"></i>
                    <?php printf(_('%d IP address(es)'),
                        count($pending_confirmation['conflicts']['ips'])); ?>
                </h5>
                <table class="table table-condensed table-hover" style="margin-bottom:15px; color:#e0e0e0;">
                    <thead><tr class="th">
                        <th><?php print _('IP address'); ?></th>
                        <th><?php print _('Hostname'); ?></th>
                        <th><?php print _('Subnet'); ?></th>
                        <th><?php print _('Section'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($pending_confirmation['conflicts']['ips'] as $ip):
                        $ip_fmt = server_quarantine_format_ip($ip->ip_addr, $Subnets ?? null);
                        $url    = create_link('subnets', $ip->sectionId, $ip->subnetId, 'address-details', $ip->id);
                    ?>
                        <tr>
                            <td>
                                <a href="<?php print $url; ?>" target="_blank">
                                    <?php print htmlspecialchars($ip_fmt); ?>
                                    <i class="fa fa-external-link" style="font-size:10px;margin-left:4px;"></i>
                                </a>
                            </td>
                            <td><?php print htmlspecialchars($ip->hostname ?? ''); ?></td>
                            <td><?php print htmlspecialchars($ip->subnet_desc ?? '-'); ?></td>
                            <td><?php print htmlspecialchars($ip->section_name ?? '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if (!empty($pending_confirmation['conflicts']['devices'])): ?>
                <h5 style="color:#fff;"><i class="fa fa-desktop"></i>
                    <?php printf(_('%d device(s)'),
                        count($pending_confirmation['conflicts']['devices'])); ?>
                </h5>
                <table class="table table-condensed table-hover" style="margin-bottom:15px; color:#e0e0e0;">
                    <thead><tr class="th">
                        <th><?php print _('Hostname'); ?></th>
                        <th><?php print _('IP address'); ?></th>
                        <th><?php print _('Description'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($pending_confirmation['conflicts']['devices'] as $dev):
                        $url = create_link('tools', 'devices', $dev->id);
                    ?>
                        <tr>
                            <td>
                                <a href="<?php print $url; ?>" target="_blank">
                                    <?php print htmlspecialchars($dev->hostname); ?>
                                    <i class="fa fa-external-link" style="font-size:10px;margin-left:4px;"></i>
                                </a>
                            </td>
                            <td><?php print htmlspecialchars($dev->ip_addr ?? '-'); ?></td>
                            <td><?php print htmlspecialchars($dev->description ?? '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <!-- Confirm / cancel actions -->
            <form method="POST" action="" style="display:inline;">
                <input type="hidden" name="action"      value="add">
                <input type="hidden" name="confirmed"   value="1">
                <input type="hidden" name="server_name" value="<?php print htmlspecialchars($pending_confirmation['server_name']); ?>">
                <input type="hidden" name="note"        value="<?php print htmlspecialchars($pending_confirmation['note']); ?>">
                <button type="submit" class="btn btn-warning"
                        onclick="return confirm('<?php print _('Are you sure you want to register this name despite the active references?'); ?>');">
                    <i class="fa fa-check"></i>
                    <?php print _('Yes, register anyway'); ?>
                </button>
            </form>
            <a href="?page=tools&section=server_quarantine" class="btn btn-default">
                <i class="fa fa-times"></i> <?php print _('Cancel'); ?>
            </a>
        </div>
    </div>
<?php else: ?>
<!-- Form: new registration -->
<form method="POST" action="" class="form-inline" style="margin-bottom:20px;">
    <input type="hidden" name="action" value="add">
    <div class="form-group">
        <label for="server_name"><?php print _('Server name'); ?>:</label>
        <input type="text" class="form-control input-sm" id="server_name" name="server_name"
               placeholder="<?php print _('e.g. SRV-PROD-01'); ?>" required autofocus
               pattern="[A-Za-z0-9._\-]{1,128}"
               title="<?php print _('Only letters, digits, dot, underscore, dash'); ?>">
    </div>
    <div class="form-group">
        <label for="note"><?php print _('Note'); ?>:</label>
        <input type="text" class="form-control input-sm" id="note" name="note"
               placeholder="<?php print _('optional'); ?>" maxlength="255" size="30">
    </div>
    <button type="submit" class="btn btn-sm btn-default">
        <i class="fa fa-plus"></i> <?php print _('Register'); ?>
    </button>
</form>
<?php endif; ?>

<!-- Entries table -->
<?php if (empty($entries)): ?>
    <div class="alert alert-info">
        <i class="fa fa-info-circle"></i>
        <?php print _('No server names registered yet.'); ?>
    </div>
<?php else: ?>
    <table class="table table-striped table-hover table-condensed">
        <thead>
            <tr class="th">
                <th><?php print _('Server name'); ?></th>
                <th><?php print _('Decommissioned'); ?></th>
                <th><?php print _('Free on'); ?></th>
                <th><?php print _('Progress'); ?></th>
                <th><?php print _('Status'); ?></th>
                <th><?php print _('By'); ?></th>
                <th><?php print _('Note'); ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($entries as $e):
                $t         = sq_time_remaining($e->expires_at);
                $progress  = sq_progress($e->registered_at, $e->expires_at);
                $reg_date  = (new DateTime($e->registered_at))->format('d-m-Y');
                $exp_date  = (new DateTime($e->expires_at))->format('d-m-Y');
            ?>
            <tr>
                <td><strong><?php print htmlspecialchars($e->server_name); ?></strong></td>
                <td><?php print $reg_date; ?></td>
                <td><?php print $exp_date; ?></td>
                <td style="min-width:120px;">
                    <div class="progress" style="margin-bottom:0;height:10px;">
                        <div class="progress-bar progress-bar-<?php print $t['class']; ?>"
                             role="progressbar"
                             style="width:<?php print $progress; ?>%;"
                             aria-valuenow="<?php print $progress; ?>"
                             aria-valuemin="0" aria-valuemax="100">
                        </div>
                    </div>
                </td>
                <td>
                    <?php if ($t['expired']): ?>
                        <span class="label label-success">
                            <i class="fa fa-check"></i> <?php print $t['label']; ?>
                        </span>
                    <?php else: ?>
                        <span class="label label-warning">
                            <i class="fa fa-clock-o"></i> <?php print $t['label']; ?>
                        </span>
                    <?php endif; ?>
                </td>
                <td><?php print htmlspecialchars($e->registered_by ?? '-'); ?></td>
                <td><?php print htmlspecialchars($e->note ?? ''); ?></td>
                <td>
                    <form method="POST" action="" style="display:inline;"
                          onsubmit="return confirm('<?php print _('Are you sure you want to delete this entry?'); ?>');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php print (int)$e->id; ?>">
                        <button type="submit" class="btn btn-xs btn-default"
                                title="<?php print _('Delete'); ?>">
                            <i class="fa fa-times text-danger"></i>
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<!-- Settings modal -->
<div class="modal fade" id="sqSettingsModal" tabindex="-1" role="dialog" aria-labelledby="sqSettingsLabel">
    <div class="modal-dialog" role="document">
        <form method="POST" action="">
            <input type="hidden" name="action" value="save_settings">
            <div class="modal-content">
                <div class="modal-header" style="background:#2b3e50; color:#fff; border-bottom:1px solid #1a2530;">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true" style="color:#fff; text-shadow:none; opacity:0.8;">&times;</span>
                    </button>
                    <h4 class="modal-title" id="sqSettingsLabel" style="color:#fff;">
                        <i class="fa fa-cog"></i> <?php print _('Server Quarantine Settings'); ?>
                    </h4>
                </div>
                <div class="modal-body" style="background:#3a5068; color:#e0e0e0;">
                    <div class="form-group">
                        <label for="quarantine_months" style="color:#fff;"><?php print _('Quarantine period (months)'); ?>:</label>
                        <input type="number" class="form-control" id="quarantine_months"
                               name="quarantine_months" min="1" max="120"
                               value="<?php print $QUARANTINE_MONTHS; ?>" required>
                        <p class="help-block" style="margin-top:8px; color:#c0c0c0;">
                            <i class="fa fa-info-circle text-info"></i>
                            <?php print _('The number of months a decommissioned server name is blocked from reuse. Must be between 1 and 120.'); ?>
                        </p>
                        <p class="help-block" style="color:#c0c0c0;">
                            <i class="fa fa-exclamation-triangle text-warning"></i>
                            <?php print _('Note: changing this value only affects newly registered names. Existing entries keep their original expiry date.'); ?>
                        </p>
                    </div>
                </div>
                <div class="modal-footer" style="background:#2b3e50; border-top:1px solid #1a2530;">
                    <button type="button" class="btn btn-default" data-dismiss="modal">
                        <?php print _('Cancel'); ?>
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-save"></i> <?php print _('Save'); ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
