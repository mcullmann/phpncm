<?php

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\Engine;
use PhpIpam\Ncm\Module\Module;
use PhpIpam\Ncm\Transport\Credentials;

/**
 * phpIPAM side of the network configuration manager (NCM).
 *
 * Bridges the devices table to the framework free engine in functions/ncm:
 * device credentials (encrypted at rest), SNMP based identification and
 * the DeviceContext / Credentials objects the engine and runner need.
 */
class NCM extends Common_functions
{
    /** Prefix of stored secrets, so the format can change later. */
    private const SECRET_PREFIX = 'ncm1:';

    /** @var Engine|null */
    private $engine = null;

    /** @var string|null raw 32 byte key */
    private $key = null;

    /**
     * @param  Database_PDO  $database
     */
    public function __construct(Database_PDO $database)
    {
        parent::__construct();

        $this->Database = $database;
        $this->Result = new Result;
    }

    /**
     * NCM can be used: switched on in settings and the engine classes are loadable.
     *
     * @param  object  $settings
     * @return bool
     */
    public static function enabled($settings)
    {
        return isset($settings->enableNCM) && $settings->enableNCM == 1 && class_exists(Engine::class);
    }

    /**
     * Engine with the bundled modules plus the directories in $ncm['module_dirs'] of config.php.
     *
     * @return Engine
     */
    public function engine()
    {
        if ($this->engine === null) {
            $conf = Config::ValueOf('ncm', []);
            $dirs = is_array($conf) && isset($conf['module_dirs']) && is_array($conf['module_dirs']) ? $conf['module_dirs'] : [];
            $this->engine = Engine::create(array_values(array_filter($dirs, 'is_dir')));
        }

        return $this->engine;
    }

    /**
     * Modules for the device form, id => "Vendor Name".
     *
     * @return array<string, string>
     */
    public function module_options()
    {
        $out = [];
        foreach ($this->engine()->modules->all() as $module) {
            /** @var Module $module */
            $out[$module->id] = $module->name;
        }
        asort($out);

        return $out;
    }

    /**
     * Engine view of a device row.
     *
     * @param  object|array  $device
     * @return DeviceContext
     */
    public function device_context($device)
    {
        $device = (object) $device;
        if (is_blank($device->ncm_module ?? null)) {
            throw new Exception(_('No NCM module set for this device'));
        }
        $features = is_blank($device->ncm_features ?? null) ? [] : array_values(array_filter(array_map('trim', explode(',', (string) $device->ncm_features))));

        return new DeviceContext(
            moduleId: html_entity_decode((string) $device->ncm_module, ENT_QUOTES),
            firmware: is_blank($device->ncm_firmware ?? null) ? null : html_entity_decode((string) $device->ncm_firmware, ENT_QUOTES),
            model: is_blank($device->ncm_model ?? null) ? null : html_entity_decode((string) $device->ncm_model, ENT_QUOTES),
            features: $features,
            hostname: is_blank($device->hostname ?? null) ? null : html_entity_decode((string) $device->hostname, ENT_QUOTES),
        );
    }

    /**
     * Login data for a device. The password is decrypted here and only here.
     *
     * @param  object|array  $device
     * @param  string  $protocol  ssh|rest
     * @return Credentials
     */
    public function credentials($device, $protocol)
    {
        $device = (object) $device;
        $host = ! is_blank($device->ip_addr ?? null) ? $device->ip_addr : ($device->hostname ?? '');
        if (is_blank($host)) {
            throw new Exception(_('Device has no IP address or hostname'));
        }
        if (is_blank($device->ncm_username ?? null) || is_blank($device->ncm_secret ?? null)) {
            throw new Exception(_('No NCM login stored for this device'));
        }
        $port = $protocol === 'rest' ? ($device->ncm_rest_port ?? null) : ($device->ncm_ssh_port ?? null);

        return new Credentials(
            host: html_entity_decode((string) $host, ENT_QUOTES),
            username: (string) $device->ncm_username,
            password: $this->decrypt_secret((string) $device->ncm_secret),
            port: is_numeric($port) ? (int) $port : null,
            verifyTls: ($device->ncm_verify_tls ?? 1) == 1,
        );
    }

