<?php
/*
 * Ikony - icon search across free self-hosted icon collections.
 *
 * Each collection publishes a machine-readable index in its GitHub repo:
 *   homarr-labs/dashboard-icons  -> tree.json   ({"png":[...],"svg":[...],"webp":[...]})
 *   walkxcode/dashboard-icons    -> tree.json   (archived predecessor, same format)
 *   selfhst/icons                -> index.json  ([{Name, Reference, Light, Dark, Tags}...])
 * The index is downloaded once, reduced to a compact list and cached in RAM
 * (/tmp/ikony) for 24 h. When offline, a stale cache is used. Matching is done
 * locally, so a search costs no API calls and is not subject to GitHub rate limits.
 */

declare(strict_types=1);

namespace Ikony;

final class Search
{
    public const TTL = 86400;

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

    /** Hosts the apply endpoint trusts for icon downloads coming from search results. */
    public static function allowedHosts(): array
    {
        return ['raw.githubusercontent.com', 'cdn.jsdelivr.net'];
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

        $errors = [];
        $stale = [];
        $scored = [];
        $seen = [];
        foreach ($sources as $id) {
            if (!isset(self::SOURCES[$id])) {
                continue;
            }
            try {
                [$entries, $isStale] = self::index($id);
                if ($isStale) {
                    $stale[] = $id;
                }
            } catch (IkonyException $e) {
                $errors[$id] = $e->getMessage();
                continue;
            }
            $base = self::SOURCES[$id][$cdn] ?? self::SOURCES[$id]['github'];
            foreach ($entries as $e) {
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
                    'url'    => $base . rawurlencode($e['slug']) . '.png',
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
        if (strpos($sc, $qc) === 0) return 85 - min(20, strlen($sc) - strlen($qc)) * 0.5 - $penalty;
        if (strlen($bc) >= 3 && strpos($qc, $bc) === 0) return 75 - $penalty;
        if (strlen($qc) >= 3 && strpos($sc, $qc) !== false) return 65 - min(20, strlen($sc) - strlen($qc)) * 0.5 - $penalty;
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
        if (strlen($qc) >= 4) {
            similar_text($qc, $bc, $pct);
            if ($pct >= 78) return $pct * 0.6 - $penalty;
            $lev = levenshtein($qc, $bc);
            if ($lev <= 1 && strlen($bc) >= 4) return 50 - $penalty;
        }
        return 0;
    }

    /**
     * @return array{0:array<int,array{slug:string,name:string,words:string[]}>,1:bool}
     */
    public static function index(string $id, bool $force = false): array
    {
        $src = self::SOURCES[$id];
        $file = Paths::tmp() . "/index-{$id}.json";
        $fresh = is_file($file) && (time() - (int)filemtime($file)) < self::TTL;
        if ($fresh && !$force) {
            $data = Fs::readJson($file);
            if ($data) {
                return [$data, false];
            }
        }
        try {
            $res = Http::getFirst([$src['index'], $src['index_mirror']], 8 * 1048576, 15);
            return [self::importIndex($id, $res['body']), false];
        } catch (IkonyException $e) {
            if (is_file($file)) {
                $data = Fs::readJson($file);
                if ($data) {
                    return [$data, true]; // offline: use stale cache
                }
            }
            throw new IkonyException($src['label'] . ': ' . $e->getMessage(), 502, $e->extra);
        }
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
        Fs::writeJson(Paths::tmp() . "/index-{$id}.json", $entries);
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
        foreach (glob(Paths::tmp() . '/index-*.json') ?: [] as $f) {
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
