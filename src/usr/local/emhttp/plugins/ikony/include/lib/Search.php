<?php
/*
 * Ikony - icon search across free self-hosted icon collections.
 *
 * Each collection publishes a machine-readable index in its GitHub repo:
 *   homarr-labs/dashboard-icons  -> tree.json   ({"png":[...],"svg":[...],"webp":[...]})
 *   walkxcode/dashboard-icons    -> tree.json   (archived predecessor; today the same file as homarr)
 *   selfhst/icons                -> index.json  ([{Name, Reference, Light, Dark, Tags}...])
 * The indexes are downloaded in parallel, reduced to a compact list and cached in RAM
 * (/tmp/ikony) for 24 h; after that they are re-validated with ETag / If-Modified-Since
 * (a 304 costs a few hundred bytes). When offline, a stale cache is used. Matching is done
 * locally, so a search costs no API calls and is not subject to GitHub rate limits.
 */

declare(strict_types=1);

namespace Ikony;

final class Search
{
    public const TTL = 86400;

    /** Score an automatic match needs: exact slug (100) or exact slug of a light/dark variant (96-4). */
    public const AUTO_MIN_SCORE = 96.0;

    /**
     * Slugs that describe a platform or a role, not an application. They only match when the query
     * is exactly that word, so "unraid-caddy" never gets the Unraid logo and "docker-socket-proxy"
     * never gets the Docker whale.
     */
    public const GENERIC = [
        'unraid', 'docker', 'linux', 'server', 'servers', 'app', 'apps', 'web', 'data', 'tools', 'default',
        'container', 'containers', 'service', 'services', 'demo', 'test', 'my', 'new', 'main', 'core', 'base', 'stack',
    ];

    public const SOURCES = [
        'homarr' => [
            'label' => 'Dashboard Icons (homarr-labs)',
            'index' => 'https://raw.githubusercontent.com/homarr-labs/dashboard-icons/main/tree.json',
            'index_mirror' => 'https://cdn.jsdelivr.net/gh/homarr-labs/dashboard-icons@main/tree.json',
            'kind'  => 'tree',
            'github'   => 'https://raw.githubusercontent.com/homarr-labs/dashboard-icons/main/png/',
            'jsdelivr' => 'https://cdn.jsdelivr.net/gh/homarr-labs/dashboard-icons/png/',
        ],
        'selfhst' => [
            'label' => 'selfh.st/icons',
            'index' => 'https://raw.githubusercontent.com/selfhst/icons/main/index.json',
            'index_mirror' => 'https://cdn.jsdelivr.net/gh/selfhst/icons@main/index.json',
            'kind'  => 'selfhst',
            'github'   => 'https://raw.githubusercontent.com/selfhst/icons/main/png/',
            'jsdelivr' => 'https://cdn.jsdelivr.net/gh/selfhst/icons/png/',
        ],
        'walkxcode' => [
            'label' => 'Dashboard Icons (walkxcode, archiwum)',
            'index' => 'https://raw.githubusercontent.com/walkxcode/dashboard-icons/main/tree.json',
            'index_mirror' => 'https://cdn.jsdelivr.net/gh/walkxcode/dashboard-icons@main/tree.json',
            'kind'  => 'tree',
            'github'   => 'https://raw.githubusercontent.com/walkxcode/dashboard-icons/main/png/',
            'jsdelivr' => 'https://cdn.jsdelivr.net/gh/walkxcode/dashboard-icons/png/',
        ],
    ];

    /** @var array<string,array<int,array{slug:string,name:string,words:string[]}>> */
    private static array $memo = [];

    /** Hosts the apply endpoint trusts for icon downloads coming from search results. */
    public static function allowedHosts(): array
    {
        return ['raw.githubusercontent.com', 'cdn.jsdelivr.net'];
    }

