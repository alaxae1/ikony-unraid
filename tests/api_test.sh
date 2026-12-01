#!/bin/bash
# Integration tests: runs the API through PHP's built-in web server against a fake Unraid root.
# Needs network access to raw.githubusercontent.com for the search / URL tests (skipped with OFFLINE=1).
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
R="${R:-$(mktemp -d)/root}"
PORT="${PORT:-8099}"
"$HERE/setup_root.sh" "$R"
export IKONY_TEST_ROOT="$R" IKONY_DOCKER_FIXTURE="$HERE/fixtures/containers.json"
php -S 127.0.0.1:$PORT "$HERE/server.php" >/dev/null 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null' EXIT
sleep 0.6
B="http://127.0.0.1:$PORT/plugins/ikony/include/api.php"
pass=0; fail=0
check() { if [[ "$2" == *"$3"* ]]; then echo "  ok   $1"; pass=$((pass+1)); else echo "  FAIL $1 -> ${2:0:300}"; fail=$((fail+1)); fi; }
post() { local a="$1"; shift; curl -s -X POST "$B?action=$a" -F csrf_token=testtoken "$@"; }

echo "API"
check "list" "$(curl -s "$B?action=list")" '"name":"home-assistant"'
check "list types" "$(curl -s "$B?action=list")" '"type":"compose"'
check "csrf missing -> 403" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$B?action=sync")" "403"
check "csrf wrong" "$(curl -s -X POST "$B?action=sync" -F csrf_token=bad)" 'CSRF'
check "unknown action" "$(curl -s "$B?action=nope")" 'Nieznana akcja'
check "GET for POST action refused" "$(curl -s "$B?action=restore&name=plex")" 'Nieznana akcja'
check "invalid name" "$(post restore -F 'name=../../x')" 'Nieprawidłowa nazwa'

php -r '$i=imagecreatetruecolor(500,300);imagefill($i,0,0,imagecolorallocate($i,200,30,30));imagejpeg($i,$argv[1]);' "$R/tmp/up.jpg"
check "upload jpg" "$(post upload -F name=nextcloud -F "icon=@$R/tmp/up.jpg")" '"ok":true'
check "upload stored as 256 png" "$(php -r 'print_r(getimagesize($argv[1]));' "$R/boot/config/plugins/ikony/icons/nextcloud.png")" '[0] => 256'
echo "not an image" > "$R/tmp/bad.png"
check "upload garbage rejected" "$(post upload -F name=nextcloud -F "icon=@$R/tmp/bad.png")" 'Nieobsługiwany'
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"/></svg>' > "$R/tmp/i.svg"
check "upload svg -> needs_raster or ok" "$(post upload -F name=portainer_agent -F "icon=@$R/tmp/i.svg")" 'needs_raster'
DATA=$(php -r '$i=imagecreatetruecolor(64,64);ob_start();imagepng($i);echo "data:image/png;base64,".base64_encode(ob_get_clean());')
check "apply_data" "$(post apply_data -F name=portainer_agent --form-string "data=$DATA" -F source=upload)" '"ok":true'
check "custom icon served" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B?action=icon&kind=custom&name=portainer_agent")" '200 image/png'
check "icon 404" "$(curl -s -o /dev/null -w '%{http_code}' "$B?action=icon&kind=custom&name=plex")" '404'
check "apply_search refuses foreign host" "$(post apply_search -F name=plex -F url=https://evil.example/x.png)" 'nie pochodzi'
check "apply_url refuses file://" "$(post apply_url -F name=plex -F url=file:///etc/passwd)" 'http://'
check "json post with X-CSRF-Token" "$(curl -s -X POST "$B?action=sync" -H 'Content-Type: application/json' -H 'X-CSRF-Token: testtoken' -d '{}')" '"ok":true'
check "json post wrong token" "$(curl -s -X POST "$B?action=sync" -H 'Content-Type: application/json' -H 'X-CSRF-Token: bad' -d '{}')" 'CSRF'
check "json invalid body" "$(curl -s -X POST "$B?action=sync" -H 'Content-Type: application/json' -H 'X-CSRF-Token: testtoken' -d 'nope')" 'JSON'
check "json apply_data" "$(curl -s -X POST "$B?action=apply_data" -H 'Content-Type: application/json' -H 'X-CSRF-Token: testtoken' --data-binary "{\"name\":\"portainer_agent\",\"data\":\"$DATA\",\"source\":\"upload\"}")" '"ok":true'
check "settings" "$(post settings -F ICON_SIZE=128 -F SOURCES=homarr,selfhst)" '"ICON_SIZE":"128"'
post settings -F ICON_SIZE=256 -F SOURCES=homarr,selfhst,walkxcode >/dev/null

