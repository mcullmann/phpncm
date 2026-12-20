<?php

/**
 * NCM: execute a queued run. Called once by the run page; keeps running if the browser goes away.
 */

require __DIR__.'/common.php';

if (! is_numeric($POST->run)) {
    $Result->die('danger', _('Invalid ID'));
}

// do not block the status requests of the same session
session_write_close();
ignore_user_abort(true);
set_time_limit(0);

$started = $NCM->process_run((int) $POST->run);

$Log = new Logging($Database);
if ($started) {
    $run = $Database->getObject('ncm_runs', (int) $POST->run);
    $Log->write('NCM', sprintf('Run %d finished: %s', (int) $POST->run, $run->status), $run->status === 'done' ? 0 : 1, $User->user->username);
}
print $started ? 'started' : 'not queued';
