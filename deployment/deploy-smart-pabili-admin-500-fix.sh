#!/usr/bin/env bash
# Deploy exactly one reviewed Smart Pabili Admin PHP file to Namecheap LIVE.
# No database changes, LIVE payment toggle, PayMongo transfer or COD mutations.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
REL="admin/smart_pabili.php"
OLD_SHA="249ebdda9fad44ecca5956d10ad2fc2e14e745e9"
NEW_SHA="a6583b37727bad3ee7da94e6d7f069aa6811ebbd"
SRC="$SOURCE/$REL"
DST="$LIVE/$REL"

[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: checkout cannot equal LIVE webroot"; exit 1; }
[[ -d "$LIVE/admin" && -d "$LIVE/api/v1" && ! -L "$LIVE/admin" && ! -L "$LIVE/api/v1" ]] || { echo "ERROR: unexpected production webroot"; exit 1; }
[[ -f "$SRC" && -f "$DST" && ! -L "$SRC" && ! -L "$DST" ]] || { echo "ERROR: missing or unsafe Admin file"; exit 1; }
for dependency in "$LIVE/admin/_stage2.php" "$LIVE/admin/_smart_pabili_v2_admin.php" "$LIVE/api/v1/_smart_pabili_shopping.php"; do
  [[ -f "$dependency" && ! -L "$dependency" ]] || { echo "ERROR: required live module missing: $dependency"; exit 1; }
  php -l "$dependency" >/dev/null
done
command -v git >/dev/null
command -v php >/dev/null
php -l "$SRC" >/dev/null
[[ "$(git hash-object "$SRC")" == "$NEW_SHA" ]] || { echo "ERROR: unreviewed Smart Pabili source version"; exit 1; }
CURRENT="$(git hash-object "$DST")"
if [[ "$CURRENT" == "$NEW_SHA" ]]; then
  echo "SUCCESS: Smart Pabili Admin repair is already installed"
  exit 0
fi
[[ "$CURRENT" == "$OLD_SHA" ]] || { echo "ERROR: live file differs from reviewed version (SHA=$CURRENT); no changes"; exit 1; }
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup directory"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/smart-pabili-admin-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
cp -p "$DST" "$BACKUP/smart_pabili.php"
TMP="$(mktemp "$DST.deploy.XXXXXXXX")"
trap 'rm -f "$TMP"' EXIT
cp "$SRC" "$TMP"
chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
[[ "$(git hash-object "$TMP")" == "$NEW_SHA" ]] || { echo "ERROR: staging PHP mismatch"; exit 1; }
mv -f "$TMP" "$DST"
if [[ "$(git hash-object "$DST")" != "$NEW_SHA" ]]; then
  cp -p "$BACKUP/smart_pabili.php" "$DST"
  echo "ERROR: deploy verification failed, previous PHP restored"
  exit 1
fi
echo "SUCCESS: Smart Pabili Admin HTTP 500 missing-module repair deployed"
echo "Backup: $BACKUP/smart_pabili.php"
echo "No database or financial records changed."
