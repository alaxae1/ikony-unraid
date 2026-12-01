<?php
/*
 * Ikony - hardened HTTP(S) downloader (size limits, protocol whitelist,
 * clear Polish error messages for offline / DNS / timeout situations).
 */

declare(strict_types=1);

namespace Ikony;

final class Http
{
    public const UA = 'ikony-unraid/' . VERSION . ' (+https://github.com/alaxae1/ikony-unraid)';

    public static function validateUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048) {
            throw new IkonyException('Podaj prawidłowy adres URL (maks. 2048 znaków).', 422);
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new IkonyException('Obsługiwane są tylko adresy http:// i https://.', 422);
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new IkonyException('Adres URL nie może zawierać danych logowania.', 422);
        }
        return $url;
    }

    /** cURL error numbers that mean "the network path failed" (DNS, connect, TLS, timeout, proxy). */
    public const NETWORK_ERRNOS = [5, 6, 7, 28, 35, 51, 52, 55, 56, 58, 60, 77];

    /**
     * Download a URL. Network failures are retried once with IPv4 forced (broken
     * IPv6 is the most common reason for failing downloads on Unraid) and with an
     * explicit CA bundle. Unraid's proxy (Settings -> Management Access / proxy.ini)
     * is honoured for both http and https.
     *
     * @return array{body:string,type:string,url:string}
     */
    public static function get(string $url, int $maxBytes = 5242880, int $timeout = 20): array
    {
        $url = self::validateUrl($url);
        if (!function_exists('curl_init')) {
            throw new IkonyException('Brak rozszerzenia PHP cURL.', 500);
        }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $recent = self::recentFailure($host);
        if ($recent !== null) {
            // Same host failed moments ago: do not make the user wait for another timeout.
            throw new IkonyException($recent . " [{$host}]", 502, ['network' => true, 'cached' => true]);
        }
        $res = self::attempt($url, $maxBytes, self::budget($timeout), false);
        // Retry with IPv4 + explicit CA bundle, but only when the first attempt failed
        // quickly (DNS/connect/TLS). A full timeout would only double the waiting time.
        if ($res['errno'] !== 0 && in_array($res['errno'], self::NETWORK_ERRNOS, true)
            && $res['errno'] !== 28 && self::remaining() > 3) {
            $retry = self::attempt($url, $maxBytes, self::budget($timeout), true);
            if ($retry['errno'] === 0) {
                $res = $retry;
            }
        }
        if ($res['tooBig']) {
            throw new IkonyException(sprintf('Plik jest za duży (limit %d MB).', (int)($maxBytes / 1048576)), 413);
        }
        if ($res['errno'] !== 0) {
            $msg = self::describeError($res['errno'], $res['error']);
            log_msg("download failed: {$host} curl#{$res['errno']} {$res['error']}");
            self::rememberFailure($host, $msg);
            throw new IkonyException($msg . " [{$host}]", 502, ['network' => true]);
        }
        self::forgetFailure($host);
        $code = $res['code'];
        if ($code >= 400 || $code === 0) {
            $msg = $code === 404 ? 'Nie znaleziono pliku pod podanym adresem (HTTP 404).' : "Serwer zwrócił błąd HTTP {$code}.";
            if ($code === 403 || $code === 429) {
                $msg .= ' Możliwy limit zapytań – spróbuj ponownie za chwilę.';
            }
            throw new IkonyException($msg, 502, ['network' => $code >= 500 || $code === 429 || $code === 403]);
        }
        if ($res['body'] === '') {
            throw new IkonyException('Serwer zwrócił pusty plik.', 502);
        }
        return ['body' => $res['body'], 'type' => $res['type'], 'url' => $res['url'] ?: $url];
    }

    /** Absolute time (microtime) after which no new download is started in this request. */
    private static ?float $deadline = null;

    /** Seconds a failed host is skipped (no internet, DNS, firewall) before it is tried again. */
    public const FAIL_TTL = 90;

    /** @var array<string,array{t:int,msg:string}>|null */
    private static ?array $failures = null;

    /** Limit the total time spent downloading in the current request (null = no limit). */
    public static function setDeadline(?float $seconds): void
    {
        self::$deadline = $seconds === null ? null : microtime(true) + $seconds;
    }

    public static function remaining(): float
    {
        return self::$deadline === null ? 3600.0 : self::$deadline - microtime(true);
    }

    private static function budget(int $timeout): int
    {
        $left = (int)floor(self::remaining());
        if ($left < 2) {
            throw new IkonyException('Przekroczono łączny czas pobierania – serwer nie odpowiada wystarczająco szybko.', 504, ['network' => true]);
        }
        return max(2, min($timeout, $left));
    }

    private static function failFile(): string
    {
        return Paths::tmp() . '/netfail.json';
    }

    /** @return array<string,array{t:int,msg:string}> */
    private static function failures(): array
    {
        if (self::$failures === null) {
            $f = Fs::readJson(self::failFile());
            self::$failures = [];
            foreach ($f as $h => $v) {
                if (is_array($v) && isset($v['t'], $v['msg']) && time() - (int)$v['t'] < self::FAIL_TTL) {
                    self::$failures[(string)$h] = ['t' => (int)$v['t'], 'msg' => (string)$v['msg']];
                }
            }
        }
        return self::$failures;
    }

    public static function recentFailure(string $host): ?string
    {
        $f = self::failures();
        return isset($f[$host]) && time() - $f[$host]['t'] < self::FAIL_TTL ? $f[$host]['msg'] : null;
    }

    private static function rememberFailure(string $host, string $msg): void
    {
        self::failures();
        self::$failures[$host] = ['t' => time(), 'msg' => $msg];
        self::saveFailures();
    }

    private static function forgetFailure(string $host): void
    {
        if (isset(self::failures()[$host])) {
            unset(self::$failures[$host]);
            self::saveFailures();
        }
    }

    /** Forget all remembered failures (Diagnostics and "refresh index" always really try). */
    public static function resetFailures(): void
    {
        self::$failures = [];
        @unlink(self::failFile());
    }

    private static function saveFailures(): void
    {
        try {
            Fs::writeJson(self::failFile(), self::$failures ?? []);
        } catch (IkonyException $e) {
            // /tmp not writable: the in-memory copy still helps within this request.
        }
    }

    /** Proxy configured in Unraid (proxy.ini), or '' for a direct connection. */
    public static function proxy(): string
    {
        $env = getenv('IKONY_PROXY');
        if ($env !== false) {
            return $env;
        }
        $ini = @parse_ini_file(Paths::root() . '/var/local/emhttp/proxy.ini', true);
        if (!is_array($ini)) {
            return '';
        }
        foreach (['https_proxy', 'http_proxy'] as $k) {
            if (!empty($ini[$k]) && is_string($ini[$k])) {
                return trim($ini[$k]);
            }
        }
        return '';
    }

    public static function caBundle(): ?string
    {
        foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/certs/ca-bundle.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $f) {
            if (is_file($f) && is_readable($f)) {
                return $f;
            }
        }
        return null;
    }

    /** @return array{errno:int,error:string,code:int,type:string,url:string,body:string,tooBig:bool,time:float,ip:string} */
    public static function attempt(string $url, int $maxBytes, int $timeout, bool $fallback): array
    {
        $buffer = '';
        $tooBig = false;
        $ch = curl_init($url);
        $opts = [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => min(6, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_ENCODING       => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Accept: image/*,application/json;q=0.9,*/*;q=0.5'],
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$buffer, &$tooBig, $maxBytes): int {
                if (strlen($buffer) + strlen($chunk) > $maxBytes) {
                    $tooBig = true;
                    return 0; // abort transfer
                }
                $buffer .= $chunk;
                return strlen($chunk);
            },
        ];
        $proxy = self::proxy();
        if ($proxy !== '') {
            $opts[CURLOPT_PROXY] = $proxy;
        }
        if ($fallback) {
            $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
            $ca = self::caBundle();
            if ($ca !== null) {
                $opts[CURLOPT_CAINFO] = $ca;
            }
        }
        foreach ($opts as $k => $v) {
            curl_setopt($ch, $k, $v);
        }
        // Restrict protocols (also for redirects); option names differ between libcurl versions.
        if (defined('CURLOPT_PROTOCOLS_STR') && @curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https')) {
            @curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
        } elseif (defined('CURLPROTO_HTTP')) {
            @curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            @curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        $ok = curl_exec($ch);
        $out = [
            'errno'  => $ok === false || curl_errno($ch) !== 0 ? (curl_errno($ch) ?: 1) : 0,
            'error'  => curl_error($ch),
            'code'   => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'type'   => strtolower(trim(explode(';', (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0])),
            'url'    => (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
            'body'   => $buffer,
            'tooBig' => $tooBig,
            'time'   => (float)curl_getinfo($ch, CURLINFO_TOTAL_TIME),
            'ip'     => (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP),
        ];
        curl_close($ch);
        if ($tooBig) {
            $out['errno'] = 0;
        }
        return $out;
    }

    /**
     * Try several mirror URLs in order, return the first success.
     *
     * @param string[] $urls
     * @return array{body:string,type:string,url:string}
     */
    public static function getFirst(array $urls, int $maxBytes = 5242880, int $timeout = 20): array
    {
        $last = null;
        foreach ($urls as $u) {
            try {
                return self::get($u, $maxBytes, $timeout);
            } catch (IkonyException $e) {
                if ($e->getCode() === 504 && $last !== null) {
                    throw $last; // out of time: report the real cause, not the deadline
                }
                $last = $e;
                if ($e->getCode() === 413 || $e->getCode() === 504) {
                    throw $e;
                }
            }
        }
        throw $last ?? new IkonyException('Brak adresów do pobrania.', 500);
    }

    public static function describe(int $errno, string $error): string
    {
        return self::describeError($errno, $error);
    }

    private static function describeError(int $errno, string $error): string
    {
        switch ($errno) {
            case 6:  // CURLE_COULDNT_RESOLVE_HOST
            case 5:  // CURLE_COULDNT_RESOLVE_PROXY
                return 'Brak połączenia z internetem lub nie można rozwiązać nazwy hosta (DNS).';
            case 7:  // CURLE_COULDNT_CONNECT
                return 'Nie można połączyć się z serwerem (brak internetu lub serwer niedostępny).';
            case 28: // CURLE_OPERATION_TIMEDOUT
                return 'Przekroczono czas oczekiwania na odpowiedź serwera.';
            case 35: case 51: case 58: case 60: // SSL errors
                return 'Błąd certyfikatu SSL/TLS serwera: ' . $error;
            case 56: // CURLE_RECV_ERROR (also proxy CONNECT refusals)
                return 'Połączenie zostało przerwane lub odrzucone (proxy/zapora sieciowa): ' . $error;
            case 47: // too many redirects
                return 'Zbyt wiele przekierowań.';
            case 1:  // unsupported protocol (blocked redirect)
                return 'Przekierowanie na nieobsługiwany protokół zostało zablokowane.';
            default:
                return 'Błąd pobierania (' . $errno . '): ' . $error;
        }
    }
}
