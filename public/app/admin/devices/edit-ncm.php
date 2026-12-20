<?php

/**
 *  Edit device NCM login and module
 ************************************/

/* functions */
require_once __DIR__.'/../../../../functions/functions.php';

// initialize user object
$Database = new Database_PDO;
$User = new User($Database);
$Admin = new Admin($Database);
$NCM = new NCM($Database);
$Result = new Result;

// verify that user is logged in
$User->check_user_session();
// device logins are admin only
$User->is_admin(true);

if (! NCM::enabled($User->settings)) {
    $Result->die('danger', _('NCM module disabled'), true);
}

// create csrf token
$csrf = $User->Crypto->csrf_session_token();

// ID must be numeric
if (! is_numeric($POST->switchid)) {
    $Result->die('danger', _('Invalid ID'), true);
}

// fetch device details
$device = $Admin->fetch_object('devices', 'id', $POST->switchid);
if ($device === false) {
    $Result->die('danger', _('Invalid ID'), true);
}

try {
    $modules = $NCM->module_options();
} catch (Throwable $e) {
    $Result->die('danger', escape_input($e->getMessage()), true);
}

$protocol = in_array($device->ncm_protocol, ['ssh', 'rest']) ? $device->ncm_protocol : 'ssh';
$has_secret = ! is_blank($device->ncm_secret);
?>

<!-- header -->
<div class="pHeader"><?php print _('Edit'); ?> <?php print _('device'); ?> NCM</div>

<!-- content -->
<div class="pContent">

    <form id="switchNCMEdit" autocomplete="off">
    <table class="table table-noborder table-condensed">

    <tr>
        <th colspan="2"><?php print $device->hostname.': '.$device->ip_addr; ?></th>
    </tr>
    <tr>
        <td colspan="2"><hr></td>
    </tr>

    <!-- module -->
    <tr>
        <td><?php print _('Module'); ?></td>
        <td>
            <select class="form-control input-sm" name="ncm_module">
                <option value=""><?php print _('Not set'); ?></option>
                <?php
                foreach ($modules as $id => $name) {
                    $selected = unescape_input($device->ncm_module) === $id ? 'selected' : '';
                    print '<option value="'.escape_input($id).'" '.$selected.'>'.escape_input($name).'</option>';
                }
?>
            </select>
            <span class="help-block"><?php print _('Set automatically by "Identify device" (SNMP)'); ?></span>
            <input type="hidden" name="device_id" value="<?php print $device->id; ?>">
            <input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">
        </td>
    </tr>

    <!-- firmware -->
    <tr>
        <td><?php print _('Firmware'); ?></td>
        <td>
            <input type="text" name="ncm_firmware" class="form-control input-sm" placeholder="KB.16.11.0010" value="<?php print $device->ncm_firmware; ?>">
        </td>
    </tr>

    <!-- protocol -->
    <tr>
        <td><?php print _('Protocol'); ?></td>
        <td>
            <select class="form-control input-sm input-w-auto" name="ncm_protocol">
                <option value="ssh" <?php print $protocol == 'ssh' ? 'selected' : ''; ?>>SSH (CLI)</option>
                <option value="rest" <?php print $protocol == 'rest' ? 'selected' : ''; ?>>REST API</option>
            </select>
        </td>
    </tr>

    <tr>
        <td colspan="2"><hr></td>
    </tr>

    <!-- username -->
    <tr>
        <td><?php print _('Username'); ?></td>
        <td>
            <input type="text" name="ncm_username" class="form-control input-sm" autocomplete="off" value="<?php print escape_input($device->ncm_username); ?>">
        </td>
    </tr>

    <!-- password: never sent back to the browser -->
    <tr>
        <td><?php print _('Password'); ?></td>
        <td>
            <input type="password" name="ncm_password" class="form-control input-sm" autocomplete="new-password" placeholder="<?php print $has_secret ? _('stored, leave empty to keep') : _('not set'); ?>">
            <?php if ($has_secret) { ?>
            <div class="checkbox" style="margin:5px 0 0 0;"><label><input type="checkbox" name="ncm_password_clear" value="1"> <?php print _('Remove stored password'); ?></label></div>
            <?php } ?>
            <span class="help-block"><?php print _('Stored encrypted. Use a dedicated switch account.'); ?></span>
        </td>
    </tr>

    <tr>
        <td colspan="2"><hr></td>
    </tr>

    <!-- ports -->
    <tr>
        <td><?php print _('SSH port'); ?></td>
        <td>
            <input type="number" name="ncm_ssh_port" class="form-control input-sm" placeholder="22" min="1" max="65535" value="<?php print $device->ncm_ssh_port; ?>">
        </td>
    </tr>
    <tr>
        <td><?php print _('REST port'); ?></td>
        <td>
            <input type="number" name="ncm_rest_port" class="form-control input-sm" placeholder="443" min="1" max="65535" value="<?php print $device->ncm_rest_port; ?>">
        </td>
    </tr>
    <tr>
        <td><?php print _('Verify TLS certificate'); ?></td>
        <td>
            <input type="checkbox" name="ncm_verify_tls" value="1" <?php print $device->ncm_verify_tls == '0' ? '' : 'checked'; ?>>
            <span class="help-block"><?php print _('Only switch off for lab devices with self signed certificates'); ?></span>
        </td>
    </tr>

    </table>
    </form>
</div>


<!-- footer -->
<div class="pFooter">
    <div class="btn-group">
        <button class="btn btn-sm btn-default hidePopups"><?php print _('Cancel'); ?></button>
        <button class="btn btn-sm btn-default btn-success" id="editSwitchNCMsubmit"><i class="fa fa-check"></i> <?php print _('Edit'); ?></button>
    </div>

    <!-- result -->
    <div class="switchNCMEditResult"></div>
</div>
