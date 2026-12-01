#!/bin/bash
# Ikony - re-inject custom container icons into Unraid's icon caches.
#
# Called by: event/docker_started, event/started, cron safety net, plugin install.
# Besides restoring custom icons it runs "cli.php maintain": fixes icon files that are not PNGs and fills in
# icons for containers that have none (settings AUTO_REPAIR / AUTO_FILL).
# Usage: restore_icons.sh [--wait] [--quiet]
#   --wait   wait up to 120 s for the Docker daemon (used at boot)
#   --quiet  log only when something was changed or failed
#
# Master copies: /boot/config/plugins/ikony/icons/<container>.png
# Targets:       /var/lib/docker/unraid/images/<container>-icon.png            (persistent cache)
#                /usr/local/emhttp/state/plugins/dynamix.docker.manager/images/<container>-icon.png (RAM, webGUI)
#                /boot/config/plugins/dockerMan/images/<container>-icon.png    (legacy, only if dir exists)
# docker.json is updated by the PHP helper so the Docker tab and Dashboard pick the icon up.

set -u
ROOT="${IKONY_TEST_ROOT:-}"
PLUGIN_DIR="$(cd "$(dirname "$(readlink -f "$0")")/.." && pwd)"
FLASH="${ROOT}/boot/config/plugins/ikony"
ICONS="${FLASH}/icons"
DISK="${ROOT}/var/lib/docker/unraid/images"
RAM="${ROOT}/usr/local/emhttp/state/plugins/dynamix.docker.manager/images"
LEGACY="${ROOT}/boot/config/plugins/dockerMan/images"
LOCK="${ROOT}/var/run/ikony-restore.lock"
PHP="${IKONY_PHP:-php}"

WAIT=0
QUIET=0
for arg in "$@"; do
  case "$arg" in
    --wait)  WAIT=1 ;;
    --quiet) QUIET=1 ;;
    -h|--help) sed -n '2,15p' "$0"; exit 0 ;;
    *) echo "unknown option: $arg" >&2; exit 2 ;;
  esac
done

log() {
  if [[ -z "$ROOT" ]]; then logger -t ikony -- "$*"; fi
  [[ $QUIET -eq 1 ]] || echo "ikony: $*"
}

# Stored custom icons. There may be none (a fresh install): the maintenance step below still has to run,
# because that is exactly when containers without an icon are waiting for one.
shopt -s nullglob
files=("$ICONS"/*.png)
shopt -u nullglob

mkdir -p "$(dirname "$LOCK")" 2>/dev/null
exec 9>"$LOCK"
if ! flock -n 9; then
  [[ $QUIET -eq 1 ]] || echo "ikony: another restore is running"
  exit 0
fi

if [[ $WAIT -eq 1 && -z "$ROOT" ]]; then
  for _ in $(seq 1 60); do
    docker info >/dev/null 2>&1 && break
    sleep 2
  done
fi

names=$("$PHP" "${PLUGIN_DIR}/include/cli.php" names 2>/dev/null)
if [[ $? -ne 0 || -z "$names" ]]; then
  log "Docker is not available - icons not restored"
  exit 1
fi

declare -A exists=()
while IFS= read -r n; do
  [[ -n "$n" ]] && exists["$n"]=1
done <<< "$names"

mkdir -p "$DISK" "$RAM" 2>/dev/null
changed=0
failed=0
for src in "${files[@]}"; do
  name=$(basename "$src" .png)
  [[ "$name" =~ ^[a-zA-Z0-9][a-zA-Z0-9_.-]*$ ]] || continue
  [[ -n "${exists[$name]:-}" ]] || continue
  targets=("$DISK/${name}-icon.png" "$RAM/${name}-icon.png")
  [[ -d "$LEGACY" ]] && targets+=("$LEGACY/${name}-icon.png")
  for dst in "${targets[@]}"; do
    if ! cmp -s "$src" "$dst"; then
      if cp -f "$src" "$dst.ikony.tmp" 2>/dev/null && mv -f "$dst.ikony.tmp" "$dst" 2>/dev/null; then
        changed=$((changed + 1))
      else
        rm -f "$dst.ikony.tmp" 2>/dev/null
        failed=$((failed + 1))
      fi
    fi
  done
done

# Point docker.json entries at the RAM cache (fixes containers that had no icon before).
sync_out=$("$PHP" "${PLUGIN_DIR}/include/cli.php" sync 2>&1) || failed=$((failed + 1))

# 1.2.0: repair icon files that are not PNGs and fill in icons for containers that have none. Only the start events
# (--wait) also load the icon indexes into RAM. A failure here never fails the restore.
maint_args=(maintain)
[[ $WAIT -eq 1 ]] && maint_args+=(--prewarm)
maint_out=$("$PHP" "${PLUGIN_DIR}/include/cli.php" "${maint_args[@]}" 2>&1) || log "maintenance failed: ${maint_out:0:200}"
if [[ "$maint_out" == *'"applied":[{'* || "$maint_out" == *'"fixed":["'* ]]; then log "maintenance: ${maint_out:0:400}"; fi

if [[ $changed -gt 0 || $failed -gt 0 ]]; then
  log "restored ${changed} icon file(s), ${failed} error(s) ${sync_out}"
elif [[ $QUIET -eq 0 ]]; then
  echo "ikony: all icons up to date ${sync_out}"
fi
[[ $failed -eq 0 ]]
