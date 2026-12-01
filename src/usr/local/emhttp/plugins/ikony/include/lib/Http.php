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

    /**
     * @return array{body:string,type:string,url:string}
     */
    public static function get(string $url, int $maxBytes = 5242880, int $timeout = 20): array
    {
        $url = self::validateUrl($url);
        if (!function_exists('curl_init')) {
            throw new IkonyException('Brak rozszerzenia PHP cURL.', 500);
        }
        $buffer = '';
        $tooBig = false;
        $ch = curl_init($url);
        $opts = [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_ENCODING       => '',
            CURLOPT_SSL_VERIFYPEER => true,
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
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $opts[CURLOPT_PROTOCOLS_STR] = 'http,https';
            $opts[CURLOPT_REDIR_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLPROTO_HTTP')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $opts);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        if ($tooBig) {
            throw new IkonyException(sprintf('Plik jest za duży (limit %d MB).', (int)($maxBytes / 1048576)), 413);
        }
        if ($ok === false || $errno !== 0) {
            throw new IkonyException(self::describeError($errno, $error), 502);
        }
        if ($code >= 400 || $code === 0) {
            $msg = $code === 404 ? 'Nie znaleziono pliku pod podanym adresem (HTTP 404).' : "Serwer zwrócił błąd HTTP {$code}.";
            if ($code === 403 || $code === 429) {
                $msg .= ' Możliwy limit zapytań – spróbuj ponownie za chwilę.';
            }
            throw new IkonyException($msg, 502);
        }
        if ($buffer === '') {
            throw new IkonyException('Serwer zwrócił pusty plik.', 502);
        }
        return ['body' => $buffer, 'type' => strtolower(trim(explode(';', $type)[0])), 'url' => $final ?: $url];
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
