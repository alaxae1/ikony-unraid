<?php
/*
 * Ikony - container icon manager for Unraid
 * Copyright (c) 2026 alaxae1
 *
 * Shared bootstrap: paths, configuration, error type and small helpers.
 * Every path can be re-rooted with the IKONY_TEST_ROOT environment variable,
 * which is used only by the automated test-suite (never set on Unraid).
 */

declare(strict_types=1);

namespace Ikony;

const VERSION = '1.2.2';
const PLUGIN  = 'ikony';

/** Error with a user-facing (Polish) message and an HTTP status code. */
final class IkonyException extends \RuntimeException
{
    /** @var array<string,mixed> */
    public array $extra;

    /** @param array<string,mixed> $extra */
    public function __construct(string $message, int $status = 400, array $extra = [])
    {
        parent::__construct($message, $status);
        $this->extra = $extra;
    }
}

final class Paths
{
    public static function root(): string
    {
        $r = getenv('IKONY_TEST_ROOT');
        return ($r === false || $r === '') ? '' : rtrim($r, '/');
    }

    public static function docroot(): string        { return self::root() . '/usr/local/emhttp'; }
    public static function plugin(): string         { return self::docroot() . '/plugins/' . PLUGIN; }
    public static function flash(): string          { return self::root() . '/boot/config/plugins/' . PLUGIN; }
    public static function customDir(): string      { return self::flash() . '/icons'; }
    public static function originalsDir(): string   { return self::flash() . '/originals'; }
    public static function backupDir(): string      { return self::flash() . '/backup/templates'; }
    public static function stateFile(): string      { return self::flash() . '/state.json'; }
    public static function configFile(): string     { return self::flash() . '/' . PLUGIN . '.cfg'; }
    public static function cronFile(): string       { return self::flash() . '/' . PLUGIN . '.cron'; }
    public static function templatesUser(): string  { return self::root() . '/boot/config/plugins/dockerMan/templates-user'; }
    /** Legacy (Unraid <= 6.8) flash icon cache - written only when it already exists. */
    public static function legacyCache(): string    { return self::root() . '/boot/config/plugins/dockerMan/images'; }
    /** Persistent cache inside docker.img / docker directory. */
    public static function diskCache(): string      { return self::root() . '/var/lib/docker/unraid/images'; }
    /** RAM cache served by the webGUI (what the Docker tab and Dashboard display). */
    public static function ramCache(): string       { return self::docroot() . '/state/plugins/dynamix.docker.manager/images'; }
    public static function ramCacheWeb(): string    { return '/state/plugins/dynamix.docker.manager/images'; }
    public static function dockerJson(): string     { return self::docroot() . '/state/plugins/dynamix.docker.manager/docker.json'; }
    public static function varIni(): string         { return self::root() . '/var/local/emhttp/var.ini'; }
    public static function tmp(): string            { return self::root() . '/tmp/' . PLUGIN; }
    public static function dockerSocket(): string
    {
        $s = getenv('IKONY_DOCKER_SOCK');
        return ($s === false || $s === '') ? '/var/run/docker.sock' : $s;
    }
    public static function questionIcon(): string   { return '/plugins/dynamix.docker.manager/images/question.png'; }
}

final class Config
{
    public const DEFAULTS = [
        'ICON_SIZE'          => '256',
        'UPDATE_TEMPLATES'   => 'yes',
        'TEMPLATE_ICON_MODE' => 'auto',      // auto | local | remote
        'SOURCES'            => 'homarr,selfhst',   // walkxcode is an archived mirror of homarr (identical index)
        'CDN'                => 'github',    // github | jsdelivr
        'MAX_RESULTS'        => '60',
        'AUTO_SYNC'          => 'yes',
        'SYNC_INTERVAL'      => '30',        // minutes, used for the cron safety net
        'AUTO_FILL'          => 'yes',       // give containers without any icon an exact match from the catalogues
        'AUTO_REPAIR'        => 'yes',       // fix icon files in Unraid's cache that are not real PNGs (SVG/JPEG/... saved as .png)
        'ALLOW_LAN_URLS'     => 'no',        // allow icon URLs that point to the local network (RFC 1918)
    ];

    /** SOURCES value written by 1.0.0 - 1.1.1; walkxcode now serves exactly the same index as homarr. */
    private const LEGACY_SOURCES = 'homarr,selfhst,walkxcode';

