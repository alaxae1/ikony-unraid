<?php
/*
 * Ikony - hardened HTTP(S) downloader (size limits, protocol whitelist, SSRF guard,
 * hop-by-hop redirect validation, parallel conditional fetches, clear Polish error
 * messages for offline / DNS / timeout situations).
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

    /* ------------------------------------------------------------------ *
     * SSRF guard
     * ------------------------------------------------------------------ */

    /**
     * 'public' | 'private' (RFC 1918, ULA, carrier-grade NAT) | 'blocked' (loopback,
     * link-local incl. cloud metadata, unspecified, multicast, reserved, malformed).
     */
    public static function classifyIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return 'blocked';
        }
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return 'blocked';
        }
        // ::ffff:a.b.c.d -> judge the embedded IPv4 address
        if (strlen($packed) === 16 && substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
            return self::classifyIp(inet_ntop(substr($packed, 12)) ?: '');
        }
        if (strlen($packed) === 16 && ord($packed[0]) === 0xff) {
            return 'blocked'; // IPv6 multicast
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)) {
            return 'blocked'; // 0/8, 127/8, 169.254/16, 240/4, ::, ::1, fe80::/10, ...
        }
        if (strlen($packed) === 4) {
            $n = (int)sprintf('%u', ip2long($ip));
            if ($n >= 0xE0000000 && $n <= 0xEFFFFFFF) {
                return 'blocked'; // 224.0.0.0/4 multicast
            }
            if ($n >= 0x64400000 && $n <= 0x647FFFFF) {
                return 'private'; // 100.64.0.0/10 carrier-grade NAT
            }
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE)) {
            return 'private';
        }
        return 'public';
    }

    /** Hosts exempt from the address check (tests only: IKONY_TRUST_HOSTS=127.0.0.1,localhost). */
    private static function trusted(string $host): bool
    {
        $env = getenv('IKONY_TRUST_HOSTS');
        return $env !== false && $env !== '' && in_array($host, array_map('trim', explode(',', strtolower($env))), true);
    }

    /** @return string[] IPv4 first, then IPv6 */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $v4 = [];
        $v6 = [];
        // Both lookups return false on failure; (array)false would be [false], i.e. an empty "address"
        // that classifyIp() blocks, hiding the real DNS error and the browser fallback.
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        foreach (is_array($records) ? $records : [] as $r) {
            if (!is_array($r)) {
                continue;
            }
            if (!empty($r['ip'])) {
                $v4[] = (string)$r['ip'];
            } elseif (!empty($r['ipv6'])) {
                $v6[] = (string)$r['ipv6'];
            }
        }
        if (!$v4 && !$v6) {
            $list = @gethostbynamel($host);
            foreach (is_array($list) ? $list : [] as $ip) {
                $v4[] = (string)$ip;
            }
        }
        return array_values(array_filter(array_merge($v4, $v6), static fn($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false));
    }

    /**
     * Check where a URL really points before connecting. Returns the address to pin the
     * connection to (null when a proxy resolves the name, or the host is trusted).
     *
     * Rules: loopback, link-local (cloud metadata), unspecified, multicast and reserved
     * addresses are never allowed. Private LAN ranges (RFC 1918, ULA, CGNAT) are refused for
     * addresses that come from a template, a label or the automatic fill, unless the setting
     * ALLOW_LAN_URLS is on. $lan is true for an address the administrator typed in himself.
     *
     * @return array{host:string,port:int,ip:string}|null
     * @throws IkonyException 422 when the address is not allowed
     */
    public static function guard(string $url, bool $lan = false): ?array
    {
        $parts = parse_url(self::validateUrl($url));
        $host = strtolower((string)$parts['host']);
        $host = trim($host, '[]');
        $scheme = strtolower((string)$parts['scheme']);
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (self::trusted($host)) {
            return null;
        }
        $allowLan = $lan || Config::get('ALLOW_LAN_URLS') === 'yes';
        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;
        if (!$literal && self::proxy() !== '') {
            return null; // the proxy resolves the name; only literal addresses can be checked here
        }
        $ips = self::resolve($host);
        if (!$ips) {
            return null; // not resolvable: cURL reports it as a DNS error with a clear message
        }
        $pick = null;
        foreach ($ips as $ip) {
            $class = self::classifyIp($ip);
            if ($class === 'blocked' || ($class === 'private' && !$allowLan)) {
                throw new IkonyException(
                    $class === 'private'
                        ? 'Adres wskazuje na sieć lokalną – zablokowano (adresy z etykiet i szablonów wymagają włączenia opcji „Adresy w sieci lokalnej”).'
                        : 'Adres wskazuje na zarezerwowany lub lokalny adres serwera – zablokowano.',
                    422
                );
            }
            $pick = $pick ?? $ip;
        }
        return $literal ? null : ['host' => $host, 'port' => $port, 'ip' => (string)(strpos((string)$pick, ':') !== false ? '[' . $pick . ']' : $pick)];
    }

    /** Resolve a redirect target against the URL it came from. */
    public static function absolute(string $base, string $location): string
    {
        $location = trim($location);
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        if (strncmp($location, '//', 2) === 0) {
            return ($p['scheme'] ?? 'https') . ':' . $location;
        }
        if ($location !== '' && $location[0] === '/') {
            return $origin . $location;
        }
        $dir = preg_replace('#/[^/]*$#', '/', (string)($p['path'] ?? '/')) ?? '/';
        return $origin . $dir . $location;
    }

    /* ------------------------------------------------------------------ *
     * Single download
     * ------------------------------------------------------------------ */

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
    public static function get(string $url, int $maxBytes = 5242880, int $timeout = 20, bool $lan = false): array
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
        $res = self::attempt($url, $maxBytes, self::budget($timeout), false, $lan);
        // Retry with IPv4 + explicit CA bundle, but only when the first attempt failed
        // quickly (DNS/connect/TLS). A full timeout would only double the waiting time.
        if ($res['errno'] !== 0 && in_array($res['errno'], self::NETWORK_ERRNOS, true)
            && $res['errno'] !== 28 && self::remaining() > 3) {
            $retry = self::attempt($url, $maxBytes, self::budget($timeout), true, $lan);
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
            // Only a broken network path says anything about the host; a redirect loop or a refused
            // protocol is this URL's problem and must not block the next, unrelated download.
            $isNet = in_array($res['errno'], self::NETWORK_ERRNOS, true);
            if ($isNet) {
                self::rememberFailure($host, $msg);
            }
            throw new IkonyException($msg . " [{$host}]", 502, ['network' => $isNet]);
        }
        self::forgetFailure($host);
        $code = $res['code'];
        if ($code >= 400 || $code === 0) {
            $msg = $code === 404 ? 'Nie znaleziono pliku pod podanym adresem (HTTP 404).' : "Serwer zwrócił błąd HTTP {$code}.";
            if ($code === 403 || $code === 429) {
                $msg .= ' Możliwy limit zapytań – spróbuj ponownie za chwilę.';
            }
            throw new IkonyException($msg, 502, ['network' => $code >= 500 || $code === 429 || $code === 403, 'http' => $code]);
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

    /**
     * One request including its redirects. Every hop is validated again (scheme, then the
     * address it resolves to), so a public URL cannot bounce the server onto the local
     * network. Throws IkonyException (422) when a hop points to a blocked address.
     *
     * @return array{errno:int,error:string,code:int,type:string,url:string,body:string,tooBig:bool,time:float,ip:string,location:string,etag:string,modified:string}
     */
    public static function attempt(string $url, int $maxBytes, int $timeout, bool $fallback, bool $lan = false): array
    {
        $cur = $url;
        for ($hop = 0; ; $hop++) {
            $pin = self::guard($cur, $lan);
            $r = self::attemptOnce($cur, $maxBytes, $timeout, $fallback, $pin);
            $r['url'] = $cur;
            $redirect = $r['errno'] === 0 && !$r['tooBig'] && $r['location'] !== ''
                && in_array($r['code'], [301, 302, 303, 307, 308], true);
            if (!$redirect) {
                return $r;
            }
            if ($hop >= self::MAX_REDIRECTS) {
                $r['errno'] = 47;
                $r['error'] = 'too many redirects';
                $r['body'] = '';
                return $r;
            }
            $cur = self::absolute($cur, $r['location']);
        }
    }

    public const MAX_REDIRECTS = 5;

    /**
     * @param array{host:string,port:int,ip:string}|null $pin
     * @param string[] $extraHeaders
     * @return array{errno:int,error:string,code:int,type:string,url:string,body:string,tooBig:bool,time:float,ip:string,location:string,etag:string,modified:string}
     */
    private static function attemptOnce(string $url, int $maxBytes, int $timeout, bool $fallback, ?array $pin, array $extraHeaders = []): array
    {
        $buffer = '';
        $tooBig = false;
        $headers = [];
        $ch = curl_init($url);
        $opts = [
            CURLOPT_FOLLOWLOCATION => false,   // redirects are followed by attempt(), hop by hop
            CURLOPT_CONNECTTIMEOUT => min(6, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_ENCODING       => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => array_merge(['Accept: image/*,application/json;q=0.9,*/*;q=0.5'], $extraHeaders),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }
                return strlen($line);
            },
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
        } elseif ($pin !== null) {
            // Connect to the address that was just validated, not to whatever DNS answers a
            // moment later (DNS rebinding). TLS still verifies the original host name.
            $opts[CURLOPT_RESOLVE] = [$pin['host'] . ':' . $pin['port'] . ':' . $pin['ip']];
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
        // Restrict protocols; option names differ between libcurl versions.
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
            'location' => (string)($headers['location'] ?? ''),
            'etag'     => (string)($headers['etag'] ?? ''),
            'modified' => (string)($headers['last-modified'] ?? ''),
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
                // too big / blocked address / out of time: another mirror would not help
                if (in_array($e->getCode(), [413, 422, 504], true)) {
                    throw $e;
                }
            }
        }
        throw $last ?? new IkonyException('Brak adresów do pobrania.', 500);
    }

    /* ------------------------------------------------------------------ *
     * Parallel conditional fetch (fixed, trusted URLs only: the icon catalogues)
     * ------------------------------------------------------------------ */

    /**
     * Fetch several URLs at once. Meant for the constant catalogue URLs, never for
     * addresses typed by a user (redirects are followed by libcurl here).
     *
     * @param array<string,array{url:string,etag?:string,modified?:string}> $reqs keyed by caller id
     * @return array<string,array{code:int,body:string,etag:string,modified:string,errno:int,error:string,type:string}>
     */
    public static function getMany(array $reqs, int $maxBytes = 8388608, int $timeout = 15, int $concurrency = 4): array
    {
        $results = [];
        $pending = [];
        foreach ($reqs as $key => $r) {
            $host = strtolower((string)parse_url($r['url'], PHP_URL_HOST));
            $recent = self::recentFailure($host);
            if ($recent !== null) {
                $results[$key] = self::emptyResult(6, $recent);
                continue;
            }
            $pending[$key] = $r;
        }
        if (!$pending || !function_exists('curl_multi_init')) {
            return $results;
        }
        $timeout = self::budget($timeout);
        $mh = curl_multi_init();
        $active = [];
        $queue = array_keys($pending);
        $proxy = self::proxy();
        $start = static function (string $key) use (&$active, $mh, $pending, $maxBytes, $timeout, $proxy): void {
            $r = $pending[$key];
            $state = (object)['buf' => '', 'big' => false, 'h' => []];
            $ch = curl_init($r['url']);
            $hdr = ['Accept: application/json,*/*;q=0.5'];
            if (!empty($r['etag'])) {
                $hdr[] = 'If-None-Match: ' . $r['etag'];
            } elseif (!empty($r['modified'])) {
                $hdr[] = 'If-Modified-Since: ' . $r['modified'];
            }
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => min(6, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_USERAGENT      => self::UA,
                CURLOPT_ENCODING       => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => $hdr,
                CURLOPT_HEADERFUNCTION => static function ($c, string $line) use ($state): int {
                    $p = strpos($line, ':');
                    if ($p !== false) {
                        $state->h[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => static function ($c, string $chunk) use ($state, $maxBytes): int {
                    if (strlen($state->buf) + strlen($chunk) > $maxBytes) {
                        $state->big = true;
                        return 0;
                    }
                    $state->buf .= $chunk;
                    return strlen($chunk);
                },
            ]);
            if ($proxy !== '') {
                curl_setopt($ch, CURLOPT_PROXY, $proxy);
            }
            if (defined('CURLOPT_PROTOCOLS_STR')) {
                @curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
                @curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
            }
            curl_multi_add_handle($mh, $ch);
            $active[(int)$ch] = ['ch' => $ch, 'key' => $key, 'state' => $state];
        };

        $limit = max(1, $concurrency);
        while ($queue && count($active) < $limit) {
            $start((string)array_shift($queue));
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running > 0 && curl_multi_select($mh, 0.5) === -1) {
                usleep(10000);   // some libcurl builds return -1 immediately: do not spin the CPU
            }
            while (($info = curl_multi_info_read($mh)) !== false) {
                $ch = $info['handle'];
                $a = $active[(int)$ch] ?? null;
                if ($a === null) {
                    continue;
                }
                $errno = $info['result'] !== CURLE_OK ? (int)$info['result'] : 0;
                if ($a['state']->big) {
                    $errno = 0;
                }
                $results[$a['key']] = [
                    'code'     => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
                    'body'     => $a['state']->big ? '' : $a['state']->buf,
                    'etag'     => (string)($a['state']->h['etag'] ?? ''),
                    'modified' => (string)($a['state']->h['last-modified'] ?? ''),
                    'errno'    => $a['state']->big ? 1 : $errno,
                    'error'    => $a['state']->big ? 'response too large' : curl_error($ch),
                    'type'     => strtolower(trim(explode(';', (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0])),
                ];
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                unset($active[(int)$ch]);
                if ($queue) {
                    $start((string)array_shift($queue));
                }
            }
        } while ($active && $status === CURLM_OK);
        curl_multi_close($mh);

        foreach ($results as $key => $res) {
            $host = strtolower((string)parse_url($reqs[$key]['url'] ?? '', PHP_URL_HOST));
            if ($host === '') {
                continue;
            }
            if ($res['errno'] !== 0 && in_array($res['errno'], self::NETWORK_ERRNOS, true)) {
                self::rememberFailure($host, self::describeError($res['errno'], $res['error']));
            } elseif ($res['errno'] === 0) {
                self::forgetFailure($host);
            }
        }
        return $results;
    }

    /** @return array{code:int,body:string,etag:string,modified:string,errno:int,error:string,type:string} */
    private static function emptyResult(int $errno, string $error): array
    {
        return ['code' => 0, 'body' => '', 'etag' => '', 'modified' => '', 'errno' => $errno, 'error' => $error, 'type' => ''];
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
