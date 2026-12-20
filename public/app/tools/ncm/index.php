<?php

/**
 * Network configuration (NCM): push services to devices
 */

// verify that user is logged in
$User->check_user_session();

if (! NCM::enabled($User->settings)) {
    $Result->die('danger', _('Module disabled'));
}
// running configuration on switches is admin only
$User->is_admin(true);

if (isset($GET->subnetId) && is_numeric($GET->subnetId)) {
    include __DIR__.'/run.php';
} else {
    include __DIR__.'/new.php';
}
