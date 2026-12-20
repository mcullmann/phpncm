<?php

/**
 * NCM: per device results of $run (included)
 */

$labels = ['queued' => 'default', 'running' => 'info', 'ok' => 'success', 'failed' => 'danger', 'skipped' => 'warning', 'done' => 'success'];
$csrf = $User->Crypto->csrf_session_token();

print "<div id='ncm-run-status' data-status='".$run->status."'>";
print '<p>'._('Status').": <span class='label label-".($labels[$run->status] ?? 'default')."'>".$run->status.'</span>';
if ($run->status === 'running' || $run->status === 'queued') {
    print " <i class='fa fa-spinner fa-spin'></i>";
}
print '</p>';

print "<table class='table table-condensed table-top'>";
print '<tr><th>'._('Device').'</th><th>'._('Protocol').'</th><th>'._('Status').'</th><th>'._('Result').'</th><th></th></tr>';
foreach ($NCM->fetch_run_devices($run->id) as $r) {
    print '<tr>';
    print '<td><strong>'.($r->hostname ?? '#'.(int) $r->device_id).'</strong><br><span class="text-muted">'.$r->ip_addr.'</span></td>';
    print '<td>'.strtoupper($r->protocol).'</td>';
    print "<td><span class='label label-".($labels[$r->status] ?? 'default')."'>".$r->status.'</span>';
    if ($r->saved == 1) {
        print "<br><span class='text-muted'>"._('saved').'</span>';
    }
    print '</td>';
    print '<td>';
    if (! is_blank($r->error)) {
        print "<span class='text-danger'>".escape_input($r->error).'</span>';
    }
    if (! is_blank($r->output) && trim($r->output) !== '') {
        print "<pre style='max-height:400px;overflow:auto;'>".escape_input($r->output).'</pre>';
    }
    if (! is_blank($r->plan)) {
        print "<details><summary class='text-muted'>"._('Commands').'</summary>';
        print "<pre style='max-height:300px;overflow:auto;'>".escape_input($r->plan).'</pre></details>';
    }
    print '</td>';
    print '<td>';
    if (! is_blank($r->transcript)) {
        print "<form method='post' action='app/tools/ncm/run-log.php' target='_blank' style='margin:0;'>";
        print "<input type='hidden' name='csrf_cookie' value='".$csrf."'><input type='hidden' name='id' value='".(int) $r->id."'>";
        print "<button class='btn btn-xs btn-default'><i class='fa fa-download'></i> "._('Debug log').'</button></form>';
    }
    print '</td>';
    print '</tr>';
}
print '</table>';
print '</div>';
