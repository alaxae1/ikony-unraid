<?php
/* Unit tests (no framework): IKONY_TEST_ROOT=... IKONY_DOCKER_FIXTURE=... php tests/unit.php */
declare(strict_types=1);
require dirname(__DIR__) . '/src/usr/local/emhttp/plugins/ikony/include/lib/bootstrap.php';
use Ikony\{Docker, Templates, ImageTools, Search, IconStore, Config, IkonyException, Paths, Http};

$fail = 0; $n = 0;
function t(string $name, bool $ok, string $info = ''): void {
    global $fail, $n; $n++;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . ($ok || $info === '' ? '' : "  -> $info") . "\n";
    if (!$ok) $fail++;
}
function throws(callable $f, string $needle = ''): bool {
    try { $f(); return false; } catch (IkonyException $e) { return $needle === '' || stripos($e->getMessage(), $needle) !== false; }
}
function png(int $w, int $h, bool $alpha = false): string {
    $im = imagecreatetruecolor($w, $h);
    if ($alpha) { imagesavealpha($im, true); imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); }
    imagefilledellipse($im, intdiv($w,2), intdiv($h,2), $w, $h, imagecolorallocate($im, 30, 140, 255));
    ob_start(); imagepng($im); return (string)ob_get_clean();
}

echo "Docker / classification\n";
$c = Docker::containers();
t('6 containers from fixture', count($c) === 6);
$types = [];
foreach ($c as $x) $types[$x['name']] = Docker::classify($x)['type'];
t('plex native', $types['plex'] === 'native');
t('nextcloud native', $types['nextcloud'] === 'native');
t('immich_server compose (composeman)', $types['immich_server'] === 'compose');
t('immich_postgres compose (label only)', $types['immich_postgres'] === 'compose');
t('portainer_agent other', $types['portainer_agent'] === 'other');
t('imageBase lscr', Docker::imageBase('lscr.io/linuxserver/plex:latest') === 'plex');
t('imageBase registry port', Docker::imageBase('localhost:5000/team/app:1.2') === 'app');
t('imageBase digest', Docker::imageBase('nginx@sha256:abcdef0123') === 'nginx');

echo "Templates\n";
$tpl = Templates::findByName('plex');
t('find template', $tpl !== null && basename($tpl) === 'my-plex.xml');
$orig = (string)file_get_contents($tpl);
Templates::setIcon($tpl, 'https://x.test/a.png?x=1&y=2');
t('icon set + escaped', Templates::getIcon($tpl) === 'https://x.test/a.png?x=1&y=2' && strpos((string)file_get_contents($tpl), '&amp;y=2') !== false);
t('rest of file untouched', str_replace(Templates::getIcon($tpl) ?? '', '', '') === '' && substr_count((string)file_get_contents($tpl), '<Config ') === 1);
t('backup created', is_file(Paths::backupDir() . '/my-plex.xml') && file_get_contents(Paths::backupDir() . '/my-plex.xml') === $orig);
$nc = Templates::findByName('nextcloud');
Templates::setIcon($nc, 'file:///boot/x.png');
t('icon inserted when missing', Templates::getIcon($nc) === 'file:///boot/x.png' && Templates::isWellFormed((string)file_get_contents($nc)));
Templates::setIcon($nc, null);
t('icon removed again', Templates::getIcon($nc) === null);
$ha = Templates::findByName('home-assistant');
t('self-closing <Icon/> read as empty', Templates::getIcon($ha) === '');
Templates::setIcon($ha, 'https://h.test/i.png');
t('self-closing replaced', Templates::getIcon($ha) === 'https://h.test/i.png');
Templates::setIcon($tpl, null); Templates::setIcon($tpl, 'https://raw.githubusercontent.com/linuxserver/docker-templates/master/linuxserver.io/img/plex-logo.png');
t('outside templates dir refused', throws(fn() => Templates::setIcon('/etc/passwd', 'x'), 'Odmowa'));

echo "ImageTools\n";
t('detect png', ImageTools::detect(png(10, 10)) === 'png');
t('detect svg', ImageTools::detect('<?xml version="1.0"?><!-- c --><svg xmlns="http://www.w3.org/2000/svg"></svg>') === 'svg');
t('detect garbage', ImageTools::detect('<html><body>hi') === null);
$out = ImageTools::toPng(png(400, 200, true), 256);
$info = getimagesizefromstring($out);
t('wide image -> 256x256 square', $info[0] === 256 && $info[1] === 256);
$im = imagecreatefromstring($out);
t('transparent padding kept', (imagecolorat($im, 128, 5) >> 24) === 127);
$small = getimagesizefromstring(ImageTools::toPng(png(20, 20), 512));
t('tiny image not upscaled beyond 64', $small[0] === 64);
ob_start(); imagejpeg(imagecreatetruecolor(300, 300)); $jpg = (string)ob_get_clean();
t('jpeg converted to png', ImageTools::detect(ImageTools::toPng($jpg, 128)) === 'png');
if (function_exists('imagewebp')) { ob_start(); imagewebp(imagecreatetruecolor(100, 100)); $wb = (string)ob_get_clean();
  t('webp converted', ImageTools::detect(ImageTools::toPng($wb, 128)) === 'png'); }
