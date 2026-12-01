<?php
/*
 * Ikony - command line helper used by scripts/restore_icons.sh
 *
 *   php cli.php names        -> container names, one per line
 *   php cli.php sync         -> re-inject all custom icons (JSON summary)
 *   php cli.php cron         -> (re)write the cron file from settings
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/lib/bootstrap.php';

use Ikony\Config;
use Ikony\Cron;
use Ikony\Docker;
use Ikony\IconStore;
use Ikony\IkonyException;

$cmd = $argv[1] ?? '';
try {
    switch ($cmd) {
        case 'names':
            echo implode("\n", Docker::names()), "\n";
            break;
        case 'sync':
            echo json_encode(IconStore::syncAll(), JSON_UNESCAPED_SLASHES), "\n";
            break;
        case 'cron':
            Cron::apply(Config::all());
            echo "ok\n";
            break;
        default:
            fwrite(STDERR, "usage: php cli.php names|sync|cron\n");
            exit(2);
    }
} catch (IkonyException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
