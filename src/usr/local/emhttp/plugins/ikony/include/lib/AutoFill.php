<?php
/*
 * Ikony - give containers that have no icon at all one, automatically.
 *
 * Chain per container (the first that yields a usable image wins):
 *   1. net.unraid.docker.icon label        -> any public http(s) URL
 *   2. dockerMan template <Icon>           -> the same, when Unraid could not fetch it
 *   3. icon catalogues                     -> only an EXACT name match (score >= 96)
 *   4. nothing                             -> Unraid's default question mark stays
 *
 * It never touches a container that already has an icon file in Unraid's cache, a custom
 * icon of the user, or one the user turned off by pressing "Restore" on an automatic icon.
 * It never edits the XML template. Names without a match are remembered in RAM for three
 * days so the cron job does not keep looking them up.
 */

declare(strict_types=1);

namespace Ikony;

final class AutoFill
{
    /** Seconds a "found nothing" verdict is remembered (RAM, lost on reboot). */
    public const NEG_TTL = 259200;

    /** Icons filled in per run; the rest follows on the next run. */
    public const MAX_PER_RUN = 12;

    /* ------------------------------------------------------------------ *
     * Opt-out list (flash, written only when the user restores an automatic icon)
     * ------------------------------------------------------------------ */

    public static function skipFile(): string
    {
        return Paths::flash() . '/autofill-skip.json';
    }

    /** @return string[] */
    public static function skipped(): array
    {
        $j = Fs::readJson(self::skipFile());
        return array_values(array_filter(array_map('strval', (array)($j['names'] ?? [])), 'Ikony\\valid_name'));
    }

    public static function skip(string $name): void
    {
        $names = self::skipped();
        if (!in_array($name, $names, true)) {
            $names[] = $name;
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
            try {
                Fs::writeJson(self::skipFile(), ['names' => $names]);
            } catch (IkonyException $e) {
                log_msg("{$name}: cannot remember the automatic-icon opt-out: " . $e->getMessage());
            }
        }
    }

    public static function unskip(string $name): void
    {
        $names = array_values(array_diff(self::skipped(), [$name]));
        try {
            Fs::writeJson(self::skipFile(), ['names' => $names]);
        } catch (IkonyException $e) {
            // read-only flash: nothing to forget
        }
    }

    /* ------------------------------------------------------------------ *
     * Negative cache (RAM)
     * ------------------------------------------------------------------ */

    private static function negFile(): string
    {
        return Paths::tmp() . '/autofill-neg.json';
    }

    private static function negative(string $name, string $key): bool
    {
        $e = Fs::readJson(self::negFile())[$name] ?? null;
        return is_array($e) && ($e['k'] ?? '') === $key && time() - (int)($e['t'] ?? 0) < self::NEG_TTL;
    }

    private static function rememberNegative(string $name, string $key): void
    {
        $all = Fs::readJson(self::negFile());
        $all[$name] = ['t' => time(), 'k' => $key];
        try {
            Fs::writeJson(self::negFile(), $all);
        } catch (IkonyException $e) {
            // /tmp not writable: the verdict is only lost for the next run
        }
    }

    /* ------------------------------------------------------------------ *
     * Which containers need an icon
     * ------------------------------------------------------------------ */

    /**
     * Containers with no icon file in Unraid's cache, no icon of the user and no opt-out.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function missing(): array
    {
        $skip = array_flip(self::skipped());
        $state = IconStore::state();
        $out = [];
        foreach (Docker::containers() as $c) {
            $n = $c['name'];
            if (isset($skip[$n]) || isset($state[$n]) || is_file(IconStore::customPath($n)) || IconStore::hasCacheFile($n)) {
                continue;
            }
            $out[] = $c;
        }
        return $out;
    }

    /**
     * Turn containers into download options. Indexes must be loaded already (Search::ensure).
     *
     * @param array<int,array<string,mixed>> $containers
     * @return array<int,array{name:string,key:string,options:array<int,array<string,mixed>>}>
     */
    public static function plan(array $containers, bool $ignoreNegative = false): array
    {
        $plan = [];
        foreach ($containers as $c) {
            $tpl = Templates::findByName($c['name']);
            $cand = Candidates::forContainer($c, $tpl !== null ? Templates::getIcon($tpl) : null);
            $key = md5(json_encode([$cand, array_map('strval', Config::sources())]));
            if (!$ignoreNegative && self::negative($c['name'], $key)) {
                continue;
            }
            $options = [];
            if ($cand['label_url'] !== null) {
                $options[] = ['via' => 'label', 'url' => $cand['label_url']];
            }
            if ($cand['template_url'] !== null && $cand['template_url'] !== $cand['label_url']) {
                $options[] = ['via' => 'template', 'url' => $cand['template_url']];
            }
            $hit = Search::best($cand['names']);
            if ($hit !== null && $hit['score'] >= Search::AUTO_MIN_SCORE) {
                $options[] = ['via' => 'catalog:' . $hit['source'], 'url' => $hit['url'], 'slug' => $hit['slug'], 'score' => $hit['score']];
            }
            $plan[] = ['name' => $c['name'], 'key' => $key, 'options' => $options];
        }
        return $plan;
    }