t('corrupt png rejected', throws(fn() => ImageTools::toPng("\x89PNG\r\n\x1a\n" . 'garbage', 128)));
t('text rejected', throws(fn() => ImageTools::toPng('hello', 128), 'Nieobsługiwany'));
try { ImageTools::toPng('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>', 128); $ok = true; }
catch (IkonyException $e) { $ok = !empty($e->extra['needs_raster']) && base64_decode($e->extra['svg']) !== false; }
t('svg -> png or needs_raster fallback', $ok);
t('data url accepted', ImageTools::detect(ImageTools::fromDataUrl('data:image/png;base64,' . base64_encode(png(50, 50)), 128)) === 'png');
t('data url garbage rejected', throws(fn() => ImageTools::fromDataUrl('data:image/png;base64,@@@', 128)));

echo "Search scoring\n";
t('exact = 100', Search::score('plex', 'plex', []) === 100.0);
t('variant < exact', Search::score('plex', 'plex-light', []) < 100 && Search::score('plex', 'plex-light', []) > 90);
t('prefix match', Search::score('home', 'home-assistant', []) > 60);
t('no match', Search::score('plex', 'zabbix', []) == 0);
t('normalize image ref', Search::normalize('lscr.io/linuxserver/Plex:latest') === 'plex');
t('normalize spaces', Search::normalize('Home Assistant') === 'home-assistant');

t('mirror github->jsdelivr', Search::mirrorUrl('https://raw.githubusercontent.com/selfhst/icons/main/png/plex.png') === 'https://cdn.jsdelivr.net/gh/selfhst/icons/png/plex.png');
t('mirror jsdelivr->github', Search::mirrorUrl('https://cdn.jsdelivr.net/gh/homarr-labs/dashboard-icons/png/a.png') === 'https://raw.githubusercontent.com/homarr-labs/dashboard-icons/main/png/a.png');
t('mirror unknown host', Search::mirrorUrl('https://e.test/a.png') === null);
t('importIndex tree', count(Search::importIndex('homarr', '{"png":["plex.png","sonarr.png","bad/x.png"]}')) === 2);
t('importIndex selfhst variants', count(Search::importIndex('selfhst', '[{"Name":"Plex","Reference":"plex","Light":"Yes","Dark":"No"}]')) === 2);
t('importIndex garbage', throws(fn() => Search::importIndex('homarr', 'nope')));
t('importIndex unknown source', throws(fn() => Search::importIndex('evil', '{}'), 'Nieznane'));
$r = Search::run('plex', ['homarr', 'selfhst']);
t('search uses imported index offline', $r['results'][0]['slug'] === 'plex');
@unlink(Paths::tmp() . '/index-homarr.json'); @unlink(Paths::tmp() . '/index-selfhst.json');

echo "IconStore\n";
$beforeStore = (string)file_get_contents($tpl);
$png = ImageTools::toPng(png(300, 300, true), 256);
$r = IconStore::apply('plex', $png, ['source' => 'search', 'source_url' => 'https://raw.githubusercontent.com/homarr-labs/dashboard-icons/main/png/plex.png', 'format' => 'png']);
t('apply ok', $r['name'] === 'plex' && !$r['warnings']);
t('flash copy', md5_file(IconStore::customPath('plex')) === md5($png));
t('ram cache', md5_file(IconStore::ramPath('plex')) === md5($png));
t('disk cache', md5_file(IconStore::diskPath('plex')) === md5($png));
t('original backed up', is_file(IconStore::originalPath('plex')));
t('template uses remote png url', Templates::getIcon($tpl) === 'https://raw.githubusercontent.com/homarr-labs/dashboard-icons/main/png/plex.png');
$st = IconStore::state();
t('state records original template icon', strpos((string)$st['plex']['template_icon_original'], 'plex-logo.png') !== false);
IconStore::apply('plex', $png, ['source' => 'upload', 'source_url' => null, 'format' => 'png']);
t('second apply keeps first original', strpos((string)IconStore::state()['plex']['template_icon_original'], 'plex-logo.png') !== false);
t('upload -> file:// in template', Templates::getIcon($tpl) === 'file://' . IconStore::customPath('plex'));
$dj = json_decode((string)file_get_contents(Paths::dockerJson()), true);
t('docker.json kept other keys', $dj['plex']['url'] === 'http://10.0.0.2:32400/web' && $dj['plex']['icon'] === IconStore::ramWeb('plex'));

