<?php
/*
 * Ikony - image validation and normalisation to square transparent PNG.
 *
 * Raster formats (PNG, JPEG, GIF, WEBP, BMP) are decoded with PHP GD.
 * SVG is rasterised with Imagick or rsvg-convert when present on the server;
 * otherwise the API answers "needs_raster" and the browser rasterises the SVG
 * on a <canvas> and uploads the resulting PNG (works on every stock Unraid).
 */

declare(strict_types=1);

namespace Ikony;

final class ImageTools
{
    public const MAX_BYTES  = 5242880;      // 5 MB
    public const MAX_SIDE   = 8192;         // px
    public const MAX_PIXELS = 40000000;     // decompression-bomb guard

    public static function detect(string $bin): ?string
    {
        if (strncmp($bin, "\x89PNG\r\n\x1a\n", 8) === 0) return 'png';
        if (strncmp($bin, "\xFF\xD8\xFF", 3) === 0)       return 'jpeg';
        if (strncmp($bin, 'GIF87a', 6) === 0 || strncmp($bin, 'GIF89a', 6) === 0) return 'gif';
        if (strncmp($bin, 'RIFF', 4) === 0 && substr($bin, 8, 4) === 'WEBP') return 'webp';
        if (strncmp($bin, 'BM', 2) === 0 && strlen($bin) > 26) return 'bmp';
        if (strncmp($bin, "\x00\x00\x01\x00", 4) === 0)   return 'ico';
        $head = ltrim(substr($bin, 0, 4096), "\xEF\xBB\xBF \t\r\n");
        if (preg_match('/^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?<svg[\s>]/is', $head)) {
            return 'svg';
        }
        return null;
    }

    /** @return array<string,bool> */
    public static function capabilities(): array
    {
        $gd = extension_loaded('gd') && function_exists('imagecreatefromstring');
        return [
            'gd'      => $gd,
            'webp'    => $gd && function_exists('imagecreatefromwebp'),
            'imagick' => self::imagickSvg(),
            'rsvg'    => self::rsvgBinary() !== null,
        ];
    }

    /**
     * Normalise any supported image to a square PNG of at most $size px.
     *
     * @throws IkonyException with extra ['needs_raster'=>true] for SVG that the server cannot rasterise
     */
    public static function toPng(string $bin, int $size): string
    {
        if (strlen($bin) > self::MAX_BYTES) {
            throw new IkonyException('Plik jest za duży (limit 5 MB).', 413);
        }
        $fmt = self::detect($bin);
        if ($fmt === null) {
            throw new IkonyException('Nieobsługiwany lub uszkodzony format pliku. Dozwolone: PNG, JPG, GIF, WEBP, BMP, SVG.', 415);
        }
        if ($fmt === 'svg') {
            return self::svgToPng($bin, $size);
        }
        if ($fmt === 'ico') {
            throw new IkonyException('Format ICO nie jest obsługiwany – użyj PNG lub SVG.', 415);
        }

        $info = @getimagesizefromstring($bin);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new IkonyException('Plik graficzny jest uszkodzony lub nieczytelny.', 415);
        }
        [$w, $h] = $info;
        if ($w > self::MAX_SIDE || $h > self::MAX_SIDE || $w * $h > self::MAX_PIXELS) {
            throw new IkonyException(sprintf('Obraz ma zbyt duże wymiary (%dx%d, maks. %d px).', $w, $h, self::MAX_SIDE), 413);
        }

        if (!self::capabilities()['gd']) {
            if ($fmt === 'png') {
                return $bin; // validated PNG, kept as-is
            }
            throw new IkonyException('Brak rozszerzenia PHP GD – można użyć tylko plików PNG.', 500);
        }
        if ($fmt === 'webp' && !self::capabilities()['webp']) {
            throw new IkonyException('Ta wersja PHP GD nie obsługuje WEBP – użyj PNG lub JPG.', 415);
        }

