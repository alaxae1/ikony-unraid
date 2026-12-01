<?php
/*
 * Ikony - persistent icon store and Unraid icon-cache injection.
 *
 * How Unraid shows a container icon (dynamix.docker.manager, DockerClient.php):
 *   docker.json["<name>"]["icon"] -> /state/plugins/dynamix.docker.manager/images/<name>-icon.png (RAM)
 *   If the RAM file is missing, getIcon() copies /var/lib/docker/unraid/images/<name>-icon.png,
 *   and only if that is missing too, downloads the template <Icon> / label net.unraid.docker.icon.
 * So by writing our PNG into both caches (and docker.json) the Docker tab and the
 * Dashboard show it immediately, for native and Compose containers alike.
 * The master copy lives on the flash drive (/boot/config/plugins/ikony/icons/<name>.png)
 * and restore_icons.sh re-injects it after reboots, docker.img re-creation, etc.
 */

declare(strict_types=1);

namespace Ikony;

final class IconStore
{
    public static function customPath(string $n): string   { return Paths::customDir() . "/{$n}.png"; }
    public static function originalPath(string $n): string { return Paths::originalsDir() . "/{$n}.png"; }
    public static function ramPath(string $n): string      { return Paths::ramCache() . "/{$n}-icon.png"; }
    public static function ramWeb(string $n): string       { return Paths::ramCacheWeb() . "/{$n}-icon.png"; }
    public static function diskPath(string $n): string     { return Paths::diskCache() . "/{$n}-icon.png"; }
    public static function legacyPath(string $n): string   { return Paths::legacyCache() . "/{$n}-icon.png"; }

    /** @return array<string,array<string,mixed>> */
    public static function state(): array
    {
        return Fs::readJson(Paths::stateFile());
    }

    /** @param array<string,array<string,mixed>> $state */
    private static function saveState(array $state): void
    {
        ksort($state, SORT_NATURAL | SORT_FLAG_CASE);
        Fs::writeJson(Paths::stateFile(), $state);
    }

    /**
     * Apply a normalised PNG to a container.
     *
     * @param array{source:string,source_url?:?string,format?:string} $meta
     * @return array<string,mixed>
     */
    public static function apply(string $name, string $png, array $meta): array
    {
        require_name($name);
        if (ImageTools::detect($png) !== 'png') {
            throw new IkonyException('Wewnętrzny błąd: oczekiwano PNG.', 500);
        }
        $c = Docker::find($name);
        if ($c === null) {
            throw new IkonyException("Kontener „{$name}” nie istnieje.", 404);
        }
        $cls = Docker::classify($c);
        $state = self::state();
        $entry = $state[$name] ?? [];
        $warnings = [];

        Fs::ensureDir(Paths::customDir());
        if (!array_key_exists('original_backup', $entry)) {
            $entry['original_backup'] = self::backupOriginal($name);
        }
        Fs::writeAtomic(self::customPath($name), $png);
        self::propagate($name);
        self::setDockerJsonIcon($name, self::ramWeb($name));

        // Native containers: also store the icon reference in the user template so
        // that re-creating / updating the container keeps the custom icon.
        $touchTemplate = empty($meta['no_template']);   // automatic fills and repairs leave the XML template alone
        if ($touchTemplate && $cls['template'] !== null && Config::get('UPDATE_TEMPLATES') === 'yes') {
            try {
                if (!array_key_exists('template_icon_original', $entry) || ($entry['template'] ?? null) !== basename($cls['template'])) {
                    $entry['template_icon_original'] = Templates::getIcon($cls['template']);
                }
                $value = self::templateIconValue($name, $meta);
                Templates::setIcon($cls['template'], $value);
                $entry['template'] = basename($cls['template']);
                $entry['template_icon'] = $value;
            } catch (IkonyException $e) {
                $warnings[] = 'Ikona ustawiona, ale szablonu XML nie zaktualizowano: ' . $e->getMessage();
            }
        }

        $entry['type'] = $cls['type'];
        $entry['source'] = $meta['source'];
        $entry['source_url'] = $meta['source_url'] ?? null;
        $entry['applied_at'] = date('c');
        $entry['md5'] = md5($png);
        if (!empty($meta['via'])) {
            $entry['via'] = (string)$meta['via'];
        } else {
            unset($entry['via']);
        }
        $state[$name] = $entry;
        self::saveState($state);
        log_msg("{$name}: custom icon applied ({$meta['source']})");

        return ['name' => $name, 'warnings' => $warnings, 'icon' => self::displayUrl($name)];
    }