    /** Download URL of a catalogue icon (PNG) on the configured CDN. */
    public static function urlFor(string $source, string $slug, ?string $cdn = null): string
    {
        $cdn = $cdn ?? Config::get('CDN');
        $base = self::SOURCES[$source][$cdn] ?? self::SOURCES[$source]['github'];
        return $base . rawurlencode($slug) . '.png';
    }

    /**
     * @return array{query:string,results:array<int,array<string,mixed>>,errors:array<string,string>,stale:string[]}
     */
    public static function run(string $query, ?array $sources = null, ?int $limit = null): array
    {
        $q = self::normalize($query);
        if (strlen($q) < 2) {
            throw new IkonyException('Wpisz co najmniej 2 znaki.', 422);
        }
        $sources = $sources ?? Config::sources();
        $limit = $limit ?? (int)Config::get('MAX_RESULTS');
        $cdn = Config::get('CDN');

        [$errors, $stale] = self::load($sources);
        $scored = [];
        $seen = [];
        foreach ($sources as $id) {
            if (!isset(self::SOURCES[$id]) || isset($errors[$id])) {
                continue;
            }
            foreach (self::entries($id) as $e) {
                $score = self::score($q, $e['slug'], $e['words']);
                if ($score <= 0) {
                    continue;
                }
                $key = $e['slug'];
                if (isset($seen[$key])) {
                    continue; // same icon already offered by a higher-priority source
                }
                $seen[$key] = true;
                $scored[] = [
                    'score'  => $score,
                    'source' => $id,
                    'label'  => self::SOURCES[$id]['label'],
                    'slug'   => $e['slug'],
                    'name'   => $e['name'],
                    'url'    => self::urlFor($id, $e['slug'], $cdn),
                ];
            }
        }
        usort($scored, static function ($a, $b) {
            return [$b['score'], strlen($a['slug']), $a['slug']] <=> [$a['score'], strlen($b['slug']), $b['slug']];
        });
        return [
            'query'   => $q,
            'results' => array_slice($scored, 0, $limit),
            'errors'  => $errors,
            'stale'   => $stale,
        ];
    }

    /**
     * Best catalogue icon for a list of candidate names (most trustworthy first). The first
     * candidate wins a tie; a later one only wins with a strictly higher score. Indexes must
     * already be loaded (see ensure()).
     *
     * @param string[] $candidates
     * @param string[]|null $sources
     * @return array{score:float,source:string,slug:string,name:string,url:string,query:string}|null
     */
    public static function best(array $candidates, ?array $sources = null): ?array
    {
        $sources = $sources ?? Config::sources();
        $cdn = Config::get('CDN');
        $best = null;
        foreach ($candidates as $cand) {
            $q = self::normalize((string)$cand);
            if (strlen($q) < 2) {
                continue;
            }
            foreach ($sources as $id) {
                if (!isset(self::SOURCES[$id])) {
                    continue;
                }
                foreach (self::entries($id) as $e) {
                    $score = self::score($q, $e['slug'], $e['words']);
                    if ($score <= 0) {
                        continue;
                    }
                    if ($best === null || $score > $best['score']
                        || ($score === $best['score'] && $q === $best['query'] && strlen($e['slug']) < strlen($best['slug']))) {
                        $best = [
                            'score'  => $score,
                            'source' => $id,
                            'slug'   => $e['slug'],
                            'name'   => $e['name'],
                            'url'    => self::urlFor($id, $e['slug'], $cdn),
                            'query'  => $q,
                        ];
                    }
                }
            }
        }
        return $best;
    }

    public static function normalize(string $s): string
    {
        $s = strtolower(trim($s));
        if (strpbrk($s, '/:') !== false) {
            $base = Docker::imageBase($s); // image reference -> application name
            $s = $base !== '' ? $base : $s;
        }
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return trim($s, '-');
    }

