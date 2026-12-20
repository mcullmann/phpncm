<?php

/**
 * NCM: preview of the commands / requests per device. Nothing is sent.
 */

require __DIR__.'/common.php';

[$service, $devices] = ncm_request_selection($NCM, $Result);
$input = ncm_request_input();

$runnable = 0;
$invalid = null;

print '<h4>'._('Preview').'</h4><hr>';
print "<table class='table table-condensed table-top'>";
print '<tr><th>'._('Device').'</th><th>'._('Protocol').'</th><th>'._('Will send').'</th></tr>';
foreach ($devices as $d) {
    $p = $NCM->plan_device($d, $service, $input);
    if ($p['status'] === 'invalid') {
        $invalid = $p['error'];
        break;
    }
    print '<tr>';
    print '<td><strong>'.$d->hostname.'</strong><br><span class="text-muted">'.$d->ip_addr.'</span></td>';
    print '<td>'.($p['protocol'] === null ? '-' : strtoupper($p['protocol'])).'</td>';
    print '<td>';
    if ($p['plan'] !== null) {
        print "<pre style='margin:0;max-height:300px;overflow:auto;'>".escape_input($p['plan']->toText()).'</pre>';
    }
    if ($p['status'] === 'queued') {
        $runnable++;
    } else {
        print "<span class='text-warning'><i class='fa fa-exclamation-triangle'></i> "._('Skipped').': '.escape_input($p['error']).'</span>';
    }
    print '</td>';
    print '</tr>';
}
print '</table>';

if ($invalid !== null) {
    $Result->show('danger', escape_input($invalid), false);

    return;
}

if ($runnable === 0) {
    $Result->show('warning', _('None of the selected devices can run this service'), false);

    return;
}

$kind = $NCM->engine()->catalog->get($service)->kind;
?>
<div class="well well-sm" style="margin-top:10px;">
    <div class="checkbox" style="margin-top:0;">
        <label><input type="checkbox" id="ncm-run-confirm">
        <?php print $kind === 'config'
            ? sprintf(_('I checked the preview: change and save the configuration on %d device(s)'), $runnable)
            : sprintf(_('Run on %d device(s)'), $runnable); ?></label>
    </div>
    <button type="button" class="btn btn-sm btn-success" id="ncm-run-btn"><i class="fa fa-play"></i> <?php print _('Run'); ?></button>
    <div id="ncm-run-result" style="margin-top:10px;"></div>
</div>
