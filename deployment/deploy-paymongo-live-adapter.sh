#!/usr/bin/env bash
# AYOO v2 outbound PayMongo QR adapter installation. CODE ONLY.
# Does not unlock the real-money kill switch, edit the database or initiate a transfer.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
REL="api/v1/_smart_pabili_paymongo_live_adapter.php"
SHA="5a28f7652a5e6317a5426473b34a585c634df381"
TEST_SHA="9fe81ba8b83068bdb7a93498439a412ebf25eb9e"
[[ "$ROOT" == "/home/vremetxe/repositories/ayooph.8remixes.com" ]] || { echo "ERROR: wrong Git source root";exit 1; }
[[ -d "$LIVE/api/v1" && ! -L "$LIVE/api/v1" ]] || { echo "ERROR: invalid live API directory";exit 1; }
command -v php >/dev/null
command -v git >/dev/null
SRC="$ROOT/$REL"
DST="$LIVE/$REL"
[[ -f "$SRC" && ! -L "$SRC" && ! -L "$DST" ]] || { echo "ERROR: missing or symlinked adapter";exit 1; }
[[ "$(git hash-object "$SRC")" == "$SHA" ]] || { echo "ERROR: unreviewed adapter source";exit 1; }
[[ "$(git hash-object "$ROOT/tests/ayoo_paymongo_live_adapter_offline_test.php")" == "$TEST_SHA" ]] || { echo "ERROR: unreviewed regression tests";exit 1; }
php -l "$SRC" >/dev/null
php "$ROOT/tests/ayoo_paymongo_live_adapter_offline_test.php"
if [[ -f "$DST" && "$(git hash-object "$DST")" == "$SHA" ]]; then
 echo "ALREADY DEPLOYED: PayMongo v2 QR adapter"; exit 0
fi
if [[ -e "$DST" ]]; then echo "ERROR: existing live adapter differs from reviewed version; no overwrite";exit 1;fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup path";exit 1; }
mkdir -p "$BACKUPS"; chmod 0700 "$BACKUPS"
TEMP="$(mktemp "$DST.deploy.XXXXXXXX")"
trap 'rm -f -- "$TEMP"' EXIT
cp -- "$SRC" "$TEMP"
chmod 0644 "$TEMP"
php -l "$TEMP" >/dev/null
[[ "$(git hash-object "$TEMP")" == "$SHA" ]] || { echo "ERROR: staged hash mismatch";exit 1; }
[[ ! -e "$DST" ]] || { echo "ERROR: file appeared concurrently";exit 1; }
mv -- "$TEMP" "$DST"
[[ "$(git hash-object "$DST")" == "$SHA" ]] || { echo "ERROR: live file hash mismatch";exit 1; }
echo "SUCCESS: Verified PayMongo live reconciliation adapter installed. NO transfers sent; live authorization unchanged."