    /** @param string[] $words */
    public static function score(string $q, string $slug, array $words): float
    {
        $qc = str_replace('-', '', $q);
        $sc = str_replace('-', '', $slug);
        $variant = (bool)preg_match('/-(light|dark)$/', $slug);
        $baseSlug = preg_replace('/-(light|dark)$/', '', $slug) ?? $slug;
        $bc = str_replace('-', '', $baseSlug);
        $penalty = $variant ? 4 : 0;

        if ($q === $slug || $qc === $sc) return 100;
        if ($q === $baseSlug || $qc === $bc) return 96 - $penalty;
        if (in_array($baseSlug, self::GENERIC, true)) {
            return 0; // platform words match only exactly
        }
        if (strpos($sc, $qc) === 0) return 85 - min(20, strlen($sc) - strlen($qc)) * 0.5 - $penalty;
        // the whole name starts with this slug at a word boundary ("home-assistant-supervisor" -> home-assistant),
        // never in the middle of a word ("mostek" is not "mos")
        if (strlen($bc) >= 4 && strncmp($q . '-', $baseSlug . '-', strlen($baseSlug) + 1) === 0) return 75 - $penalty;
        if (strlen($qc) >= 4 && strpos($sc, $qc) !== false) return 65 - min(20, strlen($sc) - strlen($qc)) * 0.5 - $penalty;
        foreach ($words as $w) {
            if ($w === $qc) return 70 - $penalty;
        }
        // token match ("home-assistant" vs "homeassistant-supervisor")
        $tokens = array_filter(explode('-', $q), static fn($t) => strlen($t) >= 3);
        if (count($tokens) > 1) {
            $hit = 0;
            foreach ($tokens as $t) {
                if (strpos($sc, $t) !== false) $hit++;
            }
            if ($hit === count($tokens)) return 60 - $penalty;
        }
        // fuzzy suggestions for the manual search only: always below every real match tier
        if (strlen($qc) >= 5 && strlen($bc) >= 5) {
            similar_text($qc, $bc, $pct);
            if ($pct >= 85) return min(49.0, $pct * 0.5) - $penalty;
            if (strlen($bc) >= 6 && levenshtein($qc, $bc) <= 1) return 45 - $penalty;
        }
        return 0;
    }

    /* ------------------------------------------------------------------ *
     * Index loading (parallel, conditional, RAM cache)
     * ------------------------------------------------------------------ */

    private static function indexFile(string $id): string
    {
        return Paths::tmp() . "/index-{$id}.json";
    }

    private static function metaFile(string $id): string
    {
        return Paths::tmp() . "/index-{$id}.meta.json";
    }

    /** Last time the cached index was confirmed up to date (not the file's mtime: a 304 only touches the meta). */
    private static function checkedAt(string $id): int
    {
        $m = Fs::readJson(self::metaFile($id));
        if (isset($m['t'])) {
            return (int)$m['t'];
        }
        return is_file(self::indexFile($id)) ? (int)filemtime(self::indexFile($id)) : 0;
    }

