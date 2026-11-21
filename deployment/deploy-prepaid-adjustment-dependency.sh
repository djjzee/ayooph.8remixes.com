#!/usr/bin/env bash
# Restore the required, pure PHP prepaid adjustment helper into live webroot.
# cPanel tracks source in its Git checkout; the live site is a separate directory.
# This must run BEFORE PHP files that require this helper.
set -Eeuo pipefail
umask 077

SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
REL="api/v1/_smart_pabili_prepaid_adjustment.php"
EXPECTED_SHA="601e493392560c19d354a076a93282fb8ab09774"
SRC="$SOURCE/$REL"
DST="$LIVE/$REL"

[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: source cannot be live webroot"; exit 1; }
[[ -d "$LIVE/api/v1" && -f "$SRC" && ! -L "$SRC" && ! -L "$DST" ]] || { echo "ERROR: source or live webroot is missing/unsafe"; exit 1; }
command -v php >/dev/null
command -v git >/dev/null
php -l "$SRC" >/dev/null
[[ "$(git hash-object "$SRC")" == "$EXPECTED_SHA" ]] || { echo "ERROR: unreviewed prepaid helper source"; exit 1; }

if [[ -e "$DST" ]]; then
  [[ -f "$DST" ]] || { echo "ERROR: live helper is not a regular file"; exit 1; }
  [[ "$(git hash-object "$DST")" == "$EXPECTED_SHA" ]] || {
    echo "ERROR: live helper differs from reviewed SHA; manual review needed (not overwritten)"; exit 1;
  }
  echo "SUCCESS: prepaid adjustment dependency already deployed"
  exit 0
fi

TMP="$(mktemp "$DST.deploy.XXXXXXXX")"
cleanup() { rm -f "$TMP"; }
trap cleanup EXIT
cp "$SRC" "$TMP"
chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
[[ "$(git hash-object "$TMP")" == "$EXPECTED_SHA" ]] || { echo "ERROR: copied helper SHA mismatch"; exit 1; }
# Refuse concurrent replacement; do not overwrite an unknown existing file.
if [[ -e "$DST" ]]; then
  echo "ERROR: helper appeared during deployment; no overwrite"
  exit 1
fi
mv "$TMP" "$DST"
[[ "$(git hash-object "$DST")" == "$EXPECTED_SHA" ]]
echo "SUCCESS: missing prepaid adjustment PHP dependency deployed"
echo "No SQL, user registrations, wallets, COD or PayMongo funds were changed."
