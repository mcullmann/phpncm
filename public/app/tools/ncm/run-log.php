<?php

/**
 * NCM: download the debug log (transcript) of one device of a run. Passwords are redacted in it.
 */

require __DIR__.'/common.php';

if (! is_numeric($POST->id)) {
    $Result->die('danger', _('Invalid ID'));
}
$row = $Database->getObject('ncm_run_devices', (int) $POST->id);
if (! is_object($row)) {
    $Result->die('danger', _('Invalid ID'));
}
$device = $Database->getObject('devices', $row->device_id);
$name = preg_replace('/[^A-Za-z0-9_.-]/', '_', is_object($device) ? unescape_input($device->hostname) : 'device'.$row->device_id);

header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="ncm-run'.(int) $row->run_id.'-'.$name.'.log"');
header('X-Content-Type-Options: nosniff');
print (string) $row->transcript;