    /**
     * Make sure the indexes of $ids are in the RAM cache and up to date. All stale indexes are
     * fetched at the same time; a failed primary URL is retried on the jsDelivr mirror.
     *
     * @param string[] $ids
     * @return array<string,array{state:string,error:?string}> state: fresh | revalidated | updated | stale | error
     */
    public static function ensure(array $ids, bool $force = false): array
    {
        $status = [];
        $need = [];
        foreach ($ids as $id) {
            if (!isset(self::SOURCES[$id])) {
                continue;
            }
            $have = is_file(self::indexFile($id));
            if ($have && !$force && time() - self::checkedAt($id) < self::TTL) {
                $status[$id] = ['state' => 'fresh', 'error' => null];
                continue;
            }
            $need[$id] = $have && !$force ? Fs::readJson(self::metaFile($id)) : [];
        }
        if (!$need) {
            return $status;
        }
        foreach (['index', 'index_mirror'] as $round => $urlKey) {
            $reqs = [];
            foreach ($need as $id => $meta) {
                $reqs[$id] = ['url' => self::SOURCES[$id][$urlKey]];
                if ($round === 0 && !empty($meta['etag'])) {
                    $reqs[$id]['etag'] = (string)$meta['etag'];
                } elseif ($round === 0 && !empty($meta['modified'])) {
                    $reqs[$id]['modified'] = (string)$meta['modified'];
                }
            }
            try {
                $res = Http::getMany($reqs, 8 * 1048576, 15, 3);
            } catch (IkonyException $e) {
                foreach (array_keys($need) as $id) {
                    $status[$id] = ['state' => 'error', 'error' => self::SOURCES[$id]['label'] . ': ' . $e->getMessage()];
                }
                $need = [];
                break;
            }
            foreach ($res as $id => $r) {
                $label = self::SOURCES[$id]['label'];
                if ($r['errno'] === 0 && $r['code'] === 304 && is_file(self::indexFile($id))) {
                    self::writeMeta($id, (string)($r['etag'] ?: ($need[$id]['etag'] ?? '')), (string)($r['modified'] ?: ($need[$id]['modified'] ?? '')));
                    $status[$id] = ['state' => 'revalidated', 'error' => null];
                    unset($need[$id]);
                } elseif ($r['errno'] === 0 && $r['code'] === 200 && $r['body'] !== '') {
                    try {
                        self::importIndex($id, $r['body']);
                        self::writeMeta($id, $r['etag'], $r['modified']);
                        $status[$id] = ['state' => 'updated', 'error' => null];
                        unset($need[$id]);
                    } catch (IkonyException $e) {
                        $status[$id] = ['state' => 'error', 'error' => $label . ': ' . $e->getMessage()];
                    }
                } else {
                    $why = $r['errno'] !== 0 ? Http::describe($r['errno'], $r['error'])
                        : ($r['code'] === 404 ? 'Nie znaleziono indeksu (HTTP 404).' : 'Serwer zwrócił błąd HTTP ' . $r['code'] . '.');
                    $status[$id] = ['state' => 'error', 'error' => $label . ': ' . $why];
                }
            }
            if (!$need) {
                break;
            }
        }
        foreach (array_keys($need) as $id) {
            if (is_file(self::indexFile($id)) && Fs::readJson(self::indexFile($id))) {
                $status[$id] = ['state' => 'stale', 'error' => $status[$id]['error'] ?? null]; // offline: use the old copy
            }
        }
        return $status;
    }

    private static function writeMeta(string $id, string $etag, string $modified): void
    {
        try {
            Fs::writeJson(self::metaFile($id), ['t' => time(), 'etag' => $etag, 'modified' => $modified]);
        } catch (IkonyException $e) {
            // /tmp not writable: the index still works for this request
        }
    }

    /**
     * Load the indexes of $sources for matching.
     *
     * @param string[] $sources
     * @return array{0:array<string,string>,1:string[]} [errors by source, stale sources]
     */
    private static function load(array $sources): array
    {
        $errors = [];
        $stale = [];
        foreach (self::ensure($sources) as $id => $st) {
            if ($st['state'] === 'error') {
                $errors[$id] = (string)$st['error'];
            } elseif ($st['state'] === 'stale') {
                $stale[] = $id;
            }
        }
        return [$errors, $stale];
    }

    /**
     * @return array{0:array<int,array{slug:string,name:string,words:string[]}>,1:bool}
     */
    public static function index(string $id, bool $force = false): array
    {
        if (!isset(self::SOURCES[$id])) {
            throw new IkonyException('Nieznane źródło ikon.', 422);
        }
        $st = self::ensure([$id], $force)[$id] ?? ['state' => 'error', 'error' => null];
        if ($st['state'] === 'error') {
            throw new IkonyException((string)($st['error'] ?? self::SOURCES[$id]['label'] . ': brak indeksu.'), 502, ['network' => true]);
        }
        return [self::entries($id), $st['state'] === 'stale'];
    }

    /** @return array<int,array{slug:string,name:string,words:string[]}> */
    public static function entries(string $id): array
    {
        if (!isset(self::$memo[$id])) {
            $data = Fs::readJson(self::indexFile($id));
            self::$memo[$id] = array_values($data);
        }
        return self::$memo[$id];
    }

