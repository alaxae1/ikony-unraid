<?php
/*
 * Ikony - safe read/modify of dockerMan user templates (<Icon> tag only).
 */

declare(strict_types=1);

namespace Ikony;

final class Templates
{
    /** @var array<string,string>|null name => absolute path */
    private static ?array $index = null;

    /** Map of container <Name> to user template file. */
    public static function index(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }
        $map = [];
        $dir = Paths::templatesUser();
        foreach (glob($dir . '/*.xml') ?: [] as $file) {
            $xml = @file_get_contents($file, false, null, 0, 262144);
            if ($xml === false) {
                continue;
            }
            if (preg_match('#<Name>\s*([^<]+?)\s*</Name>#', $xml, $m)) {
                $name = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                // dockerMan naming is my-<Name>.xml; prefer that file when duplicates exist.
                if (!isset($map[$name]) || basename($file) === "my-{$name}.xml") {
                    $map[$name] = $file;
                }
            }
        }
        return self::$index = $map;
    }

    public static function findByName(string $name): ?string
    {
        return self::index()[$name] ?? null;
    }

    /** Current <Icon> value, or null when the tag is absent. */
    public static function getIcon(string $file): ?string
    {
        $xml = @file_get_contents($file);
        if ($xml === false) {
            throw new IkonyException('Nie można odczytać szablonu: ' . basename($file), 500);
        }
        if (preg_match('#<Icon\s*/>#', $xml)) {
            return '';
        }
        if (preg_match('#<Icon>(.*?)</Icon>#s', $xml, $m)) {
            return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
        }
        return null;
    }

    /**
     * Set (or remove, when $value === null) the <Icon> tag. Only that tag is
     * touched; the rest of the file is kept byte-for-byte. A one-time backup of
     * the untouched template is kept in /boot/config/plugins/ikony/backup/.
     */
    public static function setIcon(string $file, ?string $value): void
    {
        self::assertUserTemplate($file);
        $xml = @file_get_contents($file);
        if ($xml === false) {
            throw new IkonyException('Nie można odczytać szablonu: ' . basename($file), 500);
        }
        if (!self::isWellFormed($xml)) {
            throw new IkonyException('Szablon ' . basename($file) . ' jest uszkodzony (niepoprawny XML) – pominięto modyfikację.', 409);
        }

        $backup = Paths::backupDir() . '/' . basename($file);
        if (!is_file($backup)) {
            Fs::ensureDir(Paths::backupDir());
            @copy($file, $backup);
        }

        $pattern = '#[ \t]*<Icon\s*/>[ \t]*\r?\n?|[ \t]*<Icon>.*?</Icon>[ \t]*\r?\n?#s';
        if ($value === null) {
            $new = preg_replace($pattern, '', $xml, 1);
        } else {
            $tag = '  <Icon>' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</Icon>\n";
            if (preg_match($pattern, $xml)) {
                $new = preg_replace_callback($pattern, static fn() => $tag, $xml, 1);
            } else {
                $new = preg_replace('#</Container>\s*$#', $tag . "</Container>\n", $xml, 1, $count);
                if (!$count) {
                    throw new IkonyException('Nie znaleziono znacznika </Container> w szablonie ' . basename($file) . '.', 409);
                }
            }
        }
        if (!is_string($new) || !self::isWellFormed($new)) {
            throw new IkonyException('Modyfikacja szablonu dałaby niepoprawny XML – przerwano bez zmian.', 500);
        }
        if ($new !== $xml) {
            Fs::writeAtomic($file, $new);
        }
    }

    public static function isWellFormed(string $xml): bool
    {
        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $ok = $doc->loadXML($xml, LIBXML_NONET) !== false;
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $ok;
    }

    private static function assertUserTemplate(string $file): void
    {
        $dir = realpath(Paths::templatesUser());
        $real = realpath($file);
        if ($dir === false || $real === false || strpos($real, $dir . '/') !== 0 || substr($real, -4) !== '.xml') {
            throw new IkonyException('Odmowa: plik nie jest szablonem użytkownika dockerMan.', 403);
        }
        if (!is_writable($real)) {
            throw new IkonyException('Brak uprawnień do zapisu szablonu ' . basename($real) . ' (pendrive tylko do odczytu?).', 500);
        }
    }
}