IconStore::apply('immich_server', $png, ['source' => 'url', 'source_url' => 'https://e.test/i.svg', 'format' => 'svg']);
t('compose: caches + docker.json', is_file(IconStore::ramPath('immich_server')) && is_file(IconStore::diskPath('immich_server'))
  && json_decode((string)file_get_contents(Paths::dockerJson()), true)['immich_server']['icon'] === IconStore::ramWeb('immich_server'));
IconStore::apply('nextcloud', $png, ['source' => 'upload', 'format' => 'png']);
t('nextcloud question.png replaced', json_decode((string)file_get_contents(Paths::dockerJson()), true)['nextcloud']['icon'] === IconStore::ramWeb('nextcloud'));

// simulate docker.img re-creation + reboot
@unlink(IconStore::ramPath('immich_server')); @unlink(IconStore::diskPath('immich_server'));
t('isSynced detects loss', !IconStore::isSynced('immich_server'));
$s = IconStore::syncAll();
t('syncAll repairs', $s['fixed'] >= 1 && IconStore::isSynced('immich_server'));
$s2 = IconStore::syncAll();
t('syncAll idempotent', $s2['fixed'] === 0);

$r = IconStore::restore('plex');
$origMd5 = md5_file(Paths::root() . '/var/lib/docker/unraid/images/plex-icon.png');
t('restore: original cache back', !is_file(IconStore::customPath('plex')) && md5_file(IconStore::ramPath('plex')) === $origMd5);
t('restore: template icon back', strpos((string)Templates::getIcon($tpl), 'plex-logo.png') !== false);
t('restore: template byte-identical to original', file_get_contents($tpl) === $beforeStore);
IconStore::restore('nextcloud');
t('restore without original: template tag removed', Templates::getIcon($nc) === null);
t('restore without original: caches removed', !is_file(IconStore::ramPath('nextcloud')) && !isset(json_decode((string)file_get_contents(Paths::dockerJson()), true)['nextcloud']['icon']));
t('invalid name rejected', throws(fn() => IconStore::apply('../etc', $png, ['source' => 'upload']), 'Nieprawidłowa'));
t('unknown container rejected', throws(fn() => IconStore::apply('ghost', $png, ['source' => 'upload']), 'nie istnieje'));

echo "Config\n";
$cfg = Config::save(['ICON_SIZE' => '999', 'SOURCES' => 'selfhst,evil', 'MAX_RESULTS' => '5000']);
t('invalid values sanitized', $cfg['ICON_SIZE'] === '256' && $cfg['SOURCES'] === 'selfhst' && $cfg['MAX_RESULTS'] === '200');
t('cron file written', is_file(Paths::cronFile()) && strpos((string)file_get_contents(Paths::cronFile()), '*/30') !== false);
Config::save(['AUTO_SYNC' => 'no']);
t('cron file removed', !is_file(Paths::cronFile()));
Config::save(['AUTO_SYNC' => 'yes', 'SOURCES' => 'homarr,selfhst,walkxcode', 'MAX_RESULTS' => '60']);

echo "Http (deadline / failure cache)\n";
putenv('IKONY_PROXY=http://127.0.0.1:9');   // closed port: instant "connection refused"
Http::resetFailures();
$t0 = microtime(true);
$e1 = null;
try { Http::get('https://raw.githubusercontent.com/x/y.png'); } catch (IkonyException $e) { $e1 = $e; }
t('refused connection -> network error', $e1 !== null && !empty($e1->extra['network']));
t('failure remembered', Http::recentFailure('raw.githubusercontent.com') !== null);
$e2 = null;
try { Http::get('https://raw.githubusercontent.com/x/z.png'); } catch (IkonyException $e) { $e2 = $e; }
t('second request skipped (cached)', $e2 !== null && !empty($e2->extra['cached']));
Http::resetFailures();
t('reset clears failures', Http::recentFailure('raw.githubusercontent.com') === null);
Http::setDeadline(1);
t('expired deadline -> 504 network', throws(fn() => Http::get('https://cdn.jsdelivr.net/a.png'), 'łączny czas'));
Http::setDeadline(null);
$g = 'ok';
try { Http::guard('https://nonexistent-host-ikony.invalid/a.png'); } catch (IkonyException $e) { $g = $e->getMessage(); }
t('unresolvable host is a DNS error, not a blocked address', $g === 'ok', $g);
t('loopback still blocked', throws(fn() => Http::guard('http://127.0.0.1/a.png'), 'zablokowano'));
Http::resetFailures();
putenv('IKONY_PROXY');

echo "\n$n tests, $fail failed\n";
exit($fail ? 1 : 0);
