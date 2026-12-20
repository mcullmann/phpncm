<?php

/**
 * Executes queued NCM runs.
 *
 * The web page starts a run itself; this script is the fallback for runs that
 * were never started (browser closed right after "Run") and for cron setups.
 *
 *   php functions/scripts/ncm_worker.php            all runs queued for more than 60 seconds
 *   php functions/scripts/ncm_worker.php <run id>   one run
 *
 * cron example: * * * * * www-data php /var/www/phpipam/functions/scripts/ncm_worker.php
 */

// script can only be run from cli
if (PHP_SAPI != 'cli') {
    exit('This script can only be run from cli!');
}

require_once __DIR__.'/../functions.php';

$Database = new Database_PDO;
$Tools = new Tools($Database);
$NCM = new NCM($Database);

if (! NCM::enabled($Tools->get_settings())) {
    exit("NCM is disabled\n");
}

if (isset($argv[1])) {
    if (! ctype_digit($argv[1])) {
        exit("Usage: ncm_worker.php [run id]\n");
    }
    $ids = [(int) $argv[1]];
} else {
    $rows = $Database->getObjectsQuery('ncm_runs', "SELECT `id` FROM `ncm_runs` WHERE `status` = 'queued' AND `created` < NOW() - INTERVAL 60 SECOND ORDER BY `id`");
    $ids = array_map(static fn ($r) => (int) $r->id, is_array($rows) ? $rows : []);
}

foreach ($ids as $id) {
    if ($NCM->process_run($id)) {
        $run = $Database->getObject('ncm_runs', $id);
        print "run $id: $run->status\n";
        (new Logging($Database))->write('NCM', sprintf('Run %d finished: %s (worker)', $id, $run->status), $run->status === 'done' ? 0 : 1, 'cli');
    } else {
        print "run $id: not queued\n";
    }
}
