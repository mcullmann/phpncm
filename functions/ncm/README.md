# phpIPAM NCM (Network Configuration Manager)

Vendor independent configuration of network devices from phpIPAM.
The user picks a **service** (e.g. `vlan.add`) and fills in typed parameters once;
per-device **modules** translate this into the commands or REST calls of each
device family and firmware.

Status: work in progress. Engine, modules (AOS-S, AOS-CX) and the SSH/REST transport
are done and tested without hardware (scripted devices and a local SSH test server);
the phpIPAM integration and UI follow. Nothing is confirmed on real switches yet.

## Layout

| Path | Content |
| --- | --- |
| `catalog/services.xml` | Service catalog: every service and its typed parameters, defined once |
| `modules/*.xml` | Device modules (schema 2) |
| `schema/` | XSD for catalog and modules |
| `src/` | Engine (namespace `PhpIpam\Ncm`), no phpIPAM dependency |
| `src/Transport/` | SSH (phpseclib 3) and REST sessions, debug transcript |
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

## Transport and debug log

`Transport\Runner` runs a plan on a device. The CLI session is vendor independent: prompt,
pager, login questions and error strings come from the module. The first rejected command
stops the run; the configuration is then not saved, but the session still leaves
configuration mode and logs out. REST sessions always log out, even after an error.

Every run writes a **transcript**: what was rendered, what was sent (byte exact) and what was
received, with passwords and session cookies replaced by `******`. Comparing *rendered*,
*sent* and *received* shows whether a problem is in the module (the command itself) or in the
transport (the command arrives differently, a prompt or question is not recognised). This is
why problems can be analysed without access to the hardware.

## Writing a module

Full guide: [docs/writing-modules.md](docs/writing-modules.md) (also exporters such as PRTG).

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

## Use in phpIPAM

1. Administration > Settings: switch on **Network configuration (NCM)** (and SNMP for automatic identification).
2. Device page > actions > **Identify device**: reads `sysObjectID.0` and `sysDescr.0` with the device's SNMP settings and stores module, firmware, model and features.
3. Device page > actions > **Manage NCM** (admins only): module, protocol (SSH or REST), username, password, ports, TLS check.

4. Tools > **Network configuration** (admins only): pick a service and devices, fill in the
   parameters, check the **preview** (exact commands or REST requests per device), confirm and run.
   Devices run one after the other; each device gets its status, output, the commands sent and a
   downloadable debug log (passwords redacted). Every run is written to the phpIPAM log.
   A run is started by the result page. If the browser is closed right after "Run",
   `php functions/scripts/ncm_worker.php` (e.g. from cron every minute) picks it up.

Device passwords are encrypted with libsodium (`secretbox`). The key is read from the
environment variable `NCM_SECRET_KEY` (32 bytes, base64) or from the file `ncm.key` next to
`config.php` (other path: `$ncm['key_file']` in `config.php`). If the file is missing phpIPAM
creates it with mode 0600; otherwise create it yourself:

```sh
head -c 32 /dev/urandom | base64 > ncm.key && chmod 600 ncm.key && chown www-data ncm.key
```

Back up this key together with the database: without it stored passwords cannot be decrypted.
The password is never sent back to the browser and never returned by the API
(the API shows `ncm_secret_set` instead and refuses writes to `ncm_secret`).
Additional module directories: `$ncm['module_dirs'] = ['/etc/phpipam/ncm-modules'];` in `config.php`.

## Test stack (Docker)

`functions/ncm/docker/` builds phpIPAM with NCM from this checkout plus MariaDB, for testing only:

```sh
cd functions/ncm/docker
echo "NCM_SECRET_KEY=$(head -c 32 /dev/urandom | base64)" > .env
echo "DB_PASSWORD=$(head -c 18 /dev/urandom | base64)" >> .env
chmod 600 .env
docker compose up -d --build        # again after every git pull
```

The UI listens on `127.0.0.1:8081` (login `admin` / `ipamadmin`, change it at first login).
Keep `.env`: the NCM key in it decrypts the stored device passwords.

## Command line

```
php functions/ncm/bin/ncm validate
php functions/ncm/bin/ncm test
php functions/ncm/bin/ncm render aruba-aos-s vlan.add --firmware=KB.16.10.0010 vlan_id=10 name=Office
php functions/ncm/bin/ncm render aruba-aos-cx vlan.add --firmware=FL.10.13.1000 --protocol=rest vlan_id=10
php functions/ncm/bin/ncm identify 1.3.6.1.4.1.47196.4.1.1.1.302 "Aruba JL658A 6300M ... FL.10.13.1000"

# on a real device: shows the preview, asks for confirmation and the password, writes the debug log
php functions/ncm/bin/ncm run 192.0.2.10 aruba-aos-s vlan.add --user=manager --firmware=KB.16.10.0010 vlan_id=999 name=NCM-Test
php functions/ncm/bin/ncm run 192.0.2.10 aruba-aos-s config.show --user=manager
```

`--protocol=rest` uses the REST API, `--insecure` skips the TLS certificate check
(self-signed switch certificates), `--log=file` sets the debug log file.

## Tests

Debian/Ubuntu packages: `php-cli php-xml php-mbstring php-curl php-gmp php-gd php-zip php-mysql composer`.

```
composer install
vendor/bin/phpunit -c functions/ncm/phpunit.xml.dist
```
