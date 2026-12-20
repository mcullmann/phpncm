# Writing an NCM module

A module teaches phpIPAM NCM how to talk to one device family (e.g. "HPE Aruba AOS-S").
It is a single XML file, checked against `schema/module-2.xsd`. No PHP is needed.
The two bundled modules in `modules/` are complete examples.

Where modules are loaded from:

- `functions/ncm/modules/` (shipped with phpIPAM)
- every directory in `$ncm['module_dirs']` of `config.php` (your own modules, kept out of the code tree)

## Workflow

```sh
php functions/ncm/bin/ncm validate                 # schema + semantic checks of all modules
php functions/ncm/bin/ncm services                 # services of the catalog and who implements them
php functions/ncm/bin/ncm render my-module vlan.add --firmware=XY.16.10.0001 vlan_id=10 name=Office
php functions/ncm/bin/ncm test                     # runs all <test> fixtures
php functions/ncm/bin/ncm run 10.0.0.5 my-module vlan.add --user=admin vlan_id=10   # real device
```

Add `--modules=/path/to/dir` to include your own modules.
`ncm run` shows the preview, asks before it sends anything and writes a debug log
(`--log=file`). Send that log with a bug report; passwords are redacted.

## Structure

```xml
<module xmlns="urn:phpipam:ncm:module:2" schema="2" id="vendor-os" name="Vendor OS">
  <meta>…</meta>
  <identify>…</identify>
  <ssh>…</ssh>          <!-- optional, at least one of ssh / rest -->
  <rest>…</rest>        <!-- optional -->
  <service id="…">…</service>   <!-- one per supported catalog service -->
  <test …>…</test>              <!-- fixtures -->
</module>
```

`id` is lower case with dashes and never changes: it is stored per device.

### meta

`vendor`, `platform`, optional `description`, `author`. Add a `<tested model="…" firmware="…" protocol="ssh">note</tested>`
entry only after a run on real hardware. Reviewers rely on it.

### identify

Used by "Identify device". Only the standard values `sysObjectID.0` and `sysDescr.0` are read,
so no vendor MIB is needed.

| Element | Meaning |
|---|---|
| `<sysobjectid value="1.3.6.1.4.1.11.2.3.7.11."/>` | exact OID, or a prefix when it ends with `.` (several allowed) |
| `<sysdescr pattern="/…/"/>` | regex that must also match (optional, several = all must match) |
| `<firmware pattern="/revision (…)/"/>` | first capture group = firmware version |
| `<model pattern="/…/"/>` | first capture group = model / product number |
| `<feature name="poe" pattern="/PoE/i"/>` | device flag for conditions |

The firmware string is split into an optional letter prefix and numbers:
`KB.16.11.0010` → prefix `KB`, version `16.11.0010`. Firmware is read again before every run,
so a firmware update switches to the right commands automatically.

### ssh

| Element | Meaning |
|---|---|
| `<prompt pattern="/…/m"/>` | the device is ready for the next line; must match every mode (`SW#`, `SW(config)#`) |
| `<pager pattern="/-- MORE --/" answer=" "/>` | answered automatically and removed from output |
| `<login pattern="/Press any key/" answer="\n"/>` | banners after login |
| `<error pattern="/^Invalid input/m"/>` | output that means the command failed (several allowed) |
| `<session-start>`, `<config-enter>`, `<config-exit>`, `<save>`, `<logout>` | lists of `<cmd>` |

`<cmd expect="/log out \(y\/n\)/i" answer="y">logout</cmd>` answers a question;
`timeout="60"` gives a slow command more time.

A run stops at the first error. The configuration is then **not saved**, but config-exit and
logout still run. Services of kind `exec` (e.g. `config.show`) skip config mode and saving.

### rest

```xml
<rest>
  <api when="version >= 16.10">v8</api>   <!-- first match wins, becomes {api} -->
  <api when="version >= 16.01">v3</api>
  <base>/rest/{api}</base>
  <auth type="cookie">                     <!-- or basic -->
    <login method="POST" path="/login-sessions">
      <body>{"userName": "{username}", "password": "{password}"}</body>
    </login>
    <logout method="DELETE" path="/login-sessions"/>
  </auth>
</rest>
```

