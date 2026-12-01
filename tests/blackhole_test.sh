#!/bin/bash
# Regression test for "search hangs forever": the server's only route to the internet
# accepts TCP connections but never answers (firewall / broken proxy / dead IPv6 path).
# The API must answer within its deadline, flag the error as a network error (so the
# browser can take over) and answer the next request instantly from the failure cache.
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
R="${R:-$(mktemp -d)/root}"
PORT="${PORT:-8098}"
BH="${BH:-8097}"
"$HERE/setup_root.sh" "$R"

# Blackhole "proxy": accepts connections, reads, never replies.
python3 - "$BH" <<'PY' &
import socket, sys, threading, time
s = socket.socket(); s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
s.bind(("127.0.0.1", int(sys.argv[1]))); s.listen(64)
def hold(c):
    try:
        while c.recv(4096): pass
    except Exception: pass
while True:
    c, _ = s.accept(); threading.Thread(target=hold, args=(c,), daemon=True).start()
PY
BHPID=$!

export IKONY_TEST_ROOT="$R" IKONY_DOCKER_FIXTURE="$HERE/fixtures/containers.json" IKONY_PROXY="http://127.0.0.1:$BH"
php -S "127.0.0.1:$PORT" "$HERE/server.php" >/dev/null 2>&1 &
SRV=$!
trap 'kill $SRV $BHPID 2>/dev/null' EXIT
sleep 0.8
B="http://127.0.0.1:$PORT/plugins/ikony/include/api.php"
pass=0; fail=0
check() { if [[ "$2" == *"$3"* ]]; then echo "  ok   $1"; pass=$((pass+1)); else echo "  FAIL $1 -> ${2:0:300}"; fail=$((fail+1)); fi; }
lt() { if (( $(printf '%.0f' "$2") < $3 )); then echo "  ok   $1 (${2}s)"; pass=$((pass+1)); else echo "  FAIL $1 took ${2}s (limit $3 s)"; fail=$((fail+1)); fi; }

echo "Blackhole network"
t0=$(date +%s.%N)
out=$(curl -s --max-time 60 -X POST "$B?action=search" -F csrf_token=testtoken -F q=pihole)
t1=$(date +%s.%N)
lt "first search answers before the browser timeout (30 s)" "$(echo "$t1 - $t0" | bc)" 25
check "first search reports per-source errors" "$out" '"errors":{'
check "first search still ok:true (browser fallback can run)" "$out" '"ok":true'

t0=$(date +%s.%N)
out=$(curl -s --max-time 60 -X POST "$B?action=search" -F csrf_token=testtoken -F q=pihole)
t1=$(date +%s.%N)
lt "second search is instant (failure cache)" "$(echo "$t1 - $t0" | bc)" 3
check "second search reports errors" "$out" '"errors":{'

t0=$(date +%s.%N)
out=$(curl -s --max-time 60 -X POST "$B?action=apply_search" -F csrf_token=testtoken -F name=plex \
      -F url=https://raw.githubusercontent.com/homarr-labs/dashboard-icons/main/png/plex.png)
t1=$(date +%s.%N)
lt "apply_search fails fast" "$(echo "$t1 - $t0" | bc)" 5
check "apply_search flags network error" "$out" '"network":true'

# Index uploaded by the browser makes search work although the server is offline.
idx='{"png":["pi-hole.png","plex.png"],"svg":[],"webp":[]}'
check "import_index from browser" "$(curl -s -X POST "$B?action=import_index" -F csrf_token=testtoken -F source=homarr --form-string "index=$idx")" '"count":2'
check "search uses imported index" "$(curl -s -X POST "$B?action=search" -F csrf_token=testtoken -F q=pi-hole)" '"slug":"pi-hole"'

t0=$(date +%s.%N)
out=$(curl -s --max-time 90 -X POST "$B?action=diag" -F csrf_token=testtoken)
t1=$(date +%s.%N)
lt "diagnostics finish before the browser timeout (75 s)" "$(echo "$t1 - $t0" | bc)" 60
check "diagnostics report ok" "$out" '"checks":['

echo
echo "blackhole: $pass passed, $fail failed"
[[ $fail -eq 0 ]]
