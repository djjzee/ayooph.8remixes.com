#!/usr/bin/env bash
# AYOO Smart Pabili COD net settlement — reviewed, scoped, backup-first deployment.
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
  "api/v1/_smart_pabili_qrph.php"
  "api/v1/_smart_pabili_v3.php"
  "api/v1/_smart_pabili_v2.php"
  "api/v1/_smart_pabili_v3_payments.php"
  "api/v1/_smart_pabili_v3_orders.php"
  "api/v1/_smart_pabili_v3_proofs.php"
  "api/v1/orders/purchase.php"
  "api/v1/rider/finance/index.php"
  "api/v1/rider/finance/_cash_retained_view.php"
  "admin/smart_pabili_v3.php"
  "api/v1/_cod_allocation_policy.php"
  "api/v1/rider/orders/status.php"
  "api/v1/_smart_pabili_cod_readiness.php"
  "admin/actions.php"
)
declare -A EXPECTED_OLD=(
  ["api/v1/_smart_pabili_qrph.php"]="NEW"
  ["api/v1/_smart_pabili_rider_cash.php"]="NEW"
  ["api/v1/_smart_pabili_v3.php"]="f5263502638e562ec29d29a62191ec337fe0e4e7"
  ["api/v1/_smart_pabili_v2.php"]="bdd65f4fd4ccbba90c0404ed3ff4bb2622107c8a"
  ["api/v1/_smart_pabili_v3_payments.php"]="ffea36b8c18761dfa6a9c50cdef861cb976d419c"
  ["api/v1/_smart_pabili_v3_orders.php"]="d5921893c586fb0182e0fe0c2d4b5af58cde32c1"
  ["api/v1/_smart_pabili_v3_proofs.php"]="a41ec294ef054878ccae889b58bbe2f1efdbe002"
  ["api/v1/orders/purchase.php"]="b7d5e58abc311cf4960260d70c9f56fa55d775d0"
  ["api/v1/rider/finance/index.php"]="8c6565b4e9ebc6391b7c577a583ef6a1a0652865"
  ["api/v1/rider/finance/_cash_retained_view.php"]="NEW"
  ["admin/smart_pabili_v3.php"]="f3576601f9058f7c36d87884ca2e2b8069942cfb"
  ["api/v1/_cod_allocation_policy.php"]="3462dcbf6cdbe1c6adc9a04c2f68373723d9e24d"
  ["api/v1/rider/orders/status.php"]="200dbee48c1e7653ed9ade09735d6e0a5e9a8ade"
  ["api/v1/_smart_pabili_cod_readiness.php"]="eff3ff8ca0e70500c95f44c81d53b5e57e58dd69"
  ["admin/actions.php"]="18b735a27a5b9a156ed4e3104cefab394f37f531"
)
declare -A EXPECTED_NEW=(
  ["api/v1/_smart_pabili_qrph.php"]="0172952e445dc53421e3b9064738517fdaf61672"
  ["api/v1/_smart_pabili_rider_cash.php"]="0d2cf72dddad095acf686201c82e784ef78d1ac9"
  ["api/v1/_smart_pabili_v3.php"]="12c23d421767b0fafea1c54da3b57e4a0f551672"
  ["api/v1/_smart_pabili_v2.php"]="ceb782ee640322da1ee8f17c3f57b0c0cabdb6f2"
  ["api/v1/_smart_pabili_v3_payments.php"]="3c9d714e831fad800570f3512169da4ca015efe7"
  ["api/v1/_smart_pabili_v3_orders.php"]="ad41b7bcd16d133f49109ff26dc0a54f49efd40b"
  ["api/v1/_smart_pabili_v3_proofs.php"]="89ce8f5fa488f04a79a67ff735ca5ac2017797ba"
  ["api/v1/orders/purchase.php"]="bc5e61609edfa8f67a4e2560670aaa89a6a48859"
  ["api/v1/rider/finance/index.php"]="bfaf04765dcd5d7f788fb917a55947f3789f1199"
  ["api/v1/rider/finance/_cash_retained_view.php"]="cde48f4a0af8b80ec1a93184562159af2e0f2600"
  ["admin/smart_pabili_v3.php"]="7d330ad32889679e05708aa7ca3415df7033e1e7"
  ["api/v1/_cod_allocation_policy.php"]="733d93c712e6d96cb6d20394b03dfe6c5b488077"
  ["api/v1/rider/orders/status.php"]="9ceb4198cdff8bb0f8afdf1127c38d0dd4d6c1ab"
  ["api/v1/_smart_pabili_cod_readiness.php"]="95bcf602ee413915f8dbb14c77a51665b1ecd649"
  ["admin/actions.php"]="821851104ce693b814814e384e44db2e86695054"
)
# Only reviewed live file hashes are accepted before ANY deployment.
# All historically reviewed live blobs are retained for each file.
# A Bash associative array with duplicate keys silently overwrote earlier
# approved hashes (including rider/orders/status.php SHA 897b4b...).
# Keep an exact whole-token whitelist; do not relax source SHA verification.
declare -A PREVIOUS_REVIEWED=(
  ["api/v1/_smart_pabili_v3_payments.php"]="28af21565d53dbe5a2b48545e6aadb9a219f84d5 0a4adff602cf7b1b4a9e4de21f2c627285a4c42b"
  ["api/v1/_smart_pabili_v3_proofs.php"]="7d59364c9aa7028ef0945f6a057ba75446b5ac4a 630ef63b7e5ebe2a5931ed560966542c0cad5460 2dbb3d887e1544ca82f6fc8e22f5ded9560abea5"
  ["api/v1/rider/orders/status.php"]="897b4b93931017ad5b3cf0e1eb00593b4b4f42fb 200dbee48c1e7653ed9ade09735d6e0a5e9a8ade"
  ["api/v1/rider/finance/index.php"]="3568dce63f6a7a8108956b0d0eca8e20dd56b5c8"
  ["api/v1/_smart_pabili_v3_orders.php"]="95d1bbf0a0eb0b3c086c761581f44997e368c93a"
  ["api/v1/_smart_pabili_v3.php"]="8283179cc2057dbe78724dc848eb04065d28d7e1 556e8b7794d515d5f9c8b7c45df1d0fd7faf2ebe"
  ["api/v1/orders/purchase.php"]="9705fb48537b802b6a3a1c83d8290e65f52e1d29"
  ["api/v1/_smart_pabili_rider_cash.php"]="559d32834cb68809dfeb6695199fa4ffb5cb5473"
  ["admin/smart_pabili_v3.php"]="e1e0c888f5117bb7cdbeed11ff42d7ca0fcdfe14"
  ["api/v1/_cod_allocation_policy.php"]="3462dcbf6cdbe1c6adc9a04c2f68373723d9e24d"
  ["api/v1/_smart_pabili_cod_readiness.php"]="7810f229edcf9150c2f2f29eaa0aac60d52cc441"
  ["admin/actions.php"]="79d2a13fc23c4c2bfd73198f8061d0054451f6f9"
)
declare -A LEGACY_REVIEWED=(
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
    [[ "${LIVE_HASH[$rel]}" == "${EXPECTED_OLD[$rel]}" || "${LIVE_HASH[$rel]}" == "${EXPECTED_NEW[$rel]}" || ( -n "${PREVIOUS_REVIEWED[$rel]:-}" && " ${PREVIOUS_REVIEWED[$rel]} " == *" ${LIVE_HASH[$rel]} "* ) || ( -n "${LEGACY_REVIEWED[$rel]:-}" && "${LIVE_HASH[$rel]}" == "${LEGACY_REVIEWED[$rel]}" ) ]] || {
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
echo "Existing Cash Advance ledger is reused; no additional SQL migration."
echo "No SQL automatically executed; no refunds, payouts, wallets, COD balances or order records modified."
