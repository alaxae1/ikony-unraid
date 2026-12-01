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

use Ikony\AutoFill;
use Ikony\Config;
use Ikony\Cron;
use Ikony\Docker;
use Ikony\Http;
use Ikony\IconStore;
use Ikony\IkonyException;
use Ikony\Repair;
use Ikony\Search;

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
        case 'prewarm':   // load the icon indexes into RAM so the first search after a reboot is instant
            Http::setDeadline(40);
            echo json_encode(Search::ensure(Config::sources()), JSON_UNESCAPED_SLASHES), "\n";
            break;
        case 'repair':    // icon files in Unraid's cache that are not PNGs
            echo json_encode(Repair::run(in_array('--force', $argv, true)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
            break;
        case 'autofill':  // icons for containers that have none
            echo json_encode(AutoFill::run(in_array('--force', $argv, true)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
            break;
        case 'maintain':  // what the cron job and the start events run after restoring icons
            $out = ['repair' => Repair::run(false), 'autofill' => AutoFill::run(false)];
            if (in_array('--prewarm', $argv, true)) {
                Http::setDeadline(40);
                $out['indexes'] = Search::ensure(Config::sources());
            }
            echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
            break;
        default:
            fwrite(STDERR, "usage: php cli.php names|sync|cron|prewarm|repair|autofill|maintain\n");
            exit(2);
    }
} catch (IkonyException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