        $src = @imagecreatefromstring($bin);
        if ($src === false) {
            throw new IkonyException('Nie udało się zdekodować obrazu (uszkodzony plik?).', 415);
        }
        try {
            return self::fitSquare($src, $w, $h, $size);
        } finally {
            imagedestroy($src);
        }
    }

    /** @param \GdImage|resource $src */
    private static function fitSquare($src, int $w, int $h, int $size): string
    {
        $longest = max($w, $h);
        // Do not upscale tiny images more than 2x (blurry); minimum canvas 64 px.
        $canvas = min($size, max(64, min($longest * 2, $size)));
        $scale = min($canvas / $w, $canvas / $h);
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));

        $dst = imagecreatetruecolor($canvas, $canvas);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $canvas, $canvas, $transparent);
        imagealphablending($dst, true);
        if (!imageistruecolor($src)) {
            imagepalettetotruecolor($src);
        }
        imagecopyresampled($dst, $src, (int)(($canvas - $nw) / 2), (int)(($canvas - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);

        ob_start();
        imagepng($dst, null, 9);
        $png = (string)ob_get_clean();
        imagedestroy($dst);
        if ($png === '') {
            throw new IkonyException('Konwersja do PNG nie powiodła się.', 500);
        }
        return $png;
    }

    public static function svgToPng(string $svg, int $size): string
    {
        if (self::imagickSvg()) {
            try {
                $im = new \Imagick();
                $im->setBackgroundColor(new \ImagickPixel('transparent'));
                $im->setResolution(288, 288);
                $im->readImageBlob($svg);
                $im->setImageFormat('png32');
                $im->thumbnailImage($size, $size, true, true);
                $png = $im->getImageBlob();
                $im->clear();
                if (self::detect($png) === 'png') {
                    return self::toPng($png, $size);
                }
            } catch (\Throwable $e) {
                // fall through to other strategies
            }
        }
        $rsvg = self::rsvgBinary();
        if ($rsvg !== null) {
            $png = self::runRsvg($rsvg, $svg, $size);
            if ($png !== null) {
                return self::toPng($png, $size);
            }
        }
        throw new IkonyException(
            'Serwer nie ma biblioteki do rasteryzacji SVG – konwersja zostanie wykonana w przeglądarce.',
            422,
            ['needs_raster' => true, 'svg' => base64_encode($svg)]
        );
    }

    /** Accept a base64 PNG produced by the browser canvas. */
    public static function fromDataUrl(string $data, int $size): string
    {
        if (strlen($data) > self::MAX_BYTES * 1.4) {
            throw new IkonyException('Przesłane dane są za duże.', 413);
        }
        // any data: URL — the format is detected from the bytes, not from the (browser-supplied) MIME type
        $data = preg_replace('#^data:[a-z0-9.+/-]*;base64,#i', '', trim($data)) ?? '';
        $bin = base64_decode($data, true);
        if ($bin === false || $bin === '') {
            throw new IkonyException('Nieprawidłowe dane obrazu.', 422);
        }
        $fmt = self::detect($bin);
        if ($fmt === 'svg' || $fmt === null) {
            throw new IkonyException('Oczekiwano obrazu rastrowego PNG.', 415);
        }
        return self::toPng($bin, $size);
    }

    private static function imagickSvg(): bool
    {
        if (!class_exists('Imagick')) {
            return false;
        }
        try {
            return in_array('SVG', \Imagick::queryFormats('SVG'), true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function rsvgBinary(): ?string
    {
        foreach (['/usr/bin/rsvg-convert', '/usr/local/bin/rsvg-convert'] as $b) {
            if (is_executable($b)) {
                return $b;
            }
        }
        return null;
    }

    private static function runRsvg(string $bin, string $svg, int $size): ?string
    {
        $cmd = escapeshellarg($bin) . ' -a -w ' . (int)$size . ' -h ' . (int)$size . ' -f png';
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return null;
        }
        fwrite($pipes[0], $svg);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = proc_close($proc);
        return ($rc === 0 && is_string($out) && self::detect($out) === 'png') ? $out : null;
    }
}
