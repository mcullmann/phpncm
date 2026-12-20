<?php

/**
 * Device details: NCM section (included from device-details.php)
 * $device is the escaped device row as array.
 */

// title
print '<tr>';
print " <td colspan='2'><h4 style='padding-top:20px;'>"._('Network configuration (NCM)').'</h4><hr></td>';
print '</tr>';

try {
    $ncm_modules = (new NCM($Database))->module_options();
} catch (Throwable $e) {
    $ncm_modules = [];
    print "<tr><td colspan='2'>";
    $Result->show('danger', _('NCM modules could not be loaded').': '.escape_input($e->getMessage()), false);
    print '</td></tr>';
}

$ncm_module = unescape_input($device['ncm_module'] ?? '');
$ncm_rows = [
    _('Module') => is_blank($ncm_module) ? "<span class='text-muted'>"._('Not set').'</span>' : escape_input($ncm_modules[$ncm_module] ?? $ncm_module.' ('._('missing').')'),
    _('Firmware') => is_blank($device['ncm_firmware'] ?? null) ? "<span class='text-muted'>/</span>" : $device['ncm_firmware'],
    _('Model') => is_blank($device['ncm_model'] ?? null) ? "<span class='text-muted'>/</span>" : $device['ncm_model'],
    _('Features') => is_blank($device['ncm_features'] ?? null) ? "<span class='text-muted'>/</span>" : $device['ncm_features'],
    _('Protocol') => ($device['ncm_protocol'] ?? 'ssh') === 'rest' ? 'REST API' : 'SSH (CLI)',
];

if ($User->is_admin(false)) {
    $ncm_rows[_('Username')] = is_blank($device['ncm_username'] ?? null) ? "<span class='text-muted'>/</span>" : escape_input($device['ncm_username']);
}
$ncm_rows[_('Password')] = is_blank($device['ncm_secret'] ?? null) ? "<span class='text-muted'>"._('not set').'</span>' : _('stored (encrypted)');
$ncm_rows[_('Identified')] = is_blank($device['ncm_identified'] ?? null) ? "<span class='text-muted'>"._('never').'</span>' : $device['ncm_identified'];

foreach ($ncm_rows as $ncm_label => $ncm_value) {
    print '<tr>';
    print ' <th>'.$ncm_label.'</th>';
    print ' <td>'.$ncm_value.'</td>';
    print '</tr>';
}
