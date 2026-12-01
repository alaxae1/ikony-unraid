#!/bin/bash
# Create a fake Unraid filesystem for tests: setup_root.sh <dir>
set -euo pipefail
R="$1"
HERE="$(cd "$(dirname "$0")" && pwd)"
rm -rf "$R"
mkdir -p "$R/boot/config/plugins/dockerMan/templates-user" \
         "$R/var/lib/docker/unraid/images" \
         "$R/usr/local/emhttp/state/plugins/dynamix.docker.manager/images" \
         "$R/usr/local/emhttp/plugins/dynamix.docker.manager/images" \
         "$R/var/local/emhttp" "$R/var/run" "$R/tmp"
cp "$HERE"/fixtures/my-*.xml "$R/boot/config/plugins/dockerMan/templates-user/"
echo 'csrf_token="testtoken"' > "$R/var/local/emhttp/var.ini"
# simple PNGs generated with GD: question mark + an "original" plex icon
php -r '
$mk = function($file, $rgb) { $im = imagecreatetruecolor(64,64); imagefill($im,0,0,imagecolorallocate($im,...$rgb)); imagepng($im,$file); };
$mk($argv[1]."/usr/local/emhttp/plugins/dynamix.docker.manager/images/question.png", [120,120,120]);
$mk($argv[1]."/var/lib/docker/unraid/images/plex-icon.png", [229,160,13]);
copy($argv[1]."/var/lib/docker/unraid/images/plex-icon.png", $argv[1]."/usr/local/emhttp/state/plugins/dynamix.docker.manager/images/plex-icon.png");
' "$R"
cat > "$R/usr/local/emhttp/state/plugins/dynamix.docker.manager/docker.json" <<'JSON'
{
    "plex": {"running": true, "icon": "/state/plugins/dynamix.docker.manager/images/plex-icon.png", "url": "http://10.0.0.2:32400/web"},
    "nextcloud": {"running": false, "icon": "/plugins/dynamix.docker.manager/images/question.png"}
}
JSON