    /** @return array<string,mixed> */
    public static function restore(string $name): array
    {
        require_name($name);
        $state = self::state();
        $entry = $state[$name] ?? null;
        $warnings = [];

        @unlink(self::customPath($name));
        if ($entry !== null && ($entry['source'] ?? '') === 'auto') {
            AutoFill::skip($name);   // do not fill it in again behind the user's back
        }

        // Put the template <Icon> back exactly as it was.
        if ($entry !== null && array_key_exists('template_icon_original', $entry) && !empty($entry['template'])) {
            $file = Paths::templatesUser() . '/' . basename((string)$entry['template']);
            if (is_file($file)) {
                try {
                    $orig = $entry['template_icon_original'];
                    Templates::setIcon($file, $orig === null ? null : (string)$orig);
                } catch (IkonyException $e) {
                    $warnings[] = 'Nie przywrócono znacznika <Icon> w szablonie: ' . $e->getMessage();
                }
            }
        }

        $orig = self::originalPath($name);
        if (is_file($orig)) {
            foreach (self::cacheTargets($name) as $dst) {
                Fs::copyIfChanged($orig, $dst);
            }
            self::setDockerJsonIcon($name, self::ramWeb($name));
            @unlink($orig);
        } else {
            foreach ([self::ramPath($name), self::diskPath($name), self::legacyPath($name)] as $f) {
                if (is_file($f)) @unlink($f);
            }
            self::setDockerJsonIcon($name, null);
            self::regenerateDefault($name);
        }

        unset($state[$name]);
        self::saveState($state);
        log_msg("{$name}: default icon restored");
        return ['name' => $name, 'warnings' => $warnings, 'icon' => self::displayUrl($name)];
    }

    /**
     * Re-inject every custom icon into Unraid caches (idempotent, cheap).
     *
     * @return array{checked:int,fixed:int,orphans:string[]}
     */
    public static function syncAll(): array
    {
        $names = array_flip(Docker::names());
        $checked = $fixed = 0;
        $orphans = [];
        foreach (glob(Paths::customDir() . '/*.png') ?: [] as $file) {
            $name = basename($file, '.png');
            if (!valid_name($name)) {
                continue;
            }
            if (!isset($names[$name])) {
                $orphans[] = $name;
                continue;
            }
            $checked++;
            if (self::propagate($name)) {
                $fixed++;
            }
            if (self::dockerJsonIcon($name) !== self::ramWeb($name)) {
                self::setDockerJsonIcon($name, self::ramWeb($name));
                $fixed++;
            }
        }
        return ['checked' => $checked, 'fixed' => $fixed, 'orphans' => $orphans];
    }

    /** Remove the stored icon of a container that no longer exists. */
    public static function forget(string $name): void
    {
        require_name($name);
        @unlink(self::customPath($name));
        @unlink(self::originalPath($name));
        $state = self::state();
        unset($state[$name]);
        self::saveState($state);
    }

    public static function isSynced(string $name): bool
    {
        $src = self::customPath($name);
        if (!is_file($src)) {
            return true;
        }
        $sum = md5_file($src);
        return is_file(self::ramPath($name)) && md5_file(self::ramPath($name)) === $sum
            && is_file(self::diskPath($name)) && md5_file(self::diskPath($name)) === $sum;
    }

    /** URL the browser can load to show the icon Unraid currently uses. */
    public static function displayUrl(string $name): ?string
    {
        $ram = self::ramPath($name);
        if (is_file($ram)) {
            return self::ramWeb($name) . '?v=' . filemtime($ram);
        }
        if (is_file(self::diskPath($name))) {
            return self::apiIconUrl($name, 'cache', (int)filemtime(self::diskPath($name)));
        }
        $json = self::dockerJsonIcon($name);
        if (is_string($json) && $json !== '' && substr($json, -4) === '.png' && is_file(Paths::docroot() . $json)) {
            return $json;
        }
        return null;
    }

    /** True when Unraid's RAM or disk cache holds an icon file for the container (whatever is in it). */
    public static function hasCacheFile(string $name): bool
    {
        foreach ([self::ramPath($name), self::diskPath($name)] as $f) {
            if (is_file($f) && (int)@filesize($f) > 0) {
                return true;
            }
        }
        return false;
    }

    public static function apiIconUrl(string $name, string $kind, int $v): string
    {
        return '/plugins/' . PLUGIN . '/include/api.php?action=icon&kind=' . $kind . '&name=' . rawurlencode($name) . '&v=' . $v;
    }

    public static function fileFor(string $name, string $kind): ?string
    {
        require_name($name);
        switch ($kind) {
            case 'custom':   $f = self::customPath($name); break;
            case 'original': $f = self::originalPath($name); break;
            case 'cache':    $f = is_file(self::ramPath($name)) ? self::ramPath($name) : self::diskPath($name); break;
            default:         return null;
        }
        return is_file($f) ? $f : null;
    }

