<?php
/*
 * Development / test router emulating the parts of the Unraid webGUI the plugin uses.
 *   IKONY_TEST_ROOT=/tmp/ikony-root IKONY_DOCKER_FIXTURE=tests/fixtures/containers.json \
 *     php -S 127.0.0.1:8099 tests/server.php
 * Open http://127.0.0.1:8099/?theme=black (or white/azure/gray).
 */
declare(strict_types=1);

$src  = dirname(__DIR__) . '/src/usr/local/emhttp/plugins/ikony';
$root = rtrim((string)getenv('IKONY_TEST_ROOT'), '/');
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/plugins/ikony/include/api.php') {
    require $src . '/include/api.php';
    return true;
}
$static = null;
if (strpos($path, '/plugins/ikony/') === 0) {
    $static = $src . substr($path, strlen('/plugins/ikony'));
} elseif (strpos($path, '/state/') === 0 || strpos($path, '/plugins/dynamix.docker.manager/') === 0) {
    $static = $root . '/usr/local/emhttp' . $path;
}
if ($static !== null) {
    $real = realpath($static);
    if ($real === false || !is_file($real) || strpos($path, '..') !== false) {
        http_response_code(404);
        return true;
    }
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png'];
    header('Content-Type: ' . ($types[pathinfo($real, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($real);
    return true;
}
if ($path !== '/') {
    http_response_code(404);
    return true;
}

$theme = preg_replace('/[^a-z]/', '', $_GET['theme'] ?? 'black');
$display = ['theme' => $theme];
$docroot = $src . '/../../';
$dark = in_array($theme, ['black', 'gray'], true);
$page = file_get_contents($src . '/Ikony.page');
$body = substr($page, strpos($page, "\n---\n") + 5);
?><!DOCTYPE html>
<html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Docker – Ikony (test)</title>
<style>
  body { margin: 0; font: 13px/1.4 "clear-sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
         background: <?= $dark ? '#121212' : '#f2f2f2' ?>; color: <?= $dark ? '#f2f2f2' : '#1c1c1c' ?>; }
  header { height: 56px; background: <?= $dark ? '#1c1b1b' : '#fff' ?>; border-bottom: 1px solid <?= $dark ? '#2b2b2b' : '#ddd' ?>; display:flex; align-items:center; padding: 0 20px; font-weight: 700; }
  header span { color: #ff8c2f; margin-right: 6px; }
  /* Unraid-like global button/input styles the plugin must override */
  button, input[type=button] { text-transform: uppercase; min-width: 86px; margin: 10px 12px 10px 0; padding: 8px 10px;
    background: linear-gradient(90deg, #e22828 0, #ff8c2f); color: #fff; border: 0; letter-spacing: 1.8px; }
  /* Unraid 7 (sidebar themes) forces these with !important */
  button:hover { border: 1px solid #ff8c2f; background: none; background-color: #3a3a3a !important; }
  button[disabled] { background: none !important; background-size: 0 !important; background-color: #262626 !important; color: #777 !important; }
  input[type=text], input[type=search], input[type=url] { border: 0; border-bottom: 1px solid #888; padding: 4px 0; }
  #displaybox { max-width: 1400px; margin: 0 auto; padding: 10px 20px; }
</style>
<script>var csrf_token = "testtoken";</script>
</head><body><header><span>UNRAID</span> Docker › Ikony</header><div id="displaybox">
<?php eval('?>' . $body); ?>
</div></body></html>
