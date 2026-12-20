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