Logout always runs, also after an error (many switches allow only a few REST sessions).
The first HTTP status ≥ 400 stops the run.

### service

`id` must exist in `catalog/services.xml`; the catalog defines the parameters and their types,
so input is validated before a module sees it. A module may add device specific parameters:

```xml
<service id="dns.add">
  <param name="priority" type="int" min="1" max="4" default="1" required="true" label="Priority"/>
  <ssh>
    <cmd>ip dns server-address priority {priority} {ip}</cmd>
  </ssh>
  <rest>
    <request method="PUT" path="/dns">
      <body>{"server_{priority}": {"octets": "{ip}"}}</body>
    </request>
  </rest>
</service>
```

Several `<ssh>` or `<rest>` blocks with `when` conditions are variants; the first that matches
the device wins. Always end with a block **without** `when` as fallback, or the service is shown
as unsupported for unknown firmware.

Conditions: `version >= 16.08`, `prefix == KB`, `model != J9850A`, `feature poe`,
combined with `and`, `or`, `not`, parentheses.

`<map param="access" from="rw" to="manager"/>` translates catalog values to device words.
`to="!reason"` marks the value as unsupported on this device; the preview shows the reason.

## Templates

CLI lines use the bracket notation of vendor documentation:

- `{name}` placeholder; `{name|join:,}` for lists; `{name|upper}`, `{name|lower}`
- `[ … ]` optional part, only emitted when every placeholder inside has a value; can be nested;
  a line that ends up empty is dropped
- booleans render their own name when true (`[ {iburst}]` → ` iburst`), unless mapped
- `\[ \] \{ \} \\` for literal characters

REST bodies are JSON templates: `"{x}"` as a whole value keeps the type (number, boolean, list);
`"key?": …` is dropped when its placeholders are empty; keys may contain placeholders.

Never build quoting yourself around free text other than `"{name}"`: the catalog type `text`
already rejects quotes, backslashes and control characters, which is what makes this safe.

## Fixtures

Every service and protocol should have at least one `<test>`. They run in CI and show reviewers
exactly what is sent, without hardware:

```xml
<test name="vlan with name" service="vlan.add" protocol="ssh" firmware="KB.16.10.0010">
  <input name="vlan_id">10</input>
  <input name="name">Office</input>
  <expect>vlan 10</expect>
  <expect>name "Office"</expect>
  <expect>exit</expect>
</test>
<test name="vlan via rest" service="vlan.add" protocol="rest" firmware="YA.16.10.0003">
  <input name="vlan_id">10</input>
  <expect-request method="POST" path="/rest/v8/vlans">{"vlan_id": 10}</expect-request>
</test>
<test name="quote is rejected" service="vlan.add" protocol="ssh">
  <input name="vlan_id">10</input>
  <input name="name">x" evil</input>
  <expect-error>quotes</expect-error>
</test>
```

`<expect>` lists only the service lines (not login, config mode or save).
Add a test for every `when` branch and every `!reason` map.

## Exporters

After "Identify device", phpIPAM can hand the device to other systems. An exporter is a PHP
class implementing `PhpIpam\Ncm\Export\Exporter`; `PrtgExporter` is the example:

```php
$ncm['exporters'] = [
    'prtg' => [
        'class'       => PhpIpam\Ncm\Export\PrtgExporter::class,
        'url'         => 'https://prtg.example.org',
        'apitoken'    => '…',          // PRTG API key of a user with write access to the group
        'group_id'    => 2050,         // where new devices go
        'template_id' => 3001,         // device to clone (with its sensors)
        'templates'   => ['aruba-aos-cx' => 3002],   // optional per module
    ],
];
```

The PRTG exporter skips devices whose IP already exists, clones the template and resumes the new
device. Keep `config.php` readable only by the web server user, because it holds the token.