    /**
     * Parse and cache a raw index (downloaded by the server or, when the server
     * has no internet access, by the browser and posted to the API).
     *
     * @return array<int,array{slug:string,name:string,words:string[]}>
     */
    public static function importIndex(string $id, string $body): array
    {
        if (!isset(self::SOURCES[$id])) {
            throw new IkonyException('Nieznane źródło ikon.', 422);
        }
        $src = self::SOURCES[$id];
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new IkonyException('Nieprawidłowy indeks ikon (' . $src['label'] . ').', 502);
        }
        $entries = $src['kind'] === 'selfhst' ? self::parseSelfhst($json) : self::parseTree($json);
        if (!$entries) {
            throw new IkonyException('Pusty indeks ikon (' . $src['label'] . ').', 502);
        }
        Fs::writeJson(self::indexFile($id), $entries);
        self::$memo[$id] = $entries;
        return $entries;
    }

    /**
     * Same icon on the other CDN (GitHub raw <-> jsDelivr), used as a download fallback.
     */
    public static function mirrorUrl(string $url): ?string
    {
        foreach (self::SOURCES as $src) {
            foreach ([['github', 'jsdelivr'], ['jsdelivr', 'github']] as [$a, $b]) {
                if (strpos($url, $src[$a]) === 0) {
                    return $src[$b] . substr($url, strlen($src[$a]));
                }
            }
        }
        return null;
    }

    /** @return array<string,array{url:string,mirror:string,label:string}> */
    public static function indexUrls(): array
    {
        $out = [];
        foreach (self::SOURCES as $id => $s) {
            $out[$id] = ['url' => $s['index'], 'mirror' => $s['index_mirror'], 'label' => $s['label']];
        }
        return $out;
    }

    public static function clearCache(): int
    {
        $n = 0;
        self::$memo = [];
        foreach (array_merge(glob(Paths::tmp() . '/index-*.json') ?: [], glob(Paths::tmp() . '/index-*.meta.json') ?: []) as $f) {
            if (@unlink($f)) $n++;
        }
        return $n;
    }

    /** @param array<string,mixed> $json */
    private static function parseTree(array $json): array
    {
        $out = [];
        foreach ((array)($json['png'] ?? []) as $file) {
            $slug = preg_replace('/\.png$/i', '', (string)$file) ?? '';
            if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9._-]*$/i', $slug)) {
                continue;
            }
            $out[] = ['slug' => $slug, 'name' => self::pretty($slug), 'words' => []];
        }
        return $out;
    }

    /** @param array<int,mixed> $json */
    private static function parseSelfhst(array $json): array
    {
        $out = [];
        foreach ($json as $row) {
            if (!is_array($row) || empty($row['Reference'])) {
                continue;
            }
            $ref = strtolower((string)$row['Reference']);
            if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/', $ref)) {
                continue;
            }
            $name = (string)($row['Name'] ?? $ref);
            $words = [];
            foreach (array_merge([$name], explode(',', (string)($row['Tags'] ?? ''))) as $w) {
                $w = preg_replace('/[^a-z0-9]+/', '', strtolower($w)) ?? '';
                if ($w !== '') $words[] = $w;
            }
            $words = array_values(array_unique($words));
            $out[] = ['slug' => $ref, 'name' => $name, 'words' => $words];
            if (($row['Light'] ?? '') === 'Yes') {
                $out[] = ['slug' => $ref . '-light', 'name' => $name . ' (light)', 'words' => []];
            }
            if (($row['Dark'] ?? '') === 'Yes') {
                $out[] = ['slug' => $ref . '-dark', 'name' => $name . ' (dark)', 'words' => []];
            }
        }
        return $out;
    }

    private static function pretty(string $slug): string
    {
        return ucwords(str_replace(['-', '_'], ' ', $slug));
    }
}
