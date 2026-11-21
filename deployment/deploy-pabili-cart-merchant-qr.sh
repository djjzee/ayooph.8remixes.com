#!/usr/bin/env bash
# AYOO LIVE: safe 7-file patch for shopping-list availability and strict
# merchant QR acceptance. Does NOT enable checkout, live QR outgoing, or SQL.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" != "$LIVE" && "$ROOT" != "$LIVE/"* ]] || { echo "ERROR: run from Git repo, not live webroot"; exit 1; }
for dir in "$LIVE/api/v1" "$LIVE/admin" "$LIVE/assets"; do
 [[ -d "$dir" && ! -L "$dir" ]] || { echo "ERROR: live directory unsafe: $dir"; exit 1; }
done
command -v php >/dev/null
command -v git >/dev/null
# These backend modules are required by the reviewed V3 code but are NOT
# touched by this patch. Fail before copying any file if an older cPanel
# deployment never installed the dependency.
declare -a REQUIRED_LIVE=(
 "api/v1/_smart_pabili_prepaid_adjustment.php"
 "api/v1/_smart_pabili_rider_cash.php"
 "api/v1/_smart_pabili_v3_orders.php"
 "api/v1/_smart_pabili_v3_proofs.php"
)
for rel in "${REQUIRED_LIVE[@]}"; do
 dep="$LIVE/$rel"
 [[ -f "$dep" && ! -L "$dep" ]] || {
   echo "ERROR: required LIVE dependency missing: $rel; no files changed"; exit 1;
 }
 php -l "$dep" >/dev/null || {
   echo "ERROR: LIVE dependency syntax invalid: $rel; no files changed"; exit 1;
 }
done
declare -a FILES=(
 "api/v1/_pabili_catalog.php"
 "api/v1/_store_organizer_storefront.php"
 "api/v1/_smart_pabili_qrph.php"
 "api/v1/_smart_pabili_v3_payments.php"
 "api/v1/_smart_pabili_v3.php"
 "admin/smart_pabili_v3.php"
 "assets/pabili-catalog.js"
)
declare -A EXPECTED_OLD=(
 ["api/v1/_pabili_catalog.php"]="59c23d270902ce911e68429319ae69bd583fd547"
 ["api/v1/_store_organizer_storefront.php"]="bf160d0aed9bab3c23718345fef8a94a437c2b63"
 ["api/v1/_smart_pabili_qrph.php"]="0172952e445dc53421e3b9064738517fdaf61672"
 ["api/v1/_smart_pabili_v3_payments.php"]="3c9d714e831fad800570f3512169da4ca015efe7"
 ["api/v1/_smart_pabili_v3.php"]="12c23d421767b0fafea1c54da3b57e4a0f551672"
 ["admin/smart_pabili_v3.php"]="7d330ad32889679e05708aa7ca3415df7033e1e7"
 ["assets/pabili-catalog.js"]="b4aeab07f7b91d6d2ca99682624f286aae96b657"
)
declare -A EXPECTED_NEW=(
 ["api/v1/_pabili_catalog.php"]="654ca25d9baae62133030376f02494a1fc2a7461"
 ["api/v1/_store_organizer_storefront.php"]="9b6235e8ad6ba91dc6b977c357675767317f4c9a"
 ["api/v1/_smart_pabili_qrph.php"]="dde6e548e71665d74f85d2806328ac6a82b1438b"
 ["api/v1/_smart_pabili_v3_payments.php"]="2d87fcfbb520ea47160651f28cb6a8120983519f"
 ["api/v1/_smart_pabili_v3.php"]="fdc650929d9fdc6c1d07b4b50df0c757c768e2a2"
 ["admin/smart_pabili_v3.php"]="60ac9f31b7d018a8fb33ed1a66301698502523a7"
 ["assets/pabili-catalog.js"]="22fea4759dd707b5ce8e3df3dc9b1bca80f8e6a1"
)
all_current=true
# Fail closed before touching ANY live file, including on unexpected hotfixes.
for rel in "${FILES[@]}"; do
 src="$ROOT/$rel"
 dst="$LIVE/$rel"
 [[ -f "$src" && ! -L "$src" && -f "$dst" && ! -L "$dst" ]] || { echo "ERROR: missing or unsafe file: $rel"; exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: source not reviewed: $rel"; exit 1; }
 if [[ "$rel" == *.php ]]; then php -l "$src" >/dev/null; fi
 sha="$(git hash-object "$dst")"
 [[ "$sha" == "${EXPECTED_OLD[$rel]}" || "$sha" == "${EXPECTED_NEW[$rel]}" ]] || {
  echo "ERROR: unknown production version for $rel ($sha); nothing changed"; exit 1;
 }
 [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: AYOO Pabili cart and merchant QR safety patch already installed";exit 0;fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup directory"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/pabili-cart-merchant-qr-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
# Full backups happen before staging any new code.
for rel in "${FILES[@]}"; do
 mkdir -p "$BACKUP/$(dirname "$rel")"
 cp -p "$LIVE/$rel" "$BACKUP/$rel"
done
rollback() {
 echo "ERROR: partial update failed. Restoring all seven original files."
 for rel in "${FILES[@]}"; do cp -p "$BACKUP/$rel" "$LIVE/$rel" || true; done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
 dst="$LIVE/$rel"
 tmp="$(mktemp "$dst.deploy.XXXXXXXX")"
 cp "$ROOT/$rel" "$tmp"
 chmod 0644 "$tmp"
 if [[ "$rel" == *.php ]]; then php -l "$tmp" >/dev/null; fi
 [[ "$(git hash-object "$tmp")" == "${EXPECTED_NEW[$rel]}" ]]
 mv -f "$tmp" "$dst"
 [[ "$(git hash-object "$dst")" == "${EXPECTED_NEW[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: catalog cart selection separated from merchant QR funding, and QR recipients restricted to business merchants."
echo "LIVE checkout/provider/payment kill switches unchanged."
echo "No database, COD, wallet, orders or payments changed."
echo "Backup: $BACKUP"
