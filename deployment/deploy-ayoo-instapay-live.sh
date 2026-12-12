#!/usr/bin/env bash
# AYOO LIVE InstaPay handler. Installs CODE ONLY; NEVER releases money switches.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" == "/home/vremetxe/repositories/ayooph.8remixes.com" ]] || { echo 'STOP: Wrong Git root'; exit 1; }
[[ -d "$LIVE/admin" && -d "$LIVE/api/v1" && ! -L "$LIVE/admin" && ! -L "$LIVE/api/v1" ]] || { echo 'STOP: Unexpected LIVE paths'; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
REQUIRED=(
 "api/v1/_smart_pabili_instapay.php"
 "api/v1/_smart_pabili_instapay_live.php"
 "api/v1/_smart_pabili_v3.php"
 "api/v1/_smart_pabili_v3_payments.php"
 "admin/ayoo_instapay_live.php"
 "tests/ayoo_instapay_live_offline_test.php"
)
for rel in "${REQUIRED[@]}"; do
 [[ -f "$ROOT/$rel" && ! -L "$ROOT/$rel" ]] || { echo "STOP: Missing source: $rel"; exit 1; }
 php -l "$ROOT/$rel" >/dev/null
 done
[[ "$(git hash-object "$ROOT/api/v1/_smart_pabili_instapay.php")" == '38ac95fc86f843d4091657783500794086a7ce54' ]] || { echo 'STOP: Unexpected existing InstaPay bridge'; exit 1; }
[[ "$(git hash-object "$ROOT/api/v1/_smart_pabili_instapay_live.php")" == '28592cbfdfb66d5968753326776f675727e7b4b9' ]] || { echo 'STOP: LIVE handler SHA mismatch'; exit 1; }
[[ "$(git hash-object "$ROOT/admin/ayoo_instapay_live.php")" == 'e075259ecc076e86798bdd773704a37336f257f0' ]] || { echo 'STOP: LIVE readiness UI SHA mismatch'; exit 1; }
[[ "$(git hash-object "$ROOT/api/v1/_smart_pabili_v3.php")" == '30639637b3d54b9e5e255a24e5ddb0e62fc2be1b' ]] || { echo 'STOP: Rider V3 gate SHA mismatch'; exit 1; }
[[ "$(git hash-object "$ROOT/api/v1/_smart_pabili_v3_payments.php")" == 'ade5edb9093deab75ce4043fdce7775c7261bece' ]] || { echo 'STOP: Rider V3 payments SHA mismatch'; exit 1; }
php "$ROOT/tests/ayoo_instapay_live_offline_test.php"
FILE_LIST=("api/v1/_smart_pabili_instapay_live.php" "admin/ayoo_instapay_live.php")
ALL=true
for rel in "${FILE_LIST[@]}"; do
 target="$LIVE/$rel"
 [[ ! -L "$target" ]] || { echo 'STOP: Symlink target disallowed'; exit 1; }
 if [[ -e "$target" ]]; then
  [[ -f "$target" ]] || { echo "STOP: LIVE target is not a file: $rel"; exit 1; }
  current="$(git hash-object "$target")"
  desired="$(git hash-object "$ROOT/$rel")"
  if [[ "$rel" == "admin/ayoo_instapay_live.php" ]]; then
   [[ "$current" == "$desired" || "$current" == "26bb62ad0d8890852655ac7b1bebc1a7efd76118" || "$current" == "c4e488e16497222a639aff7ba63434c82e4cb4af" || "$current" == "b84102c98044f075aee5ba64ac09d57ad6e7cbf4" ]] || { echo 'STOP: unknown existing LIVE InstaPay UI'; exit 1; }
  else
   [[ "$current" == "$desired" || "$current" == "809b2a534f501b75f6151afa15c61d8ae8ee6590" ]] || { echo "STOP: Unrecognized existing LIVE module $rel"; exit 1; }
  fi
  [[ "$current" == "$desired" ]] || ALL=false
 else ALL=false; fi
 done
if [[ "$ALL" == true ]]; then echo 'SUCCESS: LIVE InstaPay handler already installed. No money sent; owner controls unchanged.';exit 0;fi
[[ ! -L "$BACKUPS" ]] || { echo 'STOP: Unsafe backup path';exit 1; }
mkdir -p "$BACKUPS";chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/ayoo-live-instapay-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
rollback(){ echo 'STOP: Deployment failed; restoring new-file state.'; for rel in "${FILE_LIST[@]}"; do if [[ -f "$BACKUP/$rel" ]];then cp -p "$BACKUP/$rel" "$LIVE/$rel";else rm -f "$LIVE/$rel";fi;done; }
# Complete every backup BEFORE replacing any live module.
for rel in "${FILE_LIST[@]}"; do
 target="$LIVE/$rel"
 if [[ -f "$target" ]]; then mkdir -p "$BACKUP/$(dirname "$rel")"; cp -p "$target" "$BACKUP/$rel"; fi
 done
trap rollback ERR
for rel in "${FILE_LIST[@]}"; do
 target="$LIVE/$rel"
 desired="$(git hash-object "$ROOT/$rel")"
 [[ -f "$target" && "$(git hash-object "$target")" == "$desired" ]] && continue
 temp="$(mktemp "$target.deploy.XXXXXXXX")"
 cp "$ROOT/$rel" "$temp"; chmod 0644 "$temp"; php -l "$temp" >/dev/null
 [[ "$(git hash-object "$temp")" == "$desired" ]]
 mv -f "$temp" "$target"
 [[ "$(git hash-object "$target")" == "$desired" ]]
 done
trap - ERR
echo 'SUCCESS: LIVE InstaPay PHP modules deployed. Rider APK unchanged.'
echo 'NO PAYOUT SENT; live enablement requires separate owner switches, limits, seller approval and Rider confirmation.'
echo "Backup: $BACKUP"