    /* ------------------------------------------------------------------ *
     * Doing it
     * ------------------------------------------------------------------ */

    /**
     * @param array<int,array{name:string,key:string,options:array<int,array<string,mixed>>}> $plan
     * @param (callable(string $url, string $via): string)|null $fetch returns the raw bytes or throws IkonyException
     * @return array{applied:array<int,array<string,string>>,failed:array<int,array<string,string>>,pending:int}
     */
    public static function execute(array $plan, ?callable $fetch = null, int $max = self::MAX_PER_RUN): array
    {
        $fetch = $fetch ?? static function (string $url, string $via): string {
            $urls = [$url];
            if (strpos($via, 'catalog:') === 0 && ($m = Search::mirrorUrl($url)) !== null) {
                $urls[] = $m;
            }
            return Http::getFirst($urls, ImageTools::MAX_BYTES, 15)['body'];
        };
        $size = (int)Config::get('ICON_SIZE');
        $applied = [];
        $failed = [];
        $done = 0;
        foreach ($plan as $i => $item) {
            if ($done >= $max) {
                return ['applied' => $applied, 'failed' => $failed, 'pending' => count($plan) - $i];
            }
            $done++;
            $why = $item['options'] ? '' : 'brak źródła (brak etykiety, ikony w szablonie i dokładnego dopasowania w katalogach)';
            foreach ($item['options'] as $opt) {
                try {
                    $bin = $fetch((string)$opt['url'], (string)$opt['via']);
                    $fmt = ImageTools::detect($bin);
                    if ($fmt === null) {
                        throw new IkonyException('to nie jest obraz', 415);
                    }
                    $png = ImageTools::toPng($bin, $size);
                } catch (IkonyException $e) {
                    $why = (string)$opt['via'] . ': ' . (!empty($e->extra['needs_raster']) ? 'SVG – wymaga rasteryzacji w przeglądarce' : $e->getMessage());
                    if ($e->getCode() === 504 || !empty($e->extra['cached'])) {
                        break; // out of time or host known to be down: stop here, try again next run
                    }
                    continue;
                }
                try {
                    IconStore::apply($item['name'], $png, [
                        'source' => 'auto', 'via' => (string)$opt['via'], 'source_url' => (string)$opt['url'],
                        'format' => $fmt, 'no_template' => true,
                    ]);
                    $applied[] = ['name' => $item['name'], 'via' => (string)$opt['via'], 'url' => (string)$opt['url']];
                    continue 2;
                } catch (IkonyException $e) {
                    $why = 'zapis: ' . $e->getMessage();
                }
            }
            $failed[] = ['name' => $item['name'], 'reason' => $why];
            if (!empty($item['key']) && ($why === '' || strpos($why, 'brak źródła') === 0 || strpos($why, '404') !== false || strpos($why, 'to nie jest obraz') !== false)) {
                self::rememberNegative($item['name'], (string)$item['key']);
            }
        }
        return ['applied' => $applied, 'failed' => $failed, 'pending' => 0];
    }

    /**
     * One full run: find containers without an icon, load the indexes (only when there is
     * something to look up), plan, fetch, apply.
     *
     * @return array<string,mixed>
     */
    public static function run(bool $force = false, ?float $budget = null): array
    {
        if (!$force && Config::get('AUTO_FILL') !== 'yes') {
            return ['enabled' => false, 'missing' => 0, 'applied' => [], 'failed' => [], 'pending' => 0];
        }
        $missing = self::missing();
        if (!$missing) {
            return ['enabled' => true, 'missing' => 0, 'applied' => [], 'failed' => [], 'pending' => 0];
        }
        Http::setDeadline($budget ?? 40.0);
        Search::ensure(Config::sources());
        $plan = self::plan($missing, $force);
        $res = self::execute($plan);
        return ['enabled' => true, 'missing' => count($missing)] + $res;
    }
}
