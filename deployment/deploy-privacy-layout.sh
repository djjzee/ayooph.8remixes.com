#!/usr/bin/env bash
# Privacy layout only. Preserve the legal content and request handler.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
REL="privacy/index.php"
SRC="$ROOT/$REL"
DST="$LIVE/$REL"
OLD="3340442b4aa63fccefb4f65b2c563c622f72e5ac"
NEW="f124ac091be7cb8f86b798589f3a8d2c55e2da98"
[[ "$ROOT" != "$LIVE" && "$ROOT" != "$LIVE/"* ]] || { echo "ERROR: run from Git repository"; exit 1; }
[[ -f "$SRC" && ! -L "$SRC" && -f "$DST" && ! -L "$DST" && ! -L "$(dirname "$DST")" ]] || { echo "ERROR: unsafe privacy path"; exit 1; }
[[ "$(git hash-object "$SRC")" == "$NEW" ]] || { echo "ERROR: unreviewed privacy source"; exit 1; }
php -l "$SRC" >/dev/null
CURRENT="$(git hash-object "$DST")"
if [[ "$CURRENT" == "$NEW" ]]; then echo "SUCCESS: privacy layout already deployed"; exit 0; fi
[[ "$CURRENT" == "$OLD" ]] || { echo "ERROR: unknown production privacy version ($CURRENT); no changes"; exit 1; }
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || exit 1
mkdir -p "$BACKUPS"; chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/privacy-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
cp -p "$DST" "$BACKUP/index.php"
TMP="$(mktemp "$DST.deploy.XXXXXXXX")"
trap 'rm -f "$TMP"' EXIT
cp "$SRC" "$TMP"; chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
[[ "$(git hash-object "$TMP")" == "$NEW" ]]
mv -f "$TMP" "$DST"
echo "SUCCESS: privacy layout deployed. Backup: $BACKUP"
