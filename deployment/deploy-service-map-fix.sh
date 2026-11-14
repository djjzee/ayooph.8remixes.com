#!/usr/bin/env bash
# AYOO Service Cities map — scoped deployment of reviewed map-only UI fixes.
# Does not change database files, orders, wallets, users, or other application code.
set -Eeuo pipefail
umask 077

SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: Source must be a separate Git checkout"; exit 1; }
[[ -d "$LIVE/admin/assets" && -d "$SOURCE/admin/assets" ]] || { echo "ERROR: Service Cities source or live folder missing"; exit 1; }
command -v git >/dev/null || { echo "ERROR: git not installed"; exit 1; }
command -v php >/dev/null || { echo "ERROR: php not installed"; exit 1; }

FILES=("admin/assets/service-area-map.js" "admin/_service_map.php")
declare -A REVIEWED_HASH=(
  ["admin/assets/service-area-map.js"]="4839217f26bd5895ff2a517859e5808c320e08ed"
  ["admin/_service_map.php"]="94b810728983b091b175b80be04b785d9d5d0dbf"
)
declare -A EXISTED=()
declare -A LIVE_HASH=()
all_current=true

# Validate both source files and the destination paths before writing anything.
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"
  dst="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: Unsafe source or destination: $rel"; exit 1; }
  [[ "$(git hash-object "$src")" == "${REVIEWED_HASH[$rel]}" ]] || { echo "ERROR: Source changed since review: $rel"; exit 1; }
  if [[ "$rel" == *.php ]]; then php -l "$src" >/dev/null; fi
  if [[ -e "$dst" ]]; then
    [[ -f "$dst" ]] || { echo "ERROR: Unexpected live file type: $rel"; exit 1; }
    EXISTED["$rel"]=1
    LIVE_HASH["$rel"]="$(git hash-object "$dst")"
  else
    EXISTED["$rel"]=0
    LIVE_HASH["$rel"]="MISSING"
  fi
  if [[ "${LIVE_HASH[$rel]}" != "${REVIEWED_HASH[$rel]}" ]]; then all_current=false; fi
done

if [[ "$all_current" == true ]]; then
  echo "SUCCESS: Service Cities map UI files are already deployed"
  exit 0
fi

mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/service-cities-map-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}"; do
  if [[ "${EXISTED[$rel]}" == 1 ]]; then
    mkdir -p "$BACKUP/$(dirname "$rel")"
    cp -p "$LIVE/$rel" "$BACKUP/$rel"
  fi
done

rollback() {
  echo "ERROR: Service Cities deploy failed; restoring previous map UI files"
  for rel in "${FILES[@]}"; do
    if [[ "${EXISTED[$rel]}" == 1 ]]; then
      cp -p "$BACKUP/$rel" "$LIVE/$rel" || true
    else
      rm -f "$LIVE/$rel" || true
    fi
  done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
  dst="$LIVE/$rel"
  tmp="$(mktemp "$dst.deploy.XXXXXXXX")"
  cp "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  if [[ "$rel" == *.php ]]; then php -l "$tmp" >/dev/null; fi
  mv -f "$tmp" "$dst"
  [[ "$(git hash-object "$dst")" == "${REVIEWED_HASH[$rel]}" ]]
done
trap - ERR

echo "SUCCESS: Installed reviewed Service Cities map fix (2 files)"
echo "Backup: $BACKUP"
echo "No database, account, order, wallet or customer-credit files modified."
