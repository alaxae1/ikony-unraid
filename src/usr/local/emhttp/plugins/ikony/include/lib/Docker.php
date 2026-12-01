<?php
/*
 * Ikony - Docker Engine access (unix socket first, docker CLI as fallback).
 */

declare(strict_types=1);

namespace Ikony;

final class Docker
{
    /** @var array<int,array<string,mixed>>|null */
    private static ?array $cache = null;

    /**
     * All containers (running and stopped), normalised.
     *
     * @return array<int,array{name:string,id:string,image:string,state:string,status:string,running:bool,labels:array<string,string>}>
     */
    public static function containers(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $fixture = getenv('IKONY_DOCKER_FIXTURE');
        if ($fixture !== false && $fixture !== '') {
            $raw = Fs::readJson($fixture);
        } else {
            $raw = self::fromSocket();
            if ($raw === null) {
                $raw = self::fromCli();
            }
        }
        if ($raw === null) {
            throw new IkonyException('Usługa Docker nie działa lub jest niedostępna. Uruchom Dockera (Ustawienia → Docker) i odśwież stronę.', 503);
        }
        $out = [];
        foreach ($raw as $c) {
            $name = ltrim((string)($c['Names'][0] ?? ''), '/');
            if ($name === '' || !valid_name($name)) {
                continue;
            }
            $labels = is_array($c['Labels'] ?? null) ? array_map('strval', $c['Labels']) : [];
            $state = strtolower((string)($c['State'] ?? ''));
            $out[] = [
                'name'    => $name,
                'id'      => substr((string)($c['Id'] ?? ''), 0, 12),
                'image'   => (string)($c['Image'] ?? ''),
                'state'   => $state,
                'status'  => (string)($c['Status'] ?? ''),
                'running' => $state === 'running',
                'labels'  => $labels,
            ];
        }
        usort($out, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return self::$cache = $out;
    }

    /** @return array<string,mixed>|null */
    public static function find(string $name): ?array
    {
        foreach (self::containers() as $c) {
            if ($c['name'] === $name) {
                return $c;
            }
        }
        return null;
    }

    /** @return string[] */
    public static function names(): array
    {
        return array_column(self::containers(), 'name');
    }

    /** @return array<int,array<string,mixed>>|null */
    private static function fromSocket(): ?array
    {
        $sock = Paths::dockerSocket();
        if (!file_exists($sock) || !function_exists('curl_init') || !defined('CURLOPT_UNIX_SOCKET_PATH')) {
            return null;
        }
        $ch = curl_init('http://localhost/containers/json?all=1');
        curl_setopt_array($ch, [
            CURLOPT_UNIX_SOCKET_PATH => $sock,
            CURLOPT_RETURNTRANSFER   => true,
            CURLOPT_CONNECTTIMEOUT   => 3,
            CURLOPT_TIMEOUT          => 10,
            CURLOPT_PROXY            => '',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($body) || $code !== 200) {
            return null;
        }
        $j = json_decode($body, true);
        return is_array($j) ? $j : null;
    }

    /** @return array<int,array<string,mixed>>|null */
    private static function fromCli(): ?array
    {
        $bin = trim((string)@shell_exec('command -v docker 2>/dev/null'));
        if ($bin === '') {
            return null;
        }
        $lines = [];
        $rc = 1;
        exec('timeout 15 docker ps -a --no-trunc --format ' . escapeshellarg('{{json .}}') . ' 2>/dev/null', $lines, $rc);
        if ($rc !== 0) {
            return null;
        }
        $out = [];
        foreach ($lines as $line) {
            $j = json_decode($line, true);
            if (!is_array($j)) {
                continue;
            }
            $labels = [];
            foreach (explode(',', (string)($j['Labels'] ?? '')) as $pair) {
                if (strpos($pair, '=') !== false) {
                    [$k, $v] = explode('=', $pair, 2);
                    $labels[$k] = $v;
                }
            }
            $out[] = [
                'Names'  => ['/' . ($j['Names'] ?? '')],
                'Id'     => $j['ID'] ?? '',
                'Image'  => $j['Image'] ?? '',
                'State'  => $j['State'] ?? '',
                'Status' => $j['Status'] ?? '',
                'Labels' => $labels,
            ];
        }
        return $out;
    }

    /**
     * Classify a container: native (dockerMan template), compose, or other.
     *
     * @param array<string,mixed> $c
     * @return array{type:string,template:?string,project:?string}
     */
    public static function classify(array $c): array
    {
        $labels   = $c['labels'];
        $managed  = $labels['net.unraid.docker.managed'] ?? '';
        $project  = $labels['com.docker.compose.project'] ?? null;
        $template = Templates::findByName($c['name']);

        if ($managed === 'composeman' || ($project !== null && $managed !== 'dockerman')) {
            return ['type' => 'compose', 'template' => null, 'project' => $project];
        }
        if ($template !== null) {
            return ['type' => 'native', 'template' => $template, 'project' => null];
        }
        if ($managed === 'dockerman') {
            // dockerMan container whose user template was deleted: handled via cache only.
            return ['type' => 'native', 'template' => null, 'project' => null];
        }
        return ['type' => 'other', 'template' => null, 'project' => null];
    }

    /** Short app name from an image reference: "lscr.io/linuxserver/plex:latest" -> "plex". */
    public static function imageBase(string $image): string
    {
        $image = preg_replace('/@sha256:[a-f0-9]+$/i', '', $image) ?? $image;
        $last = basename(str_replace(':', '/', preg_replace('/:[^\/:]+$/', '', $image) ?? $image));
        return strtolower($last);
    }
}
