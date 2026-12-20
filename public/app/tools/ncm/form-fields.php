<?php

/**
 * NCM: form fields of a service (catalog parameters plus extras of the selected devices' modules)
 */

require __DIR__.'/common.php';

$service = (string) $POST->service;
if (! array_key_exists($service, $NCM->service_options())) {
    $Result->die('danger', _('Invalid service'));
}

// modules of the selected devices
$ids = isset($_POST['devices']) && is_array($_POST['devices']) ? array_map('strval', $_POST['devices']) : [];
$module_ids = [];
foreach ($NCM->fetch_ncm_devices() as $d) {
    $m = unescape_input($d->ncm_module);
    if (in_array((string) $d->id, $ids, true) && $NCM->engine()->modules->has($m)) {
        $module_ids[$m] = $m;
    }
}

$definition = $NCM->engine()->catalog->get($service);
$params = $NCM->engine()->parameters($service, array_values($module_ids));

if (! is_blank($definition->description)) {
    print "<p class='text-muted'>".escape_input($definition->description).'</p>';
}
if ($params === []) {
    print "<span class='text-muted'>"._('This service has no parameters').'</span>';

    return;
}

print "<table class='table table-noborder table-condensed' style='width:auto;'>";
foreach ($params as $name => $p) {
    $field = 'p['.escape_input($name).']';
    $label = escape_input($p->label ?? $name).($p->required ? ' *' : '');
    $default = $p->default ?? '';

    print '<tr>';
    print "<th style='padding-right:20px;'>".$label.'</th>';
    print '<td>';
    switch ($p->type) {
        case 'bool':
            print "<input type='hidden' name='".$field."' value='false'>";
            print "<input type='checkbox' name='".$field."' value='true' ".(filter_var($default, FILTER_VALIDATE_BOOLEAN) ? 'checked' : '').'>';
            break;
        case 'enum':
            print "<select name='".$field."' class='form-control input-sm input-w-auto'>";
            if (! $p->required && $default === '') {
                print "<option value=''></option>";
            }
            foreach ($p->values as $v) {
                print "<option value='".escape_input($v)."' ".($v === $default ? 'selected' : '').'>'.escape_input($v).'</option>';
            }
            print '</select>';
            break;
        case 'int':
            print "<input type='number' name='".$field."' class='form-control input-sm input-w-auto' value='".escape_input($default)."'".($p->min !== null ? " min='$p->min'" : '').($p->max !== null ? " max='$p->max'" : '').'>';
            break;
        default:
            $hint = $p->type === 'list' ? _('several values separated by comma') : $p->type;
            print "<input type='text' name='".$field."' class='form-control input-sm' style='min-width:300px;' value='".escape_input($default)."' placeholder='".escape_input($hint)."'".($p->maxLength !== null ? " maxlength='$p->maxLength'" : '').'>';
    }
    if (! is_blank($p->description)) {
        print "<span class='help-block'>".escape_input($p->description).'</span>';
    }
    print '</td>';
    print '</tr>';
}
print '</table>';
