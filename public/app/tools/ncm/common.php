<?php

/**
 * Shared checks for the NCM ajax scripts.
 */

require_once __DIR__.'/../../../../functions/functions.php';

$Database = new Database_PDO;
$User = new User($Database);
$NCM = new NCM($Database);
$Result = new Result;

$User->check_user_session();
$User->is_admin(true);

if (! NCM::enabled($User->settings)) {
    $Result->die('danger', _('Module disabled'));
}
if ($User->Crypto->csrf_validate($POST->csrf_cookie) === false) {
    $Result->die('danger', _('Invalid CSRF cookie'));
}

/**
 * Service id and selected devices from the request.
 *
 * @return array{0: string, 1: array<int, object>}
 */
function ncm_request_selection(NCM $NCM, Result $Result)
{
    $service = (string) $GLOBALS['POST']->service;
    if (! array_key_exists($service, $NCM->service_options())) {
        $Result->die('danger', _('Please select a service'));
    }
    $ids = isset($_POST['devices']) && is_array($_POST['devices']) ? array_filter($_POST['devices'], 'is_numeric') : [];
    $devices = [];
    foreach ($NCM->fetch_ncm_devices() as $d) {
        if (in_array((string) $d->id, array_map('strval', $ids), true)) {
            $devices[] = $d;
        }
    }
    if ($devices === []) {
        $Result->die('danger', _('Please select at least one device'));
    }

    return [$service, $devices];
}

/**
 * Raw service input (not strip_tags'ed: the engine validates every value).
 *
 * @return array<string, string>
 */
function ncm_request_input()
{
    $input = [];
    foreach (isset($_POST['p']) && is_array($_POST['p']) ? $_POST['p'] : [] as $k => $v) {
        if (is_string($k) && is_string($v) && trim($v) !== '') {
            $input[$k] = $v;
        }
    }

    return $input;
}
