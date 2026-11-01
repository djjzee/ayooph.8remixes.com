#!/usr/bin/env bash
# AYOO Customer Credit TEST V1 — code-only, pinned eight-file deploy.
# No SQL, config/.env, wallets, ledgers, orders or live balances are mutated here.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: checkout must be separate from live"; exit 1; }
[[ -d "$LIVE" ]] || { echo "ERROR: live folder missing"; exit 1; }
command -v php >/dev/null
command -v git >/dev/null
FILES=(
  "api/v1/_customer_credit.php"
  "api/v1/_smart_pabili_v3_orders.php"
  "api/v1/_smart_pabili_v3_proofs.php"
  "api/v1/_wallet.php"
  "api/v1/_wallet_paymongo.php"
  "api/v1/customer/credit.php"
  "api/v1/rider/orders/status.php"
  "api/v1/wallet/index.php"
)
declare -A BEFORE=(
  ["api/v1/_customer_credit.php"]="NEW"
  ["api/v1/_smart_pabili_v3_orders.php"]="e6cc4d3c4c95b3c8e6db05aab683bc64d8698672"
  ["api/v1/_smart_pabili_v3_proofs.php"]="c5d0762caf7f8654aab9ce5260c1b1656da19b32"
  ["api/v1/_wallet.php"]="d348d7e576484a6537aeb709bc2bb11a1b2ef4b2"
  ["api/v1/_wallet_paymongo.php"]="08e3a9b50eb5f0579cc425178b174628b2498449"
  ["api/v1/customer/credit.php"]="NEW"
  ["api/v1/rider/orders/status.php"]="346b68e89d5e95de5b60b365dc819914d4ea0ae6"
  ["api/v1/wallet/index.php"]="3bf7fb5c688689be3bb9b248fbdcc4a3411d0179"
)
declare -A AFTER=(
  ["api/v1/_customer_credit.php"]="d23fb6346177db572766166a9431a8e27b427300"
  ["api/v1/_smart_pabili_v3_orders.php"]="d5921893c586fb0182e0fe0c2d4b5af58cde32c1"
  ["api/v1/_smart_pabili_v3_proofs.php"]="a41ec294ef054878ccae889b58bbe2f1efdbe002"
  ["api/v1/_wallet.php"]="fc8588e470cad688483083275c9c40045f879589"
  ["api/v1/_wallet_paymongo.php"]="9d38bdf13b6ad98e3b9cba0895bf91d0da4581e7"
  ["api/v1/customer/credit.php"]="5976924f2767f8b6fbea877710e6ade2fc2ac191"
  ["api/v1/rider/orders/status.php"]="200dbee48c1e7653ed9ade09735d6e0a5e9a8ade"
  ["api/v1/wallet/index.php"]="ce50a96fcc12b58e9fac0b7226fc5fb149449dc3"
)
declare -A EXISTS=()
declare -A LIVE_HASH=()
# Validate every file before making any live change.
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"; dst="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: unsafe/missing source $rel"; exit 1; }
  php -l "$src" >/dev/null
  [[ "$(git hash-object "$src")" == "${AFTER[$rel]}" ]] || { echo "ERROR: unapproved source content $rel"; exit 1; }
  if [[ -e "$dst" ]]; then
    [[ -f "$dst" ]] || { echo "ERROR: live path not a regular file $rel"; exit 1; }
    EXISTS["$rel"]=1
    LIVE_HASH["$rel"]="$(git hash-object "$dst")"
    [[ "${LIVE_HASH[$rel]}" == "${AFTER[$rel]}" || "${LIVE_HASH[$rel]}" == "${BEFORE[$rel]}" ]] || {
      echo "ERROR: live file differs from reviewed baseline: $rel; no changes made"; exit 1;
    }
  else
    [[ "${BEFORE[$rel]}" == "NEW" ]] || { echo "ERROR: expected existing live file $rel; no changes made"; exit 1; }
    EXISTS["$rel"]=0
    LIVE_HASH["$rel"]=MISSING
  fi
done
already=true
for rel in "${FILES[@]}"; do
  if [[ "${LIVE_HASH[$rel]}" != "${AFTER[$rel]}" ]]; then already=false; break; fi
done
if [[ "$already" == true ]]; then echo "SUCCESS: Customer Credit TEST files already installed"; exit 0; fi
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP="$BACKUPS/$STAMP-customer-credit-$(git rev-parse --short=10 HEAD)"
mkdir -m 0700 "$BACKUP"
for rel in "${FILES[@]}"; do
  if [[ "${EXISTS[$rel]}" == 1 ]]; then
    mkdir -p "$BACKUP/$(dirname "$rel")"
    cp -p "$LIVE/$rel" "$BACKUP/$rel"
  fi
done
rollback() {
  echo "ERROR: deployment interrupted — restoring eight-file pre-deploy state"
  for rel in "${FILES[@]}"; do
    if [[ "${EXISTS[$rel]}" == 1 ]]; then cp -p "$BACKUP/$rel" "$LIVE/$rel" || true
    else rm -f "$LIVE/$rel" || true; fi
  done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
  dst="$LIVE/$rel"
  mkdir -p "$(dirname "$dst")"
  tmp="$(mktemp "$dst.deploy.XXXXXXXX")"
  cp "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  php -l "$tmp" >/dev/null
  mv -f "$tmp" "$dst"
  php -l "$dst" >/dev/null
  [[ "$(git hash-object "$dst")" == "${AFTER[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: Installed eight reviewed Customer Credit TEST PHP files"
echo "Backup: $BACKUP"
echo "No SQL migration or LIVE credit activation performed."
echo "TEST pilot remains disabled unless separately enabled and migration is reviewed/applied to TEST DB."
