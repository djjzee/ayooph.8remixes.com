#!/usr/bin/env bash
# AYOO Smart Pabili Rider Cash Advance — reviewed, scoped, backup-first deployment.
# Does not execute SQL or change .env, existing financial rows, wallet balances or COD data.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: source checkout cannot be live webroot"; exit 1; }
[[ -d "$LIVE/api/v1" && -d "$SOURCE/api/v1" ]] || { echo "ERROR: unexpected AYOO webroot"; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
FILES=(
  "api/v1/_smart_pabili_rider_cash.php"
  "api/v1/_smart_pabili_v3.php"
  "api/v1/_smart_pabili_v2.php"
  "api/v1/_smart_pabili_v3_payments.php"
  "api/v1/_smart_pabili_v3_orders.php"
  "api/v1/_smart_pabili_v3_proofs.php"
  "api/v1/orders/purchase.php"
  "api/v1/rider/finance/index.php"
  "admin/smart_pabili_v3.php"
)
declare -A EXPECTED_OLD=(
  ["api/v1/_smart_pabili_rider_cash.php"]="NEW"
  ["api/v1/_smart_pabili_v3.php"]="f5263502638e562ec29d29a62191ec337fe0e4e7"
  ["api/v1/_smart_pabili_v2.php"]="bdd65f4fd4ccbba90c0404ed3ff4bb2622107c8a"
  ["api/v1/_smart_pabili_v3_payments.php"]="ffea36b8c18761dfa6a9c50cdef861cb976d419c"
  ["api/v1/_smart_pabili_v3_orders.php"]="d5921893c586fb0182e0fe0c2d4b5af58cde32c1"
  ["api/v1/_smart_pabili_v3_proofs.php"]="a41ec294ef054878ccae889b58bbe2f1efdbe002"
  ["api/v1/orders/purchase.php"]="b7d5e58abc311cf4960260d70c9f56fa55d775d0"
  ["api/v1/rider/finance/index.php"]="8c6565b4e9ebc6391b7c577a583ef6a1a0652865"
  ["admin/smart_pabili_v3.php"]="f3576601f9058f7c36d87884ca2e2b8069942cfb"
)
declare -A EXPECTED_NEW=(
  ["api/v1/_smart_pabili_rider_cash.php"]="559d32834cb68809dfeb6695199fa4ffb5cb5473"
  ["api/v1/_smart_pabili_v3.php"]="556e8b7794d515d5f9c8b7c45df1d0fd7faf2ebe"
  ["api/v1/_smart_pabili_v2.php"]="ceb782ee640322da1ee8f17c3f57b0c0cabdb6f2"
  ["api/v1/_smart_pabili_v3_payments.php"]="47361f3540b7d33e1f218a8c30247d767c93bf9c"
  ["api/v1/_smart_pabili_v3_orders.php"]="95d1bbf0a0eb0b3c086c761581f44997e368c93a"
  ["api/v1/_smart_pabili_v3_proofs.php"]="b1c2b30debeab1ec647a64ff06f1e0cb39d01aba"
  ["api/v1/orders/purchase.php"]="9705fb48537b802b6a3a1c83d8290e65f52e1d29"
  ["api/v1/rider/finance/index.php"]="3568dce63f6a7a8108956b0d0eca8e20dd56b5c8"
  ["admin/smart_pabili_v3.php"]="e1e0c888f5117bb7cdbeed11ff42d7ca0fcdfe14"
)
# Allow the immediately preceding Cash Advance release as a safe upgrade.
# A fresh installation (NEW) and the original pre-feature baseline remain allowed.
declare -A PREVIOUS_REVIEWED=(
  ["api/v1/_smart_pabili_rider_cash.php"]="16e60b24911812443e955edb4d04888044fccfb9"
)
declare -A EXISTS=()
declare -A LIVE_HASH=()
all_current=true
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"; dst="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: unsafe source/destination $rel"; exit 1; }
  php -l "$src" >/dev/null
  [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: source file changed since review: $rel"; exit 1; }
  if [[ -e "$dst" ]]; then
    [[ -f "$dst" ]] || { echo "ERROR: unexpected live destination type: $rel"; exit 1; }
    EXISTS["$rel"]=1
    LIVE_HASH["$rel"]="$(git hash-object "$dst")"
    [[ "${LIVE_HASH[$rel]}" == "${EXPECTED_OLD[$rel]}" || "${LIVE_HASH[$rel]}" == "${EXPECTED_NEW[$rel]}" || ( -n "${PREVIOUS_REVIEWED[$rel]:-}" && "${LIVE_HASH[$rel]}" == "${PREVIOUS_REVIEWED[$rel]}" ) ]] || {
      echo "ERROR: live $rel differs from approved baseline; no files deployed. Live SHA: ${LIVE_HASH[$rel]}"; exit 1;
    }
  else
    [[ "${EXPECTED_OLD[$rel]}" == "NEW" ]] || { echo "ERROR: missing expected live file $rel"; exit 1; }
    EXISTS["$rel"]=0; LIVE_HASH["$rel"]=MISSING
  fi
  [[ "${LIVE_HASH[$rel]}" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: reviewed Cash Advance code already deployed"; exit 0; fi
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/rider-cash-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}"; do
  if [[ "${EXISTS[$rel]}" == 1 ]]; then
    mkdir -p "$BACKUP/$(dirname "$rel")"
    cp -p "$LIVE/$rel" "$BACKUP/$rel"
  fi
done
rollback() {
  echo "ERROR: Rider Cash deployment interrupted; restoring previous live files"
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
  [[ "$(git hash-object "$dst")" == "${EXPECTED_NEW[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: deployed reviewed rider cash advance PHP files with verified hashes"
echo "BACKUP: $BACKUP"
echo "NEXT: Finance admin opens smart_pabili_v3.php and clicks Install Cash Advance Ledger once"
echo "No SQL automatically executed; no refunds, payouts, wallets, COD balances or order records modified."
