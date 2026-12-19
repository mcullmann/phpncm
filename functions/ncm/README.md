# phpIPAM NCM (Network Configuration Manager)

Vendor independent configuration of network devices from phpIPAM.
The user picks a **service** (e.g. `vlan.add`) and fills in typed parameters once;
per-device **modules** translate this into the commands or REST calls of each
device family and firmware.

Status: work in progress. Engine and modules (AOS-S, AOS-CX) are done and tested
without hardware; transport (SSH/REST) and the phpIPAM UI follow.

## Layout

| Path | Content |
| --- | --- |
| `catalog/services.xml` | Service catalog: every service and its typed parameters, defined once |
| `modules/*.xml` | Device modules (schema 2) |
| `schema/` | XSD for catalog and modules |
| `src/` | Engine (namespace `PhpIpam\Ncm`), no phpIPAM dependency |
| `bin/ncm` | Command line tool |
| `tests/` | PHPUnit tests, including all module fixtures |

## How it works

```
input ──► InputValidator ──► variant (conditions) ──► maps ──► templates ──► Plan ──► preview / transport
          (catalog types)    firmware, model, feature                          SSH commands or REST requests
```

1. **Validate** the input against the catalog (plus device specific parameters of the module).
   Control characters, including line breaks, are always rejected; free text may not contain
   quotes or backslashes. This is the barrier against command injection.
2. **Pick a variant**: a service can have several implementations per protocol, each with a
   condition such as `version >= 16.10 and not feature stacked`. The first match wins.
3. **Map values** to the device's words (`ro` → `operator`), or reject them (`!reason`).
4. **Render** command templates and JSON bodies. JSON bodies are built as data and encoded with
   `json_encode()`, never by string concatenation.
5. The result is a **Plan**: the full session (pager off, configuration mode, service commands,
   leave configuration mode, save, logout) or the REST requests with login and logout.
   The plan is the preview the user confirms, and what the fixtures check.

## Writing a module

Command templates use the bracket notation of vendor documentation:

```xml
<cmd>ntp server {ip}[ min-poll {minpoll}][ {iburst}]</cmd>
```

- `{name}` placeholder, `{name|join:,}` for lists, `{name|upper}` / `{name|lower}`
- `[...]` optional, emitted only if all placeholders inside have a value; nestable
- booleans render their own name when true (`{iburst}` → `iburst`), unless mapped
- `\[ \] \{ \} \\` literal characters

REST bodies are JSON templates: `"{x}"` as a whole value keeps the type (number, boolean, list),
`"name?": "{name}"` is dropped when `name` is empty, keys may contain placeholders.

Every module ships `<test>` cases (input → exact commands or requests). They run in CI, so a
reviewer can check a module without owning the hardware. Add `<tested>` entries under `<meta>`
only after running it on a real device.

## Command line

```
php functions/ncm/bin/ncm validate
php functions/ncm/bin/ncm test
php functions/ncm/bin/ncm render aruba-aos-s vlan.add --firmware=KB.16.10.0010 vlan_id=10 name=Office
php functions/ncm/bin/ncm render aruba-aos-cx vlan.add --firmware=FL.10.13.1000 --protocol=rest vlan_id=10
php functions/ncm/bin/ncm identify 1.3.6.1.4.1.47196.4.1.1.1.302 "Aruba JL658A 6300M ... FL.10.13.1000"
```

## Tests

```
composer install
vendor/bin/phpunit -c functions/ncm/phpunit.xml.dist
```
