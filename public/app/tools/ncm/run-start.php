<?php

/**
 * NCM: store a run. The run page starts the execution.
 */

require __DIR__.'/common.php';

header('Content-Type: application/json');

[$service, $devices] = ncm_request_selection($NCM, $Result);
$input = ncm_request_input();

// validate once more, exactly like the preview
foreach ($devices as $d) {
    $p = $NCM->plan_device($d, $service, $input);
    if ($p['status'] === 'invalid') {
        print json_encode(['error' => $p['error']]);

        return;
    }
}

$run_id = $NCM->create_run($service, $input, $devices, (int) $User->user->id);

$Log = new Logging($Database);
$Log->write('NCM', sprintf('Run %d: %s on %d device(s) queued', $run_id, $service, count($devices)), 0, $User->user->username);

print json_encode(['run' => $run_id, 'url' => create_link('tools', 'ncm', $run_id)]);
