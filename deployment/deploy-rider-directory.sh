#!/usr/bin/env bash
# Guarded admin directory deployment; code only.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
REL="admin/index.php"
SRC="$ROOT/$REL"
DST="$LIVE/$REL"
OLD="d7e673fc3fd3fb637b101d266aa61080d7c7f490"
NEW="d75db841203f66b7ec7430ff2b6e6f882a1511a0"
[[ "$ROOT" != "$LIVE" && "$ROOT" != "$LIVE/"* ]] || { echo "ERROR: run from Git repository"; exit 1; }
[[ -f "$SRC" && ! -L "$SRC" && -f "$DST" && ! -L "$DST" && ! -L "$(dirname "$DST")" ]] || { echo "ERROR: unsafe admin path"; exit 1; }
[[ "$(git hash-object "$SRC")" == "$NEW" ]] || { echo "ERROR: unreviewed admin source"; exit 1; }
php -l "$SRC" >/dev/null
CURRENT="$(git hash-object "$DST")"
if [[ "$CURRENT" == "$NEW" ]]; then echo "SUCCESS: rider directory already deployed"; exit 0; fi
[[ "$CURRENT" == "$OLD" || "$CURRENT" == "c4045136e76ac7e553d86a26c5760e2d45a364af" ]] || { echo "ERROR: unknown production admin version ($CURRENT); no changes"; exit 1; }
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || exit 1
mkdir -p "$BACKUPS"; chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/rider-directory-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
cp -p "$DST" "$BACKUP/index.php"
TMP="$(mktemp "$DST.deploy.XXXXXXXX")"
trap 'rm -f "$TMP"' EXIT
cp "$SRC" "$TMP"; chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
[[ "$(git hash-object "$TMP")" == "$NEW" ]]
mv -f "$TMP" "$DST"
echo "SUCCESS: rider directory deployed. Backup: $BACKUP"
