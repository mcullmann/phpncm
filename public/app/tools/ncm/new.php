<?php

/**
 * NCM: select service and devices, preview, run
 */

$NCM = new NCM($Database);
$csrf = $User->Crypto->csrf_session_token();

try {
    $services = $NCM->service_options();
    $modules = $NCM->module_options();
    $ncm_devices = $NCM->fetch_ncm_devices();
} catch (Throwable $e) {
    $Result->die('danger', _('NCM modules could not be loaded').': '.escape_input($e->getMessage()));
}

print '<h4>'._('Network configuration').'</h4><hr>';
print "<p class='text-muted'>"._('Choose a service and the devices, check the preview, then run it. Devices are configured one after the other; the configuration is saved on each device after a successful change.').'</p>';
?>

<form id="ncm-form" autocomplete="off">
<input type="hidden" name="csrf_cookie" value="<?php print $csrf; ?>">

<table class="table table-noborder table-condensed" style="width:auto;">
<tr>
    <th style="padding-right:20px;"><?php print _('Service'); ?></th>
    <td>
        <select name="service" class="form-control input-sm input-w-auto" id="ncm-service">
            <option value=""><?php print _('Select service'); ?></option>
            <?php foreach ($services as $id => $label) {
                print '<option value="'.escape_input($id).'">'.escape_input($label).' ('.escape_input($id).')</option>';
            } ?>
        </select>
    </td>
</tr>
</table>

<h4><?php print _('Devices'); ?></h4>
<?php if ($ncm_devices === []) {
    $Result->show('info', _('No device has an NCM module yet. Use "Identify device" or "Manage NCM" on a device first.'), false);
} else { ?>
<table class="table table-striped table-condensed table-top" id="ncm-devices" style="width:auto;">
<thead>
<tr>
    <th><input type="checkbox" id="ncm-all"></th>
    <th><?php print _('Hostname'); ?></th>
    <th><?php print _('IP address'); ?></th>
    <th><?php print _('Module'); ?></th>
    <th><?php print _('Firmware'); ?></th>
    <th><?php print _('Protocol'); ?></th>
    <th><?php print _('Login'); ?></th>
</tr>
</thead>
<tbody>
<?php foreach ($ncm_devices as $d) {
    $module = unescape_input($d->ncm_module);
    $login = ! is_blank($d->ncm_username) && ! is_blank($d->ncm_secret);
    print '<tr>';
    print "<td><input type='checkbox' class='ncm-device' name='devices[]' value='".(int) $d->id."'></td>";
    print "<td><a href='".create_link('tools', 'devices', $d->id)."'>".$d->hostname.'</a></td>';
    print '<td>'.$d->ip_addr.'</td>';
    print '<td>'.escape_input($modules[$module] ?? $module).'</td>';
    print '<td>'.(is_blank($d->ncm_firmware) ? "<span class='text-muted'>?</span>" : $d->ncm_firmware).'</td>';
    print '<td>'.($d->ncm_protocol === 'rest' ? 'REST' : 'SSH').'</td>';
    print '<td>'.($login ? "<i class='fa fa-check text-success'></i>" : "<span class='text-danger'>"._('missing').'</span>').'</td>';
    print '</tr>';
} ?>
</tbody>
</table>
<?php } ?>

<h4><?php print _('Parameters'); ?></h4>
<div id="ncm-params"><span class="text-muted"><?php print _('Select a service first'); ?></span></div>

<div style="margin-top:15px;">
    <button type="button" class="btn btn-sm btn-default" id="ncm-preview-btn"><i class="fa fa-eye"></i> <?php print _('Preview'); ?></button>
</div>
</form>

<div id="ncm-preview" style="margin-top:20px;"></div>

<?php
// recent runs
$runs = $Database->getObjectsQuery('ncm_runs', 'SELECT r.*, u.real_name, (SELECT COUNT(*) FROM ncm_run_devices d WHERE d.run_id = r.id) AS devices FROM `ncm_runs` r LEFT JOIN `users` u ON u.id = r.user_id ORDER BY r.id DESC LIMIT 20');
print "<h4 style='margin-top:30px;'>"._('Recent runs').'</h4><hr>';
if (! is_array($runs) || $runs === []) {
    print "<span class='text-muted'>"._('No runs yet').'</span>';
} else {
    $labels = ['queued' => 'default', 'running' => 'info', 'done' => 'success', 'failed' => 'danger'];
    print "<table class='table table-striped table-condensed table-top' style='width:auto;'>";
    print '<tr><th>#</th><th>'._('Service').'</th><th>'._('Devices').'</th><th>'._('User').'</th><th>'._('Created').'</th><th>'._('Status').'</th></tr>';
    foreach ($runs as $r) {
        print '<tr>';
        print "<td><a href='".create_link('tools', 'ncm', $r->id)."'>".(int) $r->id.'</a></td>';
        print '<td>'.$r->service.'</td>';
        print '<td>'.(int) $r->devices.'</td>';
        print '<td>'.$r->real_name.'</td>';
        print '<td>'.$r->created.'</td>';
        print "<td><span class='label label-".($labels[$r->status] ?? 'default')."'>".$r->status.'</span></td>';
        print '</tr>';
    }
    print '</table>';
}
?>

<script>
$(function () {
    function selected () { return $('#ncm-form').serialize(); }
    function loadParams () {
        if ($('#ncm-service').val() === '') { return; }
        $('#ncm-preview').html('');
        $.post('app/tools/ncm/form-fields.php', selected(), function (data) { $('#ncm-params').html(data); })
            .fail(function (x) { showError(x.statusText); });
    }
    $('#ncm-service').change(loadParams);
    $('.ncm-device').change(function () { $('#ncm-preview').html(''); if ($('#ncm-service').val() !== '') { loadParams(); } });
    $('#ncm-all').change(function () { $('.ncm-device').prop('checked', $(this).is(':checked')).first().change(); });
    $('#ncm-form').on('change keyup', '#ncm-params :input', function () { $('#ncm-preview').html(''); });

    $('#ncm-preview-btn').click(function () {
        $('#ncm-preview').html('<i class="fa fa-spinner fa-spin"></i>');
        $.post('app/tools/ncm/preview.php', selected(), function (data) { $('#ncm-preview').html(data); })
            .fail(function (x) { showError(x.statusText); });
    });

    $(document).on('click', '#ncm-run-btn', function () {
        if (!$('#ncm-run-confirm').is(':checked')) { $('#ncm-run-result').html('<div class="alert alert-warning"><?php print escape_input(_('Please confirm first')); ?></div>'); return false; }
        $(this).prop('disabled', true);
        $.post('app/tools/ncm/run-start.php', selected(), function (data) {
            if (data && data.run) { window.location = data.url; }
            else { $('#ncm-run-result').html(data.error ? $('<div class="alert alert-danger">').text(data.error) : 'Error'); $('#ncm-run-btn').prop('disabled', false); }
        }, 'json').fail(function (x) { $('#ncm-run-result').html(x.responseText); $('#ncm-run-btn').prop('disabled', false); });
        return false;
    });
});
</script>
