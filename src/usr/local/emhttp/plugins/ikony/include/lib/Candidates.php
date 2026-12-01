<?php
/*
 * Ikony - where an icon for a container can come from, in order of trust:
 *
 *   1. the net.unraid.docker.icon label        (set by whoever built the container)
 *   2. the <Icon> tag of the dockerMan template (set by the app's author / Community Applications)
 *   3. catalogue names derived from the container: its image, its Compose service, its name
 *      (the image says what the app is; the name is whatever the user typed, so it comes last;
 *      words like "server" or "app" are never used as a name)
 *
 * This class only builds the list; fetching and matching live in AutoFill / Search.
 */

declare(strict_types=1);

namespace Ikony;

final class Candidates
{
    /** Prefix of images built locally on an Unraid server ("unraid-caddy-porkbun"); never part of an app's name. */
    private const LOCAL_PREFIXES = ['unraid-'];

    /** Packaging words that are not part of the app's name ("glasstab-server" -> "glasstab"). */
    private const NOISE_SUFFIXES = ['-server', '-app', '-web', '-docker', '-latest', '-community', '-alpine', '-slim'];

    /**
     * @param array{name:string,image:string,labels?:array<string,string>} $c
     * @return array{label_url:?string,template_url:?string,names:string[]}
     */
    public static function forContainer(array $c, ?string $templateIconUrl = null): array
    {
        $labels = is_array($c['labels'] ?? null) ? $c['labels'] : [];
        $names = [];
        $add = static function (string $raw) use (&$names): void {
            $q = Search::normalize($raw);
            if (strlen($q) >= 2 && !in_array($q, $names, true) && !in_array($q, Search::GENERIC, true)) {
                $names[] = $q;
            }
        };

        $base = [Docker::imageBase($c['image'])];
        if (!empty($labels['com.docker.compose.service'])) {
            $base[] = (string)$labels['com.docker.compose.service'];
        }
        $base[] = $c['name'];

        foreach ($base as $raw) {
            $add($raw);
        }
        // Derived, less trustworthy variants come after all the primary names.
        foreach ($base as $raw) {
            foreach (self::variants(Search::normalize($raw)) as $v) {
                $add($v);
            }
        }

        return [
            'label_url'    => self::httpUrl($labels['net.unraid.docker.icon'] ?? null),
            'template_url' => self::httpUrl($templateIconUrl),
            'names'        => $names,
        ];
    }

    /**
     * The query the manual search window starts with. Needs no catalogue (the page lists containers
     * without waiting for the network): the first candidate that is not a locally built image
     * ("unraid-caddy-porkbun" says nothing about the app; the container name "caddy" does).
     *
     * @param array{name:string,image:string,labels?:array<string,string>} $c
     */
    public static function primary(array $c): string
    {
        $names = self::forContainer($c)['names'];
        foreach ($names as $q) {
            if (!self::isLocal($q)) {
                return $q;
            }
        }
        return $names[0] ?? Docker::imageBase($c['image']);
    }

    private static function isLocal(string $q): bool
    {
        foreach (self::LOCAL_PREFIXES as $p) {
            if (strncmp($q, $p, strlen($p)) === 0) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] */
    public static function variants(string $q): array
    {
        $out = [];
        foreach (self::LOCAL_PREFIXES as $p) {
            if (strncmp($q, $p, strlen($p)) === 0 && strlen($q) > strlen($p) + 1) {
                $out[] = substr($q, strlen($p));
            }
        }
        foreach (array_merge([$q], $out) as $cur) {
            foreach (self::NOISE_SUFFIXES as $s) {
                $len = strlen($s);
                if (strlen($cur) > $len + 2 && substr($cur, -$len) === $s) {
                    $out[] = substr($cur, 0, -$len);
                }
            }
            if (preg_match('/^(.+)-\d+$/', $cur, $m)) {   // Compose instance suffix: project-service-1
                $out[] = $m[1];
            }
        }
        return array_values(array_unique($out));
    }

    /** Only plain http(s) URLs count; file:// values written by this plugin itself are not a source. */
    private static function httpUrl($v): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        return preg_match('#^https?://#i', $v) ? $v : null;
    }
}
