<?php
/*
 * Ikony - repair icon files in Unraid's cache that are not real PNGs.
 *
 * Unraid's own downloader (DockerClient::getIcon) saves whatever the server answers under
 * "<container>-icon.png": an SVG, a JPEG, a WebP, an HTML error page. A browser then shows a broken
 * image, because the file is served as image/png. This class finds such files by their content
 * (never by extension) and fixes them:
 *
 *   JPEG / GIF / WEBP / BMP  -> converted to PNG on the server (PHP GD)
 *   SVG                      -> rasterized by Imagick/rsvg when the server has them, otherwise handed
 *                               to the browser (the page rasterizes it and posts the PNG back)
 *   HTML / empty / unknown   -> removed, so Unraid downloads the icon again on its own
 *
 * A fixed icon is stored as a custom icon (so the cron job restores it if Unraid overwrites it
 * again) but the XML template is not touched.
 */

declare(strict_types=1);

namespace Ikony;

final class Repair
{
    /**
     * Cache files that do not start like a PNG.
     *
     * @return array<string,array{format:string,files:string[]}> by container name
     */
    public static function scan(): array
    {
        $names = array_flip(Docker::names());
        $out = [];
        foreach ($names as $name => $_) {
            $name = (string)$name;
            foreach ([IconStore::ramPath($name), IconStore::diskPath($name)] as $f) {
                if (!is_file($f)) {
                    continue;
                }
                $format = self::classify($f);
                if ($format !== 'png') {
                    $out[$name]['format'] = $out[$name]['format'] ?? $format;
                    $out[$name]['files'][] = $f;
                }
            }
        }
        return $out;
    }

    /** 'png' | 'jpeg' | 'gif' | 'webp' | 'bmp' | 'ico' | 'svg' | 'html' | 'empty' | 'unknown' */
    public static function classify(string $file): string
    {
        $size = (int)@filesize($file);
        if ($size === 0) {
            return 'empty';
        }
        $head = (string)@file_get_contents($file, false, null, 0, 4096);
        $fmt = ImageTools::detect($head);
        if ($fmt !== null) {
            return $fmt;
        }
        return preg_match('/^\s*(<!doctype html|<html|<head|<body)/i', $head) ? 'html' : 'unknown';
    }

    /**
     * Fix everything the server can fix by itself.
     *
     * @return array{fixed:string[],removed:string[],needs_browser:string[],failed:array<string,string>}
     */
    public static function run(bool $force = false): array
    {
        $res = ['fixed' => [], 'removed' => [], 'needs_browser' => [], 'failed' => []];
        if (!$force && Config::get('AUTO_REPAIR') !== 'yes') {
            return $res;
        }
        $size = (int)Config::get('ICON_SIZE');
        foreach (self::scan() as $name => $info) {
            $fmt = $info['format'];
            if (in_array($fmt, ['html', 'empty', 'unknown'], true)) {
                foreach ($info['files'] as $f) {
                    @unlink($f);
                }
                $res['removed'][] = $name;
                continue;
            }
            $bin = (string)file_get_contents($info['files'][0]);
            try {
                $png = $fmt === 'svg' ? ImageTools::svgToPng($bin, $size) : ImageTools::toPng($bin, $size);
                IconStore::apply($name, $png, ['source' => 'repair', 'via' => $fmt, 'source_url' => null, 'format' => $fmt, 'no_template' => true]);
                $res['fixed'][] = $name;
            } catch (IkonyException $e) {
                if (!empty($e->extra['needs_raster'])) {
                    $res['needs_browser'][] = $name;
                } else {
                    $res['failed'][$name] = $e->getMessage();
                }
            }
        }
        return $res;
    }

    /**
     * The raw SVG of a broken cache file, for the browser to rasterize.
     *
     * @return array{svg:string}
     */
    public static function svgOf(string $name): array
    {
        require_name($name);
        foreach ([IconStore::ramPath($name), IconStore::diskPath($name)] as $f) {
            if (is_file($f) && self::classify($f) === 'svg') {
                return ['svg' => base64_encode((string)file_get_contents($f))];
            }
        }
        throw new IkonyException('Ten plik ikony nie jest SVG.', 404);
    }
}