    /**
     * Reads sysObjectID / sysDescr via the device's SNMP settings and stores what the modules recognise.
     *
     * @param  object  $device  devices row
     * @return array{module: ?string, firmware: ?string, model: ?string, features: list<string>, sysObjectID: string, sysDescr: string}
     */
    public function identify($device)
    {
        if (! in_array($device->snmp_version, ['1', '2', '3'])) {
            throw new Exception(_('SNMP is not configured for this device'));
        }
        $Snmp = new phpipamSNMP;
        $Snmp->set_snmp_device($device);
        $identity = $Snmp->get_identity();
        $Snmp->connection_close();

        $context = $this->engine()->modules->identify($identity['sysObjectID'], $identity['sysDescr']);

        $values = [
            'id' => $device->id,
            'ncm_identified' => date('Y-m-d H:i:s'),
        ];
        if ($context !== null) {
            $values['ncm_module'] = $context->moduleId;
            $values['ncm_firmware'] = $context->firmware;
            $values['ncm_model'] = $context->model;
            $values['ncm_features'] = $context->features === [] ? null : implode(',', $context->features);
        }
        $this->Database->updateObject('devices', $values, 'id');

        return [
            'module' => $context?->moduleId,
            'firmware' => $context?->firmware,
            'model' => $context?->model,
            'features' => $context->features ?? [],
            'sysObjectID' => $identity['sysObjectID'],
            'sysDescr' => $identity['sysDescr'],
        ];
    }

    /**
     * Exporters configured in $ncm['exporters'] of config.php.
     *
     * @return array<string, \PhpIpam\Ncm\Export\Exporter>
     */
    public function exporters()
    {
        $conf = Config::ValueOf('ncm', []);
        $list = is_array($conf) && isset($conf['exporters']) && is_array($conf['exporters']) ? $conf['exporters'] : [];

        return \PhpIpam\Ncm\Export\ExporterFactory::fromConfig($list);
    }

    /**
     * Hands an identified device to all configured exporters.
     *
     * @param  object  $device  devices row (fetched after identification)
     * @return array<string, \PhpIpam\Ncm\Export\ExportResult> exporter name => result
     */
    public function export_device($device)
    {
        $out = [];
        $data = new \PhpIpam\Ncm\Export\ExportDevice(
            hostname: unescape_input($device->hostname),
            ip: unescape_input($device->ip_addr),
            moduleId: unescape_input($device->ncm_module),
            model: is_blank($device->ncm_model) ? null : unescape_input($device->ncm_model),
            firmware: is_blank($device->ncm_firmware) ? null : unescape_input($device->ncm_firmware),
            description: is_blank($device->description) ? null : unescape_input($device->description),
        );
        foreach ($this->exporters() as $exporter) {
            try {
                $out[$exporter->name()] = $exporter->export($data);
            } catch (Throwable $e) {
                $out[$exporter->name()] = new \PhpIpam\Ncm\Export\ExportResult(\PhpIpam\Ncm\Export\ExportResult::FAILED, $e->getMessage());
            }
        }

        return $out;
    }

    /**
     * Services for the configuration page, id => label.
     *
     * @return array<string, string>
     */
    public function service_options()
    {
        $out = [];
        foreach ($this->engine()->catalog->all() as $service) {
            $out[$service->id] = $service->label;
        }

        return $out;
    }

    /**
     * Devices that have a module set, ordered by hostname.
     *
     * @return array<int, object>
     */
    public function fetch_ncm_devices()
    {
        $devices = $this->Database->getObjectsQuery('devices', "SELECT * FROM `devices` WHERE `ncm_module` IS NOT NULL AND `ncm_module` <> '' ORDER BY `hostname`");

        return is_array($devices) ? $devices : [];
    }

