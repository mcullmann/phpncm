<?php

/**
 * NCM: result table of a run (polled by the run page)
 */

require __DIR__.'/common.php';

if (! is_numeric($POST->run)) {
    $Result->die('danger', _('Invalid ID'));
}
$run = $Database->getObject('ncm_runs', (int) $POST->run);
if (! is_object($run)) {
    $Result->die('danger', _('Invalid ID'));
}

include __DIR__.'/run-table.php';
