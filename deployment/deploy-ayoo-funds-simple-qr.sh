#!/usr/bin/env bash
# Reviewed code-only AYOO Funds UI helper installation; never sends any funds.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
REL="admin/_ayoo_funds_qr_card.php"
EXPECTED_HELPER="e83a9c2ff2ce1f90a567cac99620ed2fb91d7d33"
EXPECTED_ADMIN="551da3fcc3d0a1576bf90da63acb31d726034e70"
EXPECTED_PAYMENT="30bf2c73645a8f1493046e8c7ce8f3f92124aeb5"
[[ "$ROOT" == "/home/vremetxe/repositories/ayooph.8remixes.com" ]] || { echo 'ERROR: unexpected Git root';exit 1; }
[[ -d "$LIVE/admin" && -d "$LIVE/api/v1" && ! -L "$LIVE/admin" && ! -L "$LIVE/api/v1" ]] || { echo 'ERROR: unsafe live directories';exit 1; }
command -v git >/dev/null
command -v php >/dev/null
SRC="$ROOT/$REL"
DST="$LIVE/$REL"
[[ -f "$SRC" && ! -L "$SRC" && ! -L "$DST" ]] || { echo 'ERROR: missing or symlinked UI helper';exit 1; }
[[ "$(git hash-object "$SRC")" == "$EXPECTED_HELPER" ]] || { echo 'ERROR: unreviewed UI helper';exit 1; }
[[ "$(git hash-object "$ROOT/admin/smart_pabili_v3.php")" == "$EXPECTED_ADMIN" ]] || { echo 'ERROR: unreviewed Finance source';exit 1; }
[[ "$(git hash-object "$LIVE/admin/smart_pabili_v3.php")" == "$EXPECTED_ADMIN" ]] || { echo 'ERROR: Finance source not deployed; no changes made';exit 1; }
[[ "$(git hash-object "$LIVE/api/v1/_smart_pabili_v3_payments.php")" == "$EXPECTED_PAYMENT" ]] || { echo 'ERROR: backend source not deployed; no changes made';exit 1; }
php -l "$SRC" >/dev/null
php "$ROOT/tests/ayoo_funds_simple_qr_offline_test.php"
if [[ -f "$DST" ]]; then
 [[ "$(git hash-object "$DST")" == "$EXPECTED_HELPER" ]] || { echo 'ERROR: unknown live helper; manual review required';exit 1; }
 echo 'ALREADY DEPLOYED: AYOO Funds simplified QR setup UI';exit 0
fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo 'ERROR: unsafe backup path';exit 1; }
mkdir -p "$BACKUPS";chmod 0700 "$BACKUPS"
TMP="$(mktemp "$DST.deploy.XXXXXXXX")"
trap 'rm -f -- "$TMP"' EXIT
cp -- "$SRC" "$TMP";chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
[[ "$(git hash-object "$TMP")" == "$EXPECTED_HELPER" ]] || { echo 'ERROR: staged helper SHA mismatch';exit 1; }
[[ ! -e "$DST" ]] || { echo 'ERROR: concurrent live file';exit 1; }
mv -- "$TMP" "$DST"
[[ "$(git hash-object "$DST")" == "$EXPECTED_HELPER" ]] || { echo 'ERROR: install hash mismatch';exit 1; }
echo 'SUCCESS: Simple Finance UI deployed. LIVE outgoing switches unchanged. No transfers initiated.'
