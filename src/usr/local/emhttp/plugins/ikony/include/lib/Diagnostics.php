<?php
/*
 * Ikony - self-test shown in Settings -> Ikony -> Diagnostyka.
 * Explains in plain words why searching/downloading icons may fail on a given server.
 */

declare(strict_types=1);

namespace Ikony;

final class Diagnostics
{
    /** @return array<int,array{group:string,label:string,status:string,detail:string}> */
    public static function run(): array
    {
        $r = [];
        $add = static function (string $group, string $label, string $status, string $detail) use (&$r): void {
            $r[] = ['group' => $group, 'label' => $label, 'status' => $status, 'detail' => $detail];
        };

        // --- PHP
        $add('PHP', 'Wersja PHP', version_compare(PHP_VERSION, '7.4', '>=') ? 'ok' : 'error', PHP_VERSION);
        $add('PHP', 'Rozszerzenie cURL', function_exists('curl_init') ? 'ok' : 'error',
            function_exists('curl_version') ? 'libcurl ' . (curl_version()['version'] ?? '?') . ', ' . (curl_version()['ssl_version'] ?? '') : 'brak – pobieranie niemożliwe');
        $caps = ImageTools::capabilities();
        $add('PHP', 'PHP GD (konwersja obrazów)', $caps['gd'] ? 'ok' : 'warn', $caps['gd'] ? ('WEBP: ' . ($caps['webp'] ? 'tak' : 'nie')) : 'brak – akceptowane tylko pliki PNG');
        $add('PHP', 'Rasteryzacja SVG na serwerze', ($caps['imagick'] || $caps['rsvg']) ? 'ok' : 'info',
            $caps['imagick'] ? 'Imagick' : ($caps['rsvg'] ? 'rsvg-convert' : 'brak – SVG konwertuje przeglądarka (to normalne na Unraid)'));

        // --- Docker
        try {
            $n = count(Docker::containers());
            $add('Docker', 'Dostęp do Dockera', 'ok', "{$n} kontenerów");
        } catch (IkonyException $e) {
            $add('Docker', 'Dostęp do Dockera', 'error', $e->getMessage());
        }

        // --- storage
        foreach ([
            ['Pendrive (/boot/config/plugins/ikony)', Paths::flash()],
            ['Cache RAM Unraid', Paths::ramCache()],
            ['Cache trwały (/var/lib/docker/unraid/images)', Paths::diskCache()],
            ['Katalog tymczasowy (/tmp/ikony)', Paths::tmp()],
        ] as [$label, $dir]) {
            $add('Zapis', $label, self::writable($dir) ? 'ok' : 'error', $dir);
        }
        $dj = Paths::dockerJson();
        $add('Zapis', 'docker.json', (is_file($dj) ? is_writable($dj) : self::writable(dirname($dj))) ? 'ok' : 'error',
            is_file($dj) ? $dj : $dj . ' (zostanie utworzony)');

        // --- network
        $proxy = Http::proxy();
        $add('Sieć', 'Proxy', 'info', $proxy !== '' ? $proxy : 'brak (połączenie bezpośrednie)');
        $add('Sieć', 'Certyfikaty CA', Http::caBundle() !== null ? 'ok' : 'warn', Http::caBundle() ?? 'nie znaleziono pakietu CA');
        foreach (['raw.githubusercontent.com', 'cdn.jsdelivr.net'] as $host) {
            $ips = @gethostbynamel($host);
            $add('Sieć', "DNS: {$host}", $ips ? 'ok' : 'error', $ips ? implode(', ', array_slice($ips, 0, 3)) : 'nie można rozwiązać nazwy – sprawdź DNS w Settings → Network Settings');
        }
        if (function_exists('curl_init')) {
            foreach ([
                'GitHub (raw)' => 'https://raw.githubusercontent.com/selfhst/icons/main/png/docker.png',
                'jsDelivr CDN' => 'https://cdn.jsdelivr.net/gh/selfhst/icons/png/docker.png',
            ] as $label => $url) {
                $a = Http::attempt($url, 2 * 1048576, 15, false);
                if ($a['errno'] === 0 && $a['code'] === 200) {
                    $add('Sieć', "HTTPS: {$label}", 'ok', sprintf('%.0f ms, IP %s', $a['time'] * 1000, $a['ip']));
                    continue;
                }
                $b = Http::attempt($url, 2 * 1048576, 15, true);
                if ($b['errno'] === 0 && $b['code'] === 200) {
                    $add('Sieć', "HTTPS: {$label}", 'warn', 'działa tylko po wymuszeniu IPv4 (wtyczka robi to automatycznie). Pierwsza próba: '
                        . ($a['errno'] ? Http::describe($a['errno'], $a['error']) : 'HTTP ' . $a['code']));
                    continue;
                }
                $add('Sieć', "HTTPS: {$label}", 'error', $b['errno'] ? Http::describe($b['errno'], $b['error']) : 'HTTP ' . $b['code']);
            }
        }

        // --- search cache
        foreach (Search::SOURCES as $id => $src) {
            $f = Paths::tmp() . "/index-{$id}.json";
            $on = in_array($id, Config::sources(), true);
            if (!$on) {
                $add('Wyszukiwarka', $src['label'], 'info', 'wyłączone w ustawieniach');
            } elseif (is_file($f)) {
                $n = count(Fs::readJson($f));
                $add('Wyszukiwarka', $src['label'], 'ok', sprintf('%d ikon w indeksie, pobrano %s', $n, date('Y-m-d H:i', (int)filemtime($f))));
            } else {
                $add('Wyszukiwarka', $src['label'], 'info', 'indeks zostanie pobrany przy pierwszym wyszukiwaniu');
            }
        }
        return $r;
    }

    private static function writable(string $dir): bool
    {
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return false;
            }
        }
        $probe = $dir . '/.ikony-probe-' . bin2hex(random_bytes(3));
        $ok = @file_put_contents($probe, 'x') === 1;
        @unlink($probe);
        return $ok;
    }
}
