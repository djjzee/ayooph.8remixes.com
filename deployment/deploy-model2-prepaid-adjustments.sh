#!/usr/bin/env bash
# AYOO Secure Smart Pabili receipts: 4-file-only rollout.
# Never modify wallet ledger contents, COD allocation, DB schema or settings.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUP_ROOT="/home/vremetxe/ayoo-deploy-backups"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo 'ERROR: Source checkout must not be the live folder'; exit 1; }
command -v php >/dev/null || { echo 'ERROR: PHP CLI is required'; exit 1; }
command -v git >/dev/null || { echo 'ERROR: git is required'; exit 1; }
declare -a FILES=(
  "api/v1/_smart_pabili_v3_orders.php"
  "api/v1/_smart_pabili_v3_payments.php"
  "api/v1/_smart_pabili_v3_proofs.php"
  "api/v1/_smart_pabili_shopping.php"
)
declare -A APPROVED_OLD=(
  ["api/v1/_smart_pabili_v3_orders.php"]="7d08086175a473fbd40467e90e1721d5287201a9"
  ["api/v1/_smart_pabili_v3_payments.php"]="aaac7ab44873325f2101a7cb04699c64829558af"
  ["api/v1/_smart_pabili_v3_proofs.php"]="fe25b25a85b44a5a346625f8d0fb64e11010e91f"
  ["api/v1/_smart_pabili_shopping.php"]="3527b923bc5365608d5cbdaa131f151b52e562be"
)
declare -A TARGET=(
  ["api/v1/_smart_pabili_v3_orders.php"]="e6cc4d3c4c95b3c8e6db05aab683bc64d8698672"
  ["api/v1/_smart_pabili_v3_payments.php"]="ffea36b8c18761dfa6a9c50cdef861cb976d419c"
  ["api/v1/_smart_pabili_v3_proofs.php"]="c5d0762caf7f8654aab9ce5260c1b1656da19b32"
  ["api/v1/_smart_pabili_shopping.php"]="c2bf7b072157d8b5cc59ac5259d1e05401790382"
)
declare -A ACTUAL=()
for rel in "${FILES[@]}"; do
  [[ -f "$SOURCE/$rel" && -f "$LIVE/$rel" ]] || { echo "ERROR: Missing source/live file $rel"; exit 1; }
  [[ ! -L "$SOURCE/$rel" && ! -L "$LIVE/$rel" ]] || { echo "ERROR: Symlink not permitted for $rel"; exit 1; }
  php -l "$SOURCE/$rel" >/dev/null
  new="$(git hash-object "$SOURCE/$rel")"
  [[ "$new" == "${TARGET[$rel]}" ]] || { echo "ERROR: Source hash changed for $rel"; exit 1; }
  actual="$(git hash-object "$LIVE/$rel")"
  ACTUAL["$rel"]="$actual"
  [[ "$actual" == "${APPROVED_OLD[$rel]}" || "$actual" == "${TARGET[$rel]}" ]] || {
    echo "ERROR: Live $rel differs from reviewed release. No files deployed."
    echo "Live SHA: $actual"
    exit 1
  }
done
already=true
for rel in "${FILES[@]}"; do
  if [[ "${ACTUAL[$rel]}" != "${TARGET[$rel]}" ]]; then already=false; break; fi
done
if [[ "$already" == true ]]; then
  echo "SUCCESS: Smart Pabili receipt patch already installed"; exit 0
fi
mkdir -p "$BACKUP_ROOT"
chmod 0700 "$BACKUP_ROOT"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP="$BACKUP_ROOT/$STAMP-model2-prepaid-adjustments-$(git rev-parse --short=10 HEAD)"
mkdir -m 0700 "$BACKUP"
for rel in "${FILES[@]}"; do mkdir -p "$BACKUP/$(dirname "$rel")"; cp -p "$LIVE/$rel" "$BACKUP/$rel"; done
rollback() {
  echo "ERROR: Scoped deploy failed. Restoring all 4 previous live PHP files."
  for rel in "${FILES[@]}"; do cp -p "$BACKUP/$rel" "$LIVE/$rel" || true; done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
  tmp="$(mktemp "$LIVE/$rel.deploy.XXXXXXXX")"
  cp "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  php -l "$tmp" >/dev/null
  mv -f "$tmp" "$LIVE/$rel"
  php -l "$LIVE/$rel" >/dev/null
  [[ "$(git hash-object "$LIVE/$rel")" == "${TARGET[$rel]}" ]] || false
done
trap - ERR
echo "SUCCESS: Installed 4 reviewed Model 2 prepaid/receipt files."
echo "Backup: $BACKUP"
echo 'No SQL, COD allocation, customer balances or finance records were changed.'
