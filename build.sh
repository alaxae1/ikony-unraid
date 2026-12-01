#!/bin/bash
# Build the Slackware package (.txz) for the Ikony Unraid plugin and update ikony.plg.
#
# Usage:
#   ./build.sh                 build the version declared in ikony.plg
#   ./build.sh --version 1.1.0 bump version (plg + PHP constant), then build
#
# Works on Unraid itself (makepkg available) and on any Linux with GNU tar + xz.
set -euo pipefail

cd "$(dirname "$(readlink -f "$0")")"
PLG="ikony.plg"
SRC="src"
OUT="archive"
BOOT="src/usr/local/emhttp/plugins/ikony/include/lib/bootstrap.php"

if [[ "${1:-}" == "--version" ]]; then
  NEW="${2:-}"
  [[ "$NEW" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Version must be SemVer X.Y.Z" >&2; exit 2; }
  sed -i -E "s|(<!ENTITY version +\")[^\"]+(\">)|\1${NEW}\2|" "$PLG"
  sed -i -E "s|^const VERSION = '[^']+';|const VERSION = '${NEW}';|" "$BOOT"
fi

VERSION=$(sed -n -E 's|.*<!ENTITY version +"([^"]+)">.*|\1|p' "$PLG")
PHPVER=$(sed -n -E "s|^const VERSION = '([^']+)';|\1|p" "$BOOT")
[[ -n "$VERSION" ]] || { echo "Cannot read version from $PLG" >&2; exit 1; }
[[ "$VERSION" == "$PHPVER" ]] || { echo "Version mismatch: plg=$VERSION php=$PHPVER (use --version)" >&2; exit 1; }

PKG="ikony-${VERSION}-noarch-1.txz"
mkdir -p "$OUT"

# Sanity checks before packaging
if command -v php >/dev/null; then
  while IFS= read -r -d '' f; do php -l "$f" >/dev/null || { echo "PHP syntax error: $f" >&2; exit 1; }; done \
    < <(find "$SRC" -name '*.php' -print0)
fi
for f in "$SRC"/usr/local/emhttp/plugins/ikony/scripts/*.sh "$SRC"/usr/local/emhttp/plugins/ikony/event/*; do
  bash -n "$f"
done
command -v xmllint >/dev/null && xmllint --noout "$PLG"

STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT
cp -a "$SRC"/. "$STAGE"/
find "$STAGE" -type d -exec chmod 755 {} +
find "$STAGE" -type f -exec chmod 644 {} +
chmod 755 "$STAGE"/usr/local/emhttp/plugins/ikony/scripts/*.sh "$STAGE"/usr/local/emhttp/plugins/ikony/event/*

rm -f "$OUT/$PKG"
if command -v makepkg >/dev/null && [[ $EUID -eq 0 ]]; then
  (cd "$STAGE" && makepkg -l y -c y "$OLDPWD/$OUT/$PKG" >/dev/null)
else
  # Deterministic GNU tar equivalent of makepkg (installpkg accepts it).
  tar --sort=name --owner=0 --group=0 --numeric-owner --mtime="@${SOURCE_DATE_EPOCH:-$(git log -1 --format=%ct 2>/dev/null || date +%s)}" \
      -C "$STAGE" -cf - . | xz -9e > "$OUT/$PKG"
fi

MD5=$(md5sum "$OUT/$PKG" | cut -d' ' -f1)
sed -i -E "s|(<!ENTITY md5 +\")[0-9a-f]*(\">)|\1${MD5}\2|" "$PLG"
command -v xmllint >/dev/null && xmllint --noout "$PLG"

echo "Built $OUT/$PKG"
echo "MD5   $MD5 (written to $PLG)"