    private const ALLOWED = [
        'ICON_SIZE'          => ['128', '256', '512'],
        'UPDATE_TEMPLATES'   => ['yes', 'no'],
        'TEMPLATE_ICON_MODE' => ['auto', 'local', 'remote'],
        'CDN'                => ['github', 'jsdelivr'],
        'AUTO_SYNC'          => ['yes', 'no'],
        'SYNC_INTERVAL'      => ['10', '15', '30', '60'],
        'AUTO_FILL'          => ['yes', 'no'],
        'AUTO_REPAIR'        => ['yes', 'no'],
        'ALLOW_LAN_URLS'     => ['yes', 'no'],
    ];

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    /** @return array<string,string> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $cfg = self::DEFAULTS;
        $file = Paths::configFile();
        if (is_file($file)) {
            $ini = @parse_ini_file($file, false, INI_SCANNER_RAW);
            if (is_array($ini)) {
                foreach ($ini as $k => $v) {
                    if (array_key_exists($k, self::DEFAULTS)) {
                        $cfg[$k] = trim((string)$v, "\"' ");
                    }
                }
                // Migration 1.2.0: the old default source list carried a duplicate of homarr.
                if (($cfg['SOURCES'] ?? '') === self::LEGACY_SOURCES) {
                    $cfg['SOURCES'] = self::DEFAULTS['SOURCES'];
                }
            }
        }
        return self::$cache = self::sanitize($cfg);
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? (self::DEFAULTS[$key] ?? '');
    }

    /**
     * @param array<string,string> $cfg
     * @return array<string,string>
     */
    public static function sanitize(array $cfg): array
    {
        $out = self::DEFAULTS;
        foreach (self::DEFAULTS as $k => $def) {
            $v = isset($cfg[$k]) ? trim((string)$cfg[$k]) : $def;
            if (isset(self::ALLOWED[$k])) {
                $out[$k] = in_array($v, self::ALLOWED[$k], true) ? $v : $def;
            } elseif ($k === 'SOURCES') {
                $list = array_values(array_intersect(
                    array_map('trim', explode(',', strtolower($v))),
                    array_keys(Search::SOURCES)
                ));
                $out[$k] = implode(',', array_unique($list));
            } elseif ($k === 'MAX_RESULTS') {
                $n = (int)$v;
                $out[$k] = (string)max(12, min(200, $n ?: (int)$def));
            }
        }
        return $out;
    }

    /** @param array<string,string> $values */
    public static function save(array $values): array
    {
        $cfg = self::sanitize(array_merge(self::all(), $values));
        $lines = [];
        foreach ($cfg as $k => $v) {
            $lines[] = $k . '="' . $v . '"';
        }
        Fs::writeAtomic(Paths::configFile(), implode("\n", $lines) . "\n");
        self::$cache = $cfg;
        Cron::apply($cfg);
        return $cfg;
    }

    /** @return string[] */
    public static function sources(): array
    {
        $s = self::get('SOURCES');
        return $s === '' ? [] : explode(',', $s);
    }
}

/** Cron safety net: Unraid merges /boot/config/plugins/<plugin>/*.cron via update_cron. */
final class Cron
{
    /** @param array<string,string> $cfg */
    public static function apply(array $cfg): void
    {
        $file = Paths::cronFile();
        if ($cfg['AUTO_SYNC'] === 'yes') {
            $min = (int)$cfg['SYNC_INTERVAL'];
            $script = '/usr/local/emhttp/plugins/' . PLUGIN . '/scripts/restore_icons.sh';
            $body = "# Ikony: periodic icon cache verification\n"
                  . "*/{$min} * * * * {$script} --quiet &> /dev/null\n";
            Fs::writeAtomic($file, $body);
        } elseif (is_file($file)) {
            @unlink($file);
        }
        if (Paths::root() === '' && is_executable('/usr/local/sbin/update_cron')) {
            exec('/usr/local/sbin/update_cron > /dev/null 2>&1');
        }
    }
}

final class Fs
{
    public static function ensureDir(string $dir, int $mode = 0755): void
    {
        if (!is_dir($dir) && !@mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new IkonyException("Nie można utworzyć katalogu: {$dir} (brak uprawnień lub nośnik tylko do odczytu).", 500);
        }
    }

    /** Write via temp file + rename so readers never see a half-written file. */
    public static function writeAtomic(string $path, string $data): void
    {
        self::ensureDir(dirname($path));
        $tmp = dirname($path) . '/.' . basename($path) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $data) !== strlen($data)) {
            @unlink($tmp);
            throw new IkonyException("Zapis pliku nie powiódł się: {$path} (brak miejsca lub uprawnień).", 500);
        }
        if (!@rename($tmp, $path)) {
            // FAT (flash) can refuse rename over an existing file on some kernels.
            @unlink($path);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                throw new IkonyException("Nie można zastąpić pliku: {$path}.", 500);
            }
        }
        @chmod($path, 0644);
    }

    public static function copyIfChanged(string $src, string $dst): bool
    {
        if (!is_file($src)) {
            return false;
        }
        if (is_file($dst) && filesize($src) === filesize($dst) && md5_file($src) === md5_file($dst)) {
            return false;
        }
        self::ensureDir(dirname($dst));
        $data = (string)file_get_contents($src);
        self::writeAtomic($dst, $data);
        return true;
    }

    /** @return array<string,mixed> */
    public static function readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $j = json_decode((string)@file_get_contents($path), true);
        return is_array($j) ? $j : [];
    }

    /** @param array<string,mixed> $data */
    public static function writeJson(string $path, array $data): void
    {
        self::writeAtomic($path, (string)json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}

/** Docker container names: [a-zA-Z0-9][a-zA-Z0-9_.-]+ */
function valid_name(string $name): bool
{
    return (bool)preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,254}$/', $name);
}

function require_name(string $name): string
{
    if (!valid_name($name)) {
        throw new IkonyException('Nieprawidłowa nazwa kontenera.', 422);
    }
    return $name;
}

function log_msg(string $msg): void
{
    if (Paths::root() === '') {
        exec('logger -t ikony -- ' . escapeshellarg($msg) . ' > /dev/null 2>&1');
    }
}

spl_autoload_register(static function (string $class): void {
    if (strpos($class, __NAMESPACE__ . '\\') !== 0) {
        return;
    }
    $file = __DIR__ . '/' . substr($class, strlen(__NAMESPACE__) + 1) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
