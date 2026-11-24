#!/usr/bin/env bash
# Deploy only the reviewed Pabili Stores missing-include fix to the existing
# Namecheap webroot. No SQL, PayMongo, COD, order, wallet or KYC changes.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
REL="admin/pabili_stores.php"
OLD_SHA="a47d650818b72bcdb8eea8fd447602a0085d3526"
NEW_SHA="d6febd530edfaf2846f957ca1339ee3bd247be9e"
SRC="$SOURCE/$REL"
DST="$LIVE/$REL"

[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: checkout cannot equal LIVE webroot"; exit 1; }
[[ -d "$LIVE/admin" && -d "$LIVE/api/v1" && ! -L "$LIVE/admin" && ! -L "$LIVE/api/v1" ]] || { echo "ERROR: unexpected live root"; exit 1; }
[[ -f "$SRC" && -f "$DST" && ! -L "$SRC" && ! -L "$DST" ]] || { echo "ERROR: missing or unsafe Admin source/destination"; exit 1; }
[[ -f "$LIVE/api/v1/_store_organizer.php" && ! -L "$LIVE/api/v1/_store_organizer.php" ]] || { echo "ERROR: live Store Organizer helper is missing. Nothing changed."; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
php -l "$SRC" >/dev/null
php -l "$LIVE/api/v1/_store_organizer.php" >/dev/null
[[ "$(git hash-object "$SRC")" == "$NEW_SHA" ]] || { echo "ERROR: unexpected Pabili Stores source version"; exit 1; }
CURRENT="$(git hash-object "$DST")"
if [[ "$CURRENT" == "$NEW_SHA" ]]; then
  echo "SUCCESS: reviewed Pabili Stores fix is already installed."
  exit 0
fi
[[ "$CURRENT" == "$OLD_SHA" || "$CURRENT" == "4f71c7fb622698081697b3b1ae257d7cf465bc92" ]] || {
  echo "ERROR: live Pabili Stores differs from approved baseline; no changes. SHA=$CURRENT"
  exit 1
}
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup directory"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/pabili-stores-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
cp -p "$DST" "$BACKUP/pabili_stores.php"
TMP="$(mktemp "$DST.deploy.XXXXXXXX")"
trap 'rm -f "$TMP"' EXIT
cp "$SRC" "$TMP"
chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
[[ "$(git hash-object "$TMP")" == "$NEW_SHA" ]] || { echo "ERROR: copied PHP SHA mismatch"; exit 1; }
mv -f "$TMP" "$DST"
if [[ "$(git hash-object "$DST")" != "$NEW_SHA" ]]; then
  cp -p "$BACKUP/pabili_stores.php" "$DST"
  echo "ERROR: verification failed; previous file restored"
  exit 1
fi
echo "SUCCESS: redirected legacy Pabili Stores to Store Organizer and isolated managed edits."
echo "Backup: $BACKUP/pabili_stores.php"
echo "No database or financial data was changed."
