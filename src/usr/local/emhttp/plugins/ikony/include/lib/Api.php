<?php
/*
 * Ikony - JSON API router used by the WebGUI page.
 */

declare(strict_types=1);

namespace Ikony;

final class Api
{
    private const POST_ACTIONS = ['search', 'apply_url', 'apply_search', 'upload', 'apply_data', 'restore', 'restore_all', 'sync', 'forget',
                                  'settings', 'settings_reset', 'refresh_index', 'clear_cache', 'import_index', 'diag',
                                  'autofill', 'repair', 'repair_svg'];
    private const GET_ACTIONS  = ['list', 'icon', 'env'];

    public static function handle(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
        try {
            if ($method === 'POST') {
                self::readJsonBody();
                if (!in_array($action, self::POST_ACTIONS, true)) {
                    throw new IkonyException('Nieznana akcja.', 404);
                }
                self::checkCsrf();
            } elseif ($method === 'GET') {
                if (!in_array($action, self::GET_ACTIONS, true)) {
                    throw new IkonyException('Nieznana akcja.', 404);
                }
            } else {
                throw new IkonyException('Metoda niedozwolona.', 405);
            }

            if ($action === 'icon') {
                self::serveIcon();
                return;
            }
            $data = self::dispatch($action);
            self::json(['ok' => true] + $data);
        } catch (IkonyException $e) {
            self::json(['ok' => false, 'error' => $e->getMessage()] + $e->extra, $e->getCode() >= 400 ? $e->getCode() : 400);
        } catch (\Throwable $e) {
            log_msg('API error: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            self::json(['ok' => false, 'error' => 'Błąd wewnętrzny wtyczki: ' . $e->getMessage()], 500);
        }
    }

    /** @return array<string,mixed> */
    private static function dispatch(string $action): array
    {
        $size = (int)Config::get('ICON_SIZE');
        switch ($action) {
            case 'list':
                return self::listContainers();

            case 'env':
                return ['env' => self::env()];

            case 'search':
                // Answer well before the browser gives up (it then downloads indexes itself).
                Http::setDeadline(20);
                return Search::run((string)($_POST['q'] ?? ''));

            case 'apply_search':
                // Only collection CDNs are accepted here; arbitrary URLs go through apply_url.
                $url = Http::validateUrl((string)($_POST['url'] ?? ''));
                $host = strtolower((string)parse_url($url, PHP_URL_HOST));
                if (!in_array($host, Search::allowedHosts(), true)) {
                    throw new IkonyException('Ten adres nie pochodzi z wyników wyszukiwania.', 422);
                }
                $name = self::name();
                Http::setDeadline(25);
                try {
                    return self::applyRemote($name, $url, 'search', $size);
                } catch (IkonyException $e) {
                    $mirror = Search::mirrorUrl($url);
                    if ($mirror === null || empty($e->extra['network'])) {
                        throw $e;
                    }
                    return self::applyRemote($name, $mirror, 'search', $size);
                }

            case 'apply_url':
                Http::setDeadline(25);
                return self::applyRemote(self::name(), (string)($_POST['url'] ?? ''), 'url', $size);

            case 'upload':
                return self::upload(self::name(), $size);

            case 'apply_data':
                $name = self::name();
                $png = ImageTools::fromDataUrl((string)($_POST['data'] ?? ''), $size);
                $source = in_array($_POST['source'] ?? '', ['url', 'upload', 'search', 'repair'], true) ? (string)$_POST['source'] : 'upload';
                $srcUrl = (string)($_POST['source_url'] ?? '');
                $srcUrl = preg_match('#^https?://#i', $srcUrl) ? $srcUrl : null;
                $meta = ['source' => $source, 'source_url' => $srcUrl, 'format' => 'svg'];
                if ($source === 'repair') {
                    $meta += ['via' => 'svg', 'no_template' => true];   // a repair never rewrites the template
                }
                return IconStore::apply($name, $png, $meta);

            case 'restore':
                return IconStore::restore(self::name());

            case 'forget':
                $name = self::name();
                if (Docker::find($name) !== null) {
                    throw new IkonyException('Kontener istnieje – użyj „Przywróć domyślną”.', 409);
                }
                IconStore::forget($name);
                return ['name' => $name];

            case 'sync':
                return ['sync' => IconStore::syncAll()];

            case 'restore_all':
                $done = [];
                $warnings = [];
                foreach (array_keys(IconStore::state()) as $n) {
                    if (!valid_name((string)$n)) {
                        continue;
                    }
                    $r = IconStore::restore((string)$n);
                    $done[] = $n;
                    $warnings = array_merge($warnings, $r['warnings']);
                }
                foreach (glob(Paths::customDir() . '/*.png') ?: [] as $f) {
                    $n = basename($f, '.png');
                    if (valid_name($n) && !in_array($n, $done, true)) {
                        IconStore::restore($n);
                        $done[] = $n;
                    }
                }
                return ['restored' => $done, 'warnings' => $warnings];

            case 'settings_reset':
                return ['settings' => Config::save(Config::DEFAULTS)];

            case 'clear_cache':
                return ['removed' => Search::clearCache()];

            case 'import_index':
                $id = (string)($_POST['source'] ?? '');
                $body = (string)($_POST['index'] ?? '');
                if ($body === '' && isset($_FILES['index']['tmp_name']) && is_uploaded_file($_FILES['index']['tmp_name'])) {
                    $body = (string)file_get_contents($_FILES['index']['tmp_name']);
                }
                if (strlen($body) > 8 * 1048576) {
                    throw new IkonyException('Indeks jest za duży.', 413);
                }
                return ['source' => $id, 'count' => count(Search::importIndex($id, $body))];

            case 'diag':
                Http::resetFailures();
                return ['checks' => Diagnostics::run()];

            case 'settings':
                $in = [];
                foreach (array_keys(Config::DEFAULTS) as $k) {
                    if (isset($_POST[$k])) {
                        $in[$k] = is_array($_POST[$k]) ? implode(',', $_POST[$k]) : (string)$_POST[$k];
                    }
                }
                if (isset($_POST['SOURCES']) && $_POST['SOURCES'] === '') {
                    $in['SOURCES'] = '';
                }
                return ['settings' => Config::save($in)];

            case 'refresh_index':
                Http::resetFailures();
                Http::setDeadline(45);
                $removed = Search::clearCache();
                $status = [];
                foreach (Search::ensure(Config::sources(), true) as $id => $st) {
                    $status[$id] = $st['state'] === 'error' ? (string)$st['error'] : count(Search::entries($id));
                }
                return ['removed' => $removed, 'indexes' => $status];

            case 'autofill':
                return ['autofill' => AutoFill::run(true, 40.0)];

            case 'repair':
                return ['repair' => Repair::run(true)];

            case 'repair_svg':
                return Repair::svgOf(self::name());
        }
        throw new IkonyException('Nieznana akcja.', 404);
    }

    private static function name(): string
    {
        return require_name(trim((string)($_POST['name'] ?? '')));
    }

    /** @return array<string,mixed> */
    private static function applyRemote(string $name, string $url, string $source, int $size): array
    {
        // An address the administrator typed in himself may point to his own network (an icon on a home server);
        // search results come from the public CDNs and stay subject to the public-address rule.
        $res = Http::get($url, ImageTools::MAX_BYTES, 20, $source === 'url');
        $fmt = ImageTools::detect($res['body']);
        if ($fmt === null) {
            $hint = strpos($res['type'], 'text/html') === 0 ? ' Adres prowadzi do strony WWW, a nie do pliku graficznego.' : '';
            throw new IkonyException('Pobrany plik nie jest obsługiwanym obrazem (PNG, JPG, GIF, WEBP, BMP, SVG).' . $hint, 415);
        }
        try {
            $png = ImageTools::toPng($res['body'], $size);
        } catch (IkonyException $e) {
            if (!empty($e->extra['needs_raster'])) {
                $e->extra['source'] = $source;
                $e->extra['source_url'] = $url;
            }
            throw $e;
        }
        return IconStore::apply($name, $png, ['source' => $source, 'source_url' => $url, 'format' => $fmt]);
    }

    /** @return array<string,mixed> */
    private static function upload(string $name, int $size): array
    {
        $f = $_FILES['icon'] ?? null;
        if (!is_array($f) || !isset($f['error'])) {
            throw new IkonyException('Nie wybrano pliku.', 422);
        }
        switch ((int)$f['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new IkonyException('Plik jest za duży (limit 5 MB / limit PHP upload_max_filesize).', 413);
            case UPLOAD_ERR_NO_FILE:
                throw new IkonyException('Nie wybrano pliku.', 422);
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
                throw new IkonyException('Serwer nie może zapisać przesłanego pliku (brak miejsca w /tmp?).', 500);
            default:
                throw new IkonyException('Przesyłanie pliku nie powiodło się (kod ' . (int)$f['error'] . ').', 400);
        }
        $tmp = (string)$f['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new IkonyException('Nieprawidłowe przesłanie pliku.', 400);
        }
        if ((int)$f['size'] > ImageTools::MAX_BYTES) {
            throw new IkonyException('Plik jest za duży (limit 5 MB).', 413);
        }
        $bin = (string)file_get_contents($tmp);
        @unlink($tmp);
        $fmt = ImageTools::detect($bin);
        try {
            $png = ImageTools::toPng($bin, $size);
        } catch (IkonyException $e) {
            if (!empty($e->extra['needs_raster'])) {
                $e->extra['source'] = 'upload';
            }
            throw $e;
        }
        return IconStore::apply($name, $png, ['source' => 'upload', 'source_url' => null, 'format' => (string)$fmt]);
    }

    /** @return array<string,mixed> */
    private static function listContainers(): array
    {
        $state = IconStore::state();
        $broken = Repair::scan();
        $rows = [];
        $present = [];
        foreach (Docker::containers() as $c) {
            $cls = Docker::classify($c);
            $name = $c['name'];
            $present[$name] = true;
            $custom = is_file(IconStore::customPath($name));
            $entry = $state[$name] ?? [];
            $bad = $broken[$name]['format'] ?? null;
            $rows[] = [
                'name'     => $name,
                'image'    => $c['image'],
                'app'      => Candidates::primary($c),
                'state'    => $c['state'],
                'running'  => $c['running'],
                'type'     => $cls['type'],
                'template' => $cls['template'] !== null ? basename($cls['template']) : null,
                'project'  => $cls['project'],
                'icon'     => IconStore::displayUrl($name),
                'custom'   => $custom,
                'customIcon' => $custom ? IconStore::apiIconUrl($name, 'custom', (int)filemtime(IconStore::customPath($name))) : null,
                'synced'   => IconStore::isSynced($name),
                'source'   => $entry['source'] ?? null,
                'sourceUrl'=> $entry['source_url'] ?? null,
                'appliedAt'=> $entry['applied_at'] ?? null,
                'hasOriginal' => is_file(IconStore::originalPath($name)),
                'via'      => $entry['via'] ?? null,
                'broken'   => $bad,
                'missing'  => !$custom && !IconStore::hasCacheFile($name),
            ];
        }
        $orphans = [];
        foreach (glob(Paths::customDir() . '/*.png') ?: [] as $f) {
            $n = basename($f, '.png');
            if (valid_name($n) && !isset($present[$n])) {
                $orphans[] = ['name' => $n, 'icon' => IconStore::apiIconUrl($n, 'custom', (int)filemtime($f))];
            }
        }
        return ['containers' => $rows, 'orphans' => $orphans, 'env' => self::env()];
    }

    /** @return array<string,mixed> */
    private static function env(): array
    {
        $sources = [];
        foreach (Search::SOURCES as $id => $s) {
            $sources[] = ['id' => $id, 'label' => $s['label']];
        }
        $files = glob(Paths::customDir() . '/*.png') ?: [];
        $bytes = 0;
        foreach ($files as $f) {
            $bytes += (int)@filesize($f);
        }
        return [
            'stats'    => ['custom' => count($files), 'bytes' => $bytes, 'flash' => Paths::flash()],
            'indexes'  => Search::indexUrls(),
            'version'  => VERSION,
            'caps'     => ImageTools::capabilities(),
            'settings' => Config::all(),
            'sources'  => $sources,
            'question' => Paths::questionIcon(),
            'autofillSkipped' => AutoFill::skipped(),
        ];
    }

    private static function serveIcon(): void
    {
        $name = require_name((string)($_GET['name'] ?? ''));
        $file = IconStore::fileFor($name, (string)($_GET['kind'] ?? 'custom'));
        if ($file === null) {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo 'not found';
            return;
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
    }

    /**
     * Unraid's auto_prepend (local_prepend.php) already validates csrf_token on
     * every POST and then removes it from $_POST. We verify again only when the
     * token is still present (e.g. prepend disabled), and refuse when neither
     * check could have happened.
     */
    /**
     * The UI posts JSON (token in the X-CSRF-Token header), never multipart/form-data:
     * on Unraid 7.4.x a multipart POST hangs in nginx's auth_request subrequest (php-fpm waits for
     * a request body nginx never forwards to /auth-request.php), so every action timed out with 504.
     * JSON is merged into $_POST, so the action handlers stay unchanged; form posts keep working.
     */
    private static function readJsonBody(): void
    {
        $ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? '')));
        if (strpos($ct, 'application/json') !== 0) {
            return;
        }
        $max = 20 * 1048576;
        $raw = (string)file_get_contents('php://input', false, null, 0, $max + 1);
        if (strlen($raw) > $max) {
            throw new IkonyException('Przesłane dane są za duże.', 413);
        }
        $in = json_decode($raw, true);
        if (!is_array($in)) {
            throw new IkonyException('Nieprawidłowe dane (oczekiwano JSON).', 400);
        }
        foreach ($in as $k => $v) {
            if (!is_string($k)) {
                continue;
            }
            if (is_bool($v)) {
                $_POST[$k] = $v ? '1' : '0';
            } elseif (is_scalar($v)) {
                $_POST[$k] = (string)$v;
            } elseif (is_array($v)) {
                $_POST[$k] = array_values(array_map(static fn($x) => is_scalar($x) ? (string)$x : '', $v));
            }
        }
    }

    private static function checkCsrf(): void
    {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if ($token === null) {
            if (function_exists('csrf_terminate')) {
                return; // validated by Unraid's local_prepend.php
            }
            throw new IkonyException('Brak tokenu CSRF.', 403);
        }
        $ini = @parse_ini_file(Paths::varIni());
        $expected = is_array($ini) ? (string)($ini['csrf_token'] ?? '') : '';
        if ($expected === '' || !hash_equals($expected, (string)$token)) {
            throw new IkonyException('Nieprawidłowy token CSRF – odśwież stronę.', 403);
        }
    }

    /** @param array<string,mixed> $data */
    private static function json(array $data, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
