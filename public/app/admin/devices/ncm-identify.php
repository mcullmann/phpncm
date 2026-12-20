<?php

/**
 *  Identify device for NCM via SNMP (sysObjectID + sysDescr)
 *************************************************************/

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
$User->check_module_permissions('devices', User::ACCESS_RW, true, true);

if (! NCM::enabled($User->settings)) {
    $Result->die('danger', _('NCM module disabled'), true);
}
if ($User->settings->enableSNMP != '1') {
    $Result->die('danger', _('SNMP module disabled'), true);
}

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'), true);
}

if (! is_numeric($POST->switchid)) {
    $Result->die('danger', _('Invalid ID'), true);
}

$device = $Admin->fetch_object('devices', 'id', $POST->switchid);
if ($device === false) {
    $Result->die('danger', _('Invalid ID'), true);
}

?>
<div class="pHeader"><?php print _('Identify device'); ?></div>
<div class="pContent">
<?php
try {
    $id = $NCM->identify($device);

    print "<table class='table table-noborder table-condensed'>";
    print '<tr><th>sysObjectID</th><td><code>'.escape_input($id['sysObjectID']).'</code></td></tr>';
    print '<tr><th>sysDescr</th><td>'.escape_input($id['sysDescr']).'</td></tr>';
    print "<tr><td colspan='2'><hr></td></tr>";
    if ($id['module'] === null) {
        print "<tr><td colspan='2'>";
        $Result->show('warning', _('No NCM module matches this device. You can still choose a module manually under "Manage NCM".'), false);
        print '</td></tr>';
    } else {
        $modules = $NCM->module_options();
        print '<tr><th>'._('Module').'</th><td>'.escape_input($modules[$id['module']] ?? $id['module']).'</td></tr>';
        print '<tr><th>'._('Firmware').'</th><td>'.escape_input($id['firmware'] ?? '-').'</td></tr>';
        print '<tr><th>'._('Model').'</th><td>'.escape_input($id['model'] ?? '-').'</td></tr>';
        print '<tr><th>'._('Features').'</th><td>'.escape_input($id['features'] === [] ? '-' : implode(', ', $id['features'])).'</td></tr>';
        print "<tr><td colspan='2'>";
        $Result->show('success', _('Device identified and saved'), false);
        print '</td></tr>';

        // hand the device to configured exporters (e.g. monitoring)
        try {
            $exports = $NCM->export_device($Database->getObject('devices', $device->id));
        } catch (Throwable $e) {
            $exports = [];
            print "<tr><td colspan='2'>";
            $Result->show('danger', _('Export configuration invalid').': '.escape_input($e->getMessage()), false);
            print '</td></tr>';
        }
        foreach ($exports as $name => $res) {
            print '<tr><th>'._('Export').' '.escape_input($name).'</th><td>';
            print "<span class='text-".($res->ok() ? 'success' : 'danger')."'>".escape_input($res->status).'</span> '.escape_input($res->message);
            print '</td></tr>';
        }
    }
    print '</table>';
} catch (Throwable $e) {
    $Result->show('danger', _('Identification failed').': '.escape_input(strip_tags(html_entity_decode($e->getMessage(), ENT_QUOTES))), false);
}
?>
</div>
<div class="pFooter">
    <button class="btn btn-sm btn-default hidePopupsReload"><?php print _('Close'); ?></button>
</div>
