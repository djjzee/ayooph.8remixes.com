#!/usr/bin/env bash
# AYOO 15b88a3: install vetted personal GCash QR dependency before V3 rollout.
# Code-only, NO SQL, NO wallet outgoing calls and NO configuration toggles.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
EXPECTED_ROOT="/home/vremetxe/repositories/ayooph.8remixes.com"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" == "$EXPECTED_ROOT" && "$ROOT" != "$LIVE" ]] || { echo "ERROR: Unexpected source root"; exit 1; }
[[ -d "$LIVE/api/v1" && -d "$LIVE/admin" && ! -L "$LIVE/api/v1" && ! -L "$LIVE/admin" ]] || { echo "ERROR: Unexpected live site layout"; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
# These Git blob hashes bind the script to the reviewed, exact QR implementation.
declare -A EXPECTED=(
 ["api/v1/_smart_pabili_personal_qr.php"]="5c042bc280d3be6e6c511f7d3240addcb04832ab"
 ["admin/ayoo_personal_gcash_qr.php"]="777c8423eaffae8137189d0605d9ff0a429af9f2"
 ["api/v1/_smart_pabili_qrph.php"]="b732d9ea18b8abd923136b95fe97bb0416862495"
 ["api/v1/_smart_pabili_v3.php"]="30639637b3d54b9e5e255a24e5ddb0e62fc2be1b"
 ["api/v1/_smart_pabili_v3_payments.php"]="528bc95500327c6d7fb0edcc4acd7cc8a89367df"
 ["api/v1/orders/purchase.php"]="96dfde09dea0f1af466eb8b6f303e0f0cf93f996"
)
FILES=("api/v1/_smart_pabili_personal_qr.php" "admin/ayoo_personal_gcash_qr.php")
for rel in "${!EXPECTED[@]}"; do
 src="$ROOT/$rel"
 [[ -f "$src" && ! -L "$src" ]] || { echo "ERROR: source missing: $rel"; exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED[$rel]}" ]] || { echo "ERROR: source changed without approval: $rel"; exit 1; }
 php -l "$src" >/dev/null || { echo "ERROR: PHP syntax failure: $rel"; exit 1; }
done
php "$ROOT/tests/ayoo_personal_gcash_approved_qr_test.php" >/dev/null || { echo "ERROR: personal QR offline test failed"; exit 1; }
# Fail closed on any pre-existing unknown file BEFORE writing to webroot.
all_current=true
for rel in "${FILES[@]}"; do
 dest="$LIVE/$rel"
 [[ ! -L "$dest" ]] || { echo "ERROR: unsafe symlink: $rel"; exit 1; }
 if [[ -e "$dest" ]]; then
  [[ -f "$dest" ]] || { echo "ERROR: unsafe live file: $rel"; exit 1; }
  current_sha="$(git hash-object "$dest")"
  if [[ "$rel" == "api/v1/_smart_pabili_personal_qr.php" ]]; then
   [[ "$current_sha" == "${EXPECTED[$rel]}" || "$current_sha" == "ac68533e20c089f19dc647dfd7f85eaee7e4f1f4" ]] || { echo "ERROR: unknown live QR helper: $rel ($current_sha)"; exit 1; }
  elif [[ "$rel" == "admin/ayoo_personal_gcash_qr.php" ]]; then
   [[ "$current_sha" == "${EXPECTED[$rel]}" || "$current_sha" == "0abc80c64a5d178de2e9a8441ab3e9836b984b7c" ]] || { echo "ERROR: unknown LIVE seller QR Finance module: $rel"; exit 1; }
  else
   [[ "$current_sha" == "${EXPECTED[$rel]}" ]] || { echo "ERROR: unknown live file: $rel"; exit 1; }
  fi
  [[ "$current_sha" == "${EXPECTED[$rel]}" ]] || all_current=false
 else
  all_current=false
 fi
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: AYOO personal QR helper and Admin page already installed"; exit 0; fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup location"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
created=()
upgraded=()
backup_session="$BACKUPS/personal-qr-collation-$(date -u +%Y%m%dT%H%M%SZ)-$$"
mkdir -p -- "$backup_session"
chmod 0700 "$backup_session"
rollback() {
 echo "ERROR: Personal QR patch failed; restoring backed-up live files"
 for rel in "${created[@]}"; do rm -f -- "$LIVE/$rel" || true; done
 for rel in "${upgraded[@]}"; do
  if [[ -f "$backup_session/$rel" ]]; then cp -p -- "$backup_session/$rel" "$LIVE/$rel" || true; fi
 done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
 dest="$LIVE/$rel"
 if [[ -f "$dest" && "$(git hash-object "$dest")" == "${EXPECTED[$rel]}" ]]; then continue; fi
 temp="$(mktemp "$dest.deploy.XXXXXXXX")"
 cp -- "$ROOT/$rel" "$temp"
 chmod 0644 "$temp"
 php -l "$temp" >/dev/null
 [[ "$(git hash-object "$temp")" == "${EXPECTED[$rel]}" ]]
 if [[ -f "$dest" ]]; then
  mkdir -p -- "$backup_session/$(dirname "$rel")"
  cp -p -- "$dest" "$backup_session/$rel"
  upgraded+=("$rel")
 else
  created+=("$rel")
 fi
 mv -f -- "$temp" "$dest"
 [[ "$(git hash-object "$dest")" == "${EXPECTED[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: personal GCash QR support files installed; outgoing payment NOT activated."
echo "SQL migration remains separate. No PayMongo funds were touched."