    /**
     * Builds the plan for one device without touching the network.
     * Uses the device's preferred protocol, else the other one if only that supports the service.
     *
     * @param  object  $device
     * @param  string  $service
     * @param  array<string, mixed>  $input
     * @return array{status: string, protocol: ?string, plan: ?\PhpIpam\Ncm\Plan\Plan, error: ?string}
     */
    public function plan_device($device, $service, array $input)
    {
        try {
            if (! $this->engine()->modules->has(unescape_input($device->ncm_module))) {
                throw new Exception(_('Unknown module').' '.unescape_input($device->ncm_module));
            }
            $context = $this->device_context($device);
            $protocols = $this->engine()->protocolsFor($context, $service);
            if ($protocols === []) {
                return ['status' => 'skipped', 'protocol' => null, 'plan' => null, 'error' => _('Service not supported by this device or firmware')];
            }
            $protocol = in_array($device->ncm_protocol, $protocols, true) ? $device->ncm_protocol : $protocols[0];
            $plan = $this->engine()->plan($context, $service, $input, $protocol);
            if (is_blank($device->ncm_username) || is_blank($device->ncm_secret)) {
                return ['status' => 'skipped', 'protocol' => $protocol, 'plan' => $plan, 'error' => _('No NCM login stored for this device')];
            }

            return ['status' => 'queued', 'protocol' => $protocol, 'plan' => $plan, 'error' => null];
        } catch (\PhpIpam\Ncm\Validation\ValidationException $e) {
            return ['status' => 'invalid', 'protocol' => null, 'plan' => null, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            return ['status' => 'skipped', 'protocol' => null, 'plan' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Stores a run with one row per device. Devices that cannot run are stored as skipped.
     *
     * @param  string  $service
     * @param  array<string, mixed>  $input
     * @param  array<int, object>  $devices
     * @param  int  $user_id
     * @return int run id
     */
    public function create_run($service, array $input, array $devices, $user_id)
    {
        $this->Database->insertObject('ncm_runs', [
            'service' => $service,
            'input' => json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'user_id' => $user_id,
            'status' => 'queued',
        ]);
        $run_id = (int) $this->Database->lastInsertId();

        foreach ($devices as $device) {
            $p = $this->plan_device($device, $service, $input);
            $this->Database->insertObject('ncm_run_devices', [
                'run_id' => $run_id,
                'device_id' => $device->id,
                'protocol' => $p['protocol'] ?? 'ssh',
                'status' => $p['status'] === 'queued' ? 'queued' : 'skipped',
                'plan' => $p['plan']?->toText(),
                'error' => $p['error'],
            ]);
        }

        return $run_id;
    }

    /**
     * Runs all queued devices of a run, one after the other. Safe to call twice:
     * only the caller that switches the run from queued to running does the work.
     *
     * @param  int  $run_id
     * @param  \PhpIpam\Ncm\Transport\Runner|null  $runner
     * @return bool false if the run was not queued
     */
    public function process_run($run_id, $runner = null)
    {
        $claimed = 0;
        $this->Database->runQuery("UPDATE `ncm_runs` SET `status` = 'running' WHERE `id` = ? AND `status` = 'queued'", [$run_id], $claimed);
        if ($claimed !== 1) {
            return false;
        }
        $run = $this->Database->getObject('ncm_runs', $run_id);
        $input = json_decode((string) $run->input, true) ?: [];
        $runner ??= new \PhpIpam\Ncm\Transport\Runner;
        $failed = false;

        $rows = $this->Database->getObjectsQuery('ncm_run_devices', "SELECT * FROM `ncm_run_devices` WHERE `run_id` = ? AND `status` = 'queued' ORDER BY `id`", [$run_id]);
        foreach (is_array($rows) ? $rows : [] as $row) {
            $this->Database->updateObject('ncm_run_devices', ['id' => $row->id, 'status' => 'running', 'started' => date('Y-m-d H:i:s')]);
            $values = ['id' => $row->id];
            try {
                $device = $this->Database->getObject('devices', $row->device_id);
                if (! is_object($device)) {
                    throw new Exception(_('Device was deleted'));
                }
                // firmware may have changed since the last identification: read it live if SNMP is set up
                if (in_array($device->snmp_version, ['1', '2', '3'])) {
                    try {
                        $this->identify($device);
                        $device = $this->Database->getObject('devices', $row->device_id);
                    } catch (Throwable $e) {
                        // keep the stored firmware
                    }
                }
                // plan again with the device data of now
                $p = $this->plan_device($device, $run->service, $input);
                if ($p['status'] !== 'queued') {
                    throw new Exception($p['error'] ?? _('Device cannot run this service'));
                }
                $result = $runner->run($p['plan'], $this->credentials($device, $p['protocol']));
                $values += [
                    'protocol' => $p['protocol'],
                    'plan' => $p['plan']->toText(),
                    'status' => $result->ok ? 'ok' : 'failed',
                    'error' => $result->error,
                    'output' => $result->serviceOutput(),
                    'transcript' => $result->transcript->toText(),
                    'saved' => $result->saved ? 1 : 0,
                ];
            } catch (Throwable $e) {
                $values += ['status' => 'failed', 'error' => $e->getMessage()];
            }
            $failed = $failed || $values['status'] === 'failed';
            $values['finished'] = date('Y-m-d H:i:s');
            $this->Database->updateObject('ncm_run_devices', $values);
        }

        $this->Database->updateObject('ncm_runs', ['id' => $run_id, 'status' => $failed ? 'failed' : 'done', 'finished' => date('Y-m-d H:i:s')]);

        return true;
    }

    /**
     * @param  int  $run_id
     * @return array<int, object>
     */
    public function fetch_run_devices($run_id)
    {
        $rows = $this->Database->getObjectsQuery('ncm_run_devices', 'SELECT r.*, d.hostname, d.ip_addr FROM `ncm_run_devices` r LEFT JOIN `devices` d ON d.id = r.device_id WHERE r.run_id = ? ORDER BY r.id', [$run_id]);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Encrypts a device password for the ncm_secret column.
     *
     * @param  string  $plain
     * @return string
     */
    public function encrypt_secret(#[\SensitiveParameter] $plain)
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::SECRET_PREFIX.base64_encode($nonce.sodium_crypto_secretbox((string) $plain, $nonce, $this->key()));
    }

    /**
     * @param  string  $stored
     * @return string
     */
    public function decrypt_secret($stored)
    {
        if (! str_starts_with($stored, self::SECRET_PREFIX)) {
            throw new Exception(_('Stored NCM password has an unknown format'));
        }
        $raw = base64_decode(substr($stored, strlen(self::SECRET_PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new Exception(_('Stored NCM password is damaged'));
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key());
        if ($plain === false) {
            throw new Exception(_('Stored NCM password cannot be decrypted. Was the NCM key changed?'));
        }

        return $plain;
    }

    /**
     * Path of the key file: $ncm['key_file'] in config.php, else ncm.key next to config.php.
     *
     * @return string
     */
    public static function key_file()
    {
        $conf = Config::ValueOf('ncm', []);
        if (is_array($conf) && ! empty($conf['key_file'])) {
            return (string) $conf['key_file'];
        }

        return dirname(Config::config_file_path()).'/ncm.key';
    }

    /**
     * Secret key for device passwords. Order: env NCM_SECRET_KEY (base64), key file.
     * The key file is created on first use when its directory is writable.
     *
     * @return string
     */
    private function key()
    {
        if ($this->key !== null) {
            return $this->key;
        }
        if (! function_exists('sodium_crypto_secretbox')) {
            throw new Exception(_('Missing sodium support in php'));
        }

        $encoded = getenv('NCM_SECRET_KEY');
        $source = 'NCM_SECRET_KEY';
        if (! is_string($encoded) || $encoded === '') {
            $file = self::key_file();
            $source = $file;
            if (! file_exists($file)) {
                $this->create_key_file($file);
            }
            $encoded = @file_get_contents($file);
            if ($encoded === false) {
                throw new Exception(_('NCM key file is not readable').': '.escape_input($file));
            }
        }
        $key = base64_decode(trim($encoded), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new Exception(_('Invalid NCM key, expected 32 bytes base64 encoded in').' '.escape_input($source));
        }

        return $this->key = $key;
    }

    /**
     * @param  string  $file
     * @return void
     */
    private function create_key_file($file)
    {
        $old = umask(0077);
        $ok = @file_put_contents($file, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))."\n", LOCK_EX);
        umask($old);
        if ($ok === false) {
            throw new Exception(_('NCM key file missing and cannot be created').': '.escape_input($file).'. '._('Create it with').': <code>head -c 32 /dev/urandom | base64 &gt; '.escape_input($file).'</code>');
        }
        @chmod($file, 0600);
    }
}
