<?php

/**
 * NCM: one run with live results
 */

$NCM = new NCM($Database);
$run = $Database->getObject('ncm_runs', (int) $GET->subnetId);
if (! is_object($run)) {
    $Result->die('danger', _('Invalid ID'));
}
$csrf = $User->Crypto->csrf_session_token();
$input = json_decode((string) $run->input, true) ?: [];

print "<a class='btn btn-sm btn-default' href='".create_link('tools', 'ncm')."'><i class='fa fa-angle-left'></i> "._('Network configuration').'</a>';
print '<h4>'._('Run').' #'.(int) $run->id.': '.$run->service.'</h4><hr>';

print "<table class='table table-noborder table-condensed' style='width:auto;'>";
print '<tr><th>'._('Created').'</th><td>'.$run->created.'</td></tr>';
print '<tr><th>'._('Finished').'</th><td>'.(is_blank($run->finished) ? '-' : $run->finished).'</td></tr>';
foreach ($input as $k => $v) {
    print '<tr><th>'.escape_input($k).'</th><td><code>'.escape_input(is_array($v) ? implode(', ', $v) : $v).'</code></td></tr>';
}
print '</table>';

print "<div id='ncm-run-table'>";
include __DIR__.'/run-table.php';
print '</div>';
?>
<script>
$(function () {
    var run = <?php print (int) $run->id; ?>, csrf = '<?php print $csrf; ?>';
    function refresh () {
        $.post('app/tools/ncm/run-status.php', {run: run, csrf_cookie: csrf}, function (data) {
            $('#ncm-run-table').html(data);
            var s = $('#ncm-run-status').data('status');
            if (s === 'queued' || s === 'running') { setTimeout(refresh, 2000); }
        });
    }
    if ($('#ncm-run-status').data('status') === 'queued') {
        $.post('app/tools/ncm/run-execute.php', {run: run, csrf_cookie: csrf}).always(refresh);
        setTimeout(refresh, 1000);
    } else if ($('#ncm-run-status').data('status') === 'running') {
        setTimeout(refresh, 2000);
    }
});
</script>