if [[ "${OFFLINE:-0}" != 1 ]]; then
  echo "API (network)"
  S=$(post search -F q=jellyfin)
  check "search jellyfin" "$S" '"slug":"jellyfin"'
  check "search has selfhst" "$S" '"source":"selfhst"'
  check "search image ref" "$(post search -F 'q=lscr.io/linuxserver/sonarr:latest')" '"slug":"sonarr"'
  URL=$(echo "$S" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["results"][0]["url"];')
  check "apply_search" "$(post apply_search -F name=immich_server -F "url=$URL")" '"ok":true'
  check "apply_url png" "$(post apply_url -F name=plex -F url=https://raw.githubusercontent.com/selfhst/icons/main/png/plex.png)" '"ok":true'
  check "template got remote url" "$(cat "$R/boot/config/plugins/dockerMan/templates-user/my-plex.xml")" '<Icon>https://raw.githubusercontent.com/selfhst/icons/main/png/plex.png</Icon>'
  check "apply_url 404" "$(post apply_url -F name=plex -F url=https://raw.githubusercontent.com/selfhst/icons/main/png/does-not-exist-xyz.png)" '404'
  check "apply_url html page" "$(post apply_url -F name=plex -F url=https://raw.githubusercontent.com/selfhst/icons/main/README.md)" 'nie jest obsługiwanym obrazem'
  check "apply_url svg" "$(post apply_url -F name=home-assistant -F url=https://raw.githubusercontent.com/selfhst/icons/main/svg/home-assistant.svg)" 'needs_raster'
  check "dns failure message" "$(post apply_url -F name=plex -F url=https://nonexistent-host-ikony.invalid/a.png)" 'ołącz'
  check "refresh_index" "$(post refresh_index)" '"homarr":'
fi

echo "API (v1.1)"
check "import_index" "$(post import_index -F source=homarr --form-string 'index={"png":["foo.png"]}')" '"count":1'
check "diag" "$(post diag)" '"group":"Docker"'
check "settings_reset" "$(post settings_reset)" '"ICON_SIZE":"256"'
check "clear_cache" "$(post clear_cache)" '"removed"'
check "env stats" "$(curl -s "$B?action=list")" '"stats":{"custom"'
# server without internet: unreachable proxy -> network flag for the browser fallback
check "network flag" "$(curl -s -X POST "$B?action=apply_url" -F csrf_token=testtoken -F name=plex -F url=https://nonexistent-host-ikony.invalid/x.png)" '"network":true'

echo "restore_icons.sh"
rm -f "$R/var/lib/docker/unraid/images/nextcloud-icon.png" "$R/usr/local/emhttp/state/plugins/dynamix.docker.manager/images/nextcloud-icon.png"
OUT=$("$HERE/../src/usr/local/emhttp/plugins/ikony/scripts/restore_icons.sh" 2>&1); RC=$?
check "restore script rc=0" "$RC" "0"
check "restore script copied" "$OUT" "restored"
check "nextcloud cache back" "$(cmp "$R/boot/config/plugins/ikony/icons/nextcloud.png" "$R/var/lib/docker/unraid/images/nextcloud-icon.png" && echo same)" "same"
OUT=$("$HERE/../src/usr/local/emhttp/plugins/ikony/scripts/restore_icons.sh" 2>&1)
check "restore script idempotent" "$OUT" "up to date"
SYNCED=$(curl -s "$B?action=list" | php -r '$j=json_decode(stream_get_contents(STDIN),true); foreach($j["containers"] as $c) if($c["custom"] && !$c["synced"]) echo "x";')
check "all custom icons synced" "[$SYNCED]" "[]"
check "restore default" "$(post restore -F name=nextcloud)" '"ok":true'
check "restore_all" "$(post restore_all)" '"restored":['
check "nothing custom left" "$(ls "$R/boot/config/plugins/ikony/icons" | wc -l)" "0"
check "forget refuses existing" "$(post forget -F name=plex)" 'istnieje'

echo
echo "$pass passed, $fail failed"
[[ $fail -eq 0 ]]
