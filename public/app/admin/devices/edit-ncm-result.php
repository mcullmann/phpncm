<?php

/**
 * Edit device NCM login and module - result
 *********************************************/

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
    $Result->die('danger', _('NCM module disabled'));
}

if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

if (! is_numeric($POST->device_id)) {
    $Result->die('danger', _('Invalid ID'));
}

$device = $Admin->fetch_object('devices', 'id', $POST->device_id);
if ($device === false) {
    $Result->die('danger', _('Invalid device'));
}

// module must be one of the loaded modules
$module = (string) $POST->ncm_module;
if ($module !== '' && ! array_key_exists($module, $NCM->module_options())) {
    $Result->die('danger', _('Invalid module'));
}

if (! in_array($POST->ncm_protocol, ['ssh', 'rest'], true)) {
    $Result->die('danger', _('Invalid protocol'));
}

// firmware: letters, digits, dot, dash, underscore
$firmware = trim((string) $POST->ncm_firmware);
if ($firmware !== '' && ! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $firmware)) {
    $Result->die('danger', _('Invalid firmware version'));
}

foreach (['ncm_ssh_port', 'ncm_rest_port'] as $field) {
    $port = trim((string) $POST->{$field});
    if ($port !== '' && (! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535)) {
        $Result->die('danger', _('Invalid port'));
    }
}

// login data is read raw: strip_tags() of $POST would change passwords containing "<"
$username = isset($_POST['ncm_username']) && is_string($_POST['ncm_username']) ? trim($_POST['ncm_username']) : '';
$password = isset($_POST['ncm_password']) && is_string($_POST['ncm_password']) ? $_POST['ncm_password'] : '';
if ($username !== '' && (strlen($username) > 64 || preg_match('/[\x00-\x1F\x7F\s<>]/', $username))) {
    $Result->die('danger', _('Invalid username'));
}
if ($password !== '' && (strlen($password) > 128 || preg_match('/[\x00-\x1F\x7F]/', $password))) {
    $Result->die('danger', _('Invalid password'));
}

$values = [
    'id' => $device->id,
    'ncm_module' => $module === '' ? null : $module,
    'ncm_firmware' => $firmware === '' ? null : $firmware,
    'ncm_protocol' => $POST->ncm_protocol,
    'ncm_username' => $username === '' ? null : $username,
    'ncm_ssh_port' => is_blank($POST->ncm_ssh_port) ? null : (int) $POST->ncm_ssh_port,
    'ncm_rest_port' => is_blank($POST->ncm_rest_port) ? null : (int) $POST->ncm_rest_port,
    'ncm_verify_tls' => $POST->ncm_verify_tls == '1' ? 1 : 0,
];

// a manually changed module invalidates the SNMP derived model / features
if ($module !== unescape_input($device->ncm_module)) {
    $values['ncm_model'] = null;
    $values['ncm_features'] = null;
}

try {
    if ($password !== '') {
        $values['ncm_secret'] = $NCM->encrypt_secret($password);
    } elseif ($POST->ncm_password_clear == '1') {
        $values['ncm_secret'] = null;
    }
} catch (Throwable $e) {
    $Result->die('danger', $e->getMessage());
}

// the system log gets the values without the encrypted password
$values_log = $values;
if (array_key_exists('ncm_secret', $values_log)) {
    $values_log['ncm_secret'] = $values_log['ncm_secret'] === null ? 'removed' : 'changed';
}

if (! $Admin->object_modify('devices', 'edit', 'id', $values, $values_log)) {
    $Result->warn('danger', _('NCM edit failed').'!');
} else {
    $Result->warn('success', _('NCM edit successful').'!');
}