    /** @return string[] */
    private static function cacheTargets(string $name): array
    {
        $t = [self::diskPath($name), self::ramPath($name)];
        if (is_dir(Paths::legacyCache())) {
            $t[] = self::legacyPath($name);
        }
        return $t;
    }

    /** Copy flash master into every cache location. Returns true when something changed. */
    private static function propagate(string $name): bool
    {
        $changed = false;
        foreach (self::cacheTargets($name) as $dst) {
            try {
                $changed = Fs::copyIfChanged(self::customPath($name), $dst) || $changed;
            } catch (IkonyException $e) {
                if ($dst === self::ramPath($name)) {
                    throw $e; // RAM cache is mandatory for the webGUI
                }
                log_msg("{$name}: cannot write {$dst}: " . $e->getMessage());
            }
        }
        return $changed;
    }

    private static function backupOriginal(string $name): bool
    {
        foreach ([self::ramPath($name), self::diskPath($name), self::legacyPath($name)] as $src) {
            if (is_file($src) && ImageTools::detect((string)file_get_contents($src, false, null, 0, 16)) === 'png') {
                Fs::ensureDir(Paths::originalsDir());
                return @copy($src, self::originalPath($name));
            }
        }
        return false;
    }

    /** @param array<string,mixed> $meta */
    private static function templateIconValue(string $name, array $meta): string
    {
        $local = 'file://' . self::customPath($name);
        $url = (string)($meta['source_url'] ?? '');
        $isHttp = (bool)preg_match('#^https?://#i', $url);
        switch (Config::get('TEMPLATE_ICON_MODE')) {
            case 'local':
                return $local;
            case 'remote':
                return $isHttp ? $url : $local;
            default: // auto: a remote URL is only safe when it already serves a PNG
                return ($isHttp && ($meta['format'] ?? '') === 'png') ? $url : $local;
        }
    }

    private static function dockerJsonIcon(string $name): ?string
    {
        $j = Fs::readJson(Paths::dockerJson());
        return isset($j[$name]['icon']) ? (string)$j[$name]['icon'] : null;
    }

    /** Update (or drop, with null) the icon entry Unraid's Docker tab reads. */
    private static function setDockerJsonIcon(string $name, ?string $icon): void
    {
        $file = Paths::dockerJson();
        if (!is_file($file) && $icon === null) {
            return;
        }
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            Fs::ensureDir(dirname($file));
            $fp = @fopen($file, 'c+');
            if ($fp === false) {
                throw new IkonyException('Nie można zaktualizować docker.json (brak uprawnień).', 500);
            }
        }
        flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $j = json_decode((string)$raw, true);
        if (!is_array($j)) {
            $j = [];
        }
        if ($icon === null) {
            if (isset($j[$name]['icon'])) {
                unset($j[$name]['icon']);
            }
        } else {
            if (!isset($j[$name]) || !is_array($j[$name])) {
                $j[$name] = [];
            }
            $j[$name]['icon'] = $icon;
        }
        $out = (string)json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $out);
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /**
     * Download the default icon right away (template <Icon> or the
     * net.unraid.docker.icon label), the same way Unraid's getIcon() would.
     * Best effort: on failure Unraid re-downloads it on the next Docker page load.
     */
    private static function regenerateDefault(string $name): void
    {
        $c = Docker::find($name);
        if ($c === null) {
            return;
        }
        $tpl = Templates::findByName($name);
        $url = $tpl !== null ? (string)Templates::getIcon($tpl) : '';
        if ($url === '') {
            $url = (string)($c['labels']['net.unraid.docker.icon'] ?? '');
        }
        if ($url === '') {
            return;
        }
        try {
            if (stripos($url, 'file://') === 0) {
                $path = substr($url, 7);
                $real = realpath($path);
                if ($real === false || strpos($real, Paths::root() . '/boot/') !== 0) {
                    return;
                }
                $bin = (string)file_get_contents($real);
            } else {
                $bin = Http::get($url, ImageTools::MAX_BYTES, 15)['body'];
            }
            $png = ImageTools::toPng($bin, (int)Config::get('ICON_SIZE'));
            foreach (self::cacheTargets($name) as $dst) {
                Fs::writeAtomic($dst, $png);
            }
            self::setDockerJsonIcon($name, self::ramWeb($name));
        } catch (\Throwable $e) {
            log_msg("{$name}: default icon will be re-downloaded by Unraid on next Docker page load");
        }
    }
}
