#!/usr/bin/env bash
# AYOO LIVE: backup-first guarded checkout rollup for Smart Pabili carts and
# scan-any-genuine-merchant QR Ph. NEVER enables real outgoing money or SQL.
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
 "admin/cod.php"
 "admin/shared_trips.php"
 "api/v1/_shared_trip.php"
 "api/v1/_cod_allocation_policy.php"
 "api/v1/browser/_checkout_common.php"
 "api/v1/browser/cart_quote.php"
 "api/v1/pricing/quote.php"
 "api/v1/orders/create.php"
 "api/v1/_pricing.php"
 "api/v1/browser/checkout.php"
 "api/v1/_pabili_order_flow.php"
 "api/v1/_store_organizer_catalog.php"
 "api/v1/_smart_pabili_shopping.php"
 "api/v1/_smart_pabili.php"
 "api/v1/_smart_pabili_v2.php"
 "api/v1/_smart_pabili_v3_orders.php"
 "api/v1/_smart_pabili_v3_proofs.php"
 "api/v1/_store_organizer_dispatch.php"
 "assets/landing.js"
 "index.php"
 "api/v1/_pabili_catalog.php"
 "api/v1/_store_organizer_storefront.php"
 "api/v1/_smart_pabili_qrph.php"
 "api/v1/_smart_pabili_v3_payments.php"
 "api/v1/_smart_pabili_v3.php"
 "admin/smart_pabili_v3.php"
 "assets/pabili-catalog.js"
 "api/v1/orders/purchase.php"
 "api/v1/orders/shopping.php"
 "api/v1/_smart_pabili_rider_cash.php"
)
declare -A EXPECTED_OLD=(
 ["api/v1/orders/shopping.php"]="f484de54f45224010c6e05dea977973c32164834"
 ["admin/cod.php"]="5d2919bc03500565695a995101eb8250c5652010"
 ["admin/shared_trips.php"]="7ed2d05f98431e6a6c7fde8ea96f4e324b9b98ab"
 ["api/v1/_shared_trip.php"]="840e6e19dca3b6062e5f5b599eb6088efd14240e"
 ["api/v1/_cod_allocation_policy.php"]="733d93c712e6d96cb6d20394b03dfe6c5b488077"
 ["api/v1/browser/_checkout_common.php"]="0488c8f6af4d46141baf69facdb65cca9081f3ae"
 ["api/v1/browser/cart_quote.php"]="5c88b473a34f8c11bfef610df9d9425739a51700"
 ["api/v1/pricing/quote.php"]="c728771b2d1c1d3eebb037bf49e161cbd16ebecd"
 ["api/v1/orders/create.php"]="4152a281f50c084627ea59703d78ccc5d6eb3d2b"
 ["api/v1/_pricing.php"]="09511b678dbec7e23abcd4eafe42189bcbae65c9"
 ["api/v1/browser/checkout.php"]="5ae55b4943f00c28eacdce103522a24a378493e0"
 ["api/v1/_pabili_order_flow.php"]="9a9ab3357ca6fc8d944b8023c97771b07eb319ec"
 ["api/v1/_smart_pabili_rider_cash.php"]="0d2cf72dddad095acf686201c82e784ef78d1ac9"
 ["api/v1/_store_organizer_catalog.php"]="d00cbd91613ab80e89c42ac8cf1d62e11c4e12a0"
 ["api/v1/_smart_pabili_shopping.php"]="f7901fe700879f063e2a23433fcc5054b4dc0851"
 ["api/v1/_smart_pabili.php"]="c0390d30777640df36bf5c91018d8ff2009efaba"
 ["api/v1/_smart_pabili_v2.php"]="ceb782ee640322da1ee8f17c3f57b0c0cabdb6f2"
 ["api/v1/_smart_pabili_v3_orders.php"]="ad41b7bcd16d133f49109ff26dc0a54f49efd40b"
 ["api/v1/_smart_pabili_v3_proofs.php"]="89ce8f5fa488f04a79a67ff735ca5ac2017797ba"
 ["api/v1/_store_organizer_dispatch.php"]="910c11ad8833d933056380f717c3bb9bb8cefb48"
 ["assets/landing.js"]="01829ebf4dd07861fae23e598a1937dd8a056f72"
 ["index.php"]="7da7868e46143f77c74961f452cd89df452aa6fc"
 ["api/v1/_pabili_catalog.php"]="654ca25d9baae62133030376f02494a1fc2a7461"
 ["api/v1/_store_organizer_storefront.php"]="bf160d0aed9bab3c23718345fef8a94a437c2b63"
 ["api/v1/_smart_pabili_qrph.php"]="dde6e548e71665d74f85d2806328ac6a82b1438b"
 ["api/v1/_smart_pabili_v3_payments.php"]="2d87fcfbb520ea47160651f28cb6a8120983519f"
 ["api/v1/_smart_pabili_v3.php"]="12c23d421767b0fafea1c54da3b57e4a0f551672"
 ["admin/smart_pabili_v3.php"]="7d330ad32889679e05708aa7ca3415df7033e1e7"
 ["assets/pabili-catalog.js"]="b4aeab07f7b91d6d2ca99682624f286aae96b657"
 ["api/v1/orders/purchase.php"]="bc5e61609edfa8f67a4e2560670aaa89a6a48859"
)
declare -A EXPECTED_NEW=(
 ["api/v1/orders/shopping.php"]="b73adae6b54e4d8bd19eab4dcdbaac9c2d65e2d6"
 ["admin/cod.php"]="8fbfcfecfcda705275363701e513c4ce7cb21a83"
 ["admin/shared_trips.php"]="e6a959466bfede728e0b7cee25311cda371d9ef8"
 ["api/v1/_shared_trip.php"]="494e692b76689e6c5242dae854e1a36385701c70"
 ["api/v1/_cod_allocation_policy.php"]="ffcc4c8333629866b6fb2bfcce0f6f5c6a115029"
 ["api/v1/browser/_checkout_common.php"]="85adefdb377fa10a269818a37f28d065315c4ccd"
 ["api/v1/browser/cart_quote.php"]="527dc39f64e89e82fbd3b2673ab076eebb0d4b30"
 ["api/v1/pricing/quote.php"]="62a38d970c01b1166c957176adaf1dce4c7e6035"
 ["api/v1/orders/create.php"]="16fa3bae1084d5278c0bf3b94cee657ea89da449"
 ["api/v1/_pricing.php"]="a4cd325ed4747ce080d1eb6fb5c097f05e59e561"
 ["api/v1/browser/checkout.php"]="c2ce230420574cbb1c3317456fd1d124afa41b71"
 ["api/v1/_pabili_order_flow.php"]="86f101d27af69ea136d8936536d6795e0983968b"
 ["api/v1/_smart_pabili_rider_cash.php"]="57b7daaf3fdc0a23c13b5eb11245caca0120ba54"
 ["api/v1/_store_organizer_catalog.php"]="718401de3f1061d197fc0deb9a103b08cc568453"
 ["api/v1/_smart_pabili_shopping.php"]="9fde20c3615a03de683d6552e879d15cba5c2831"
 ["api/v1/_smart_pabili.php"]="78cd34bf9396fb7eecea007ac7c0d2a4dc58b6b2"
 ["api/v1/_smart_pabili_v2.php"]="0d703956d6d78ff9dbed5849afe06da6ed1fe7c5"
 ["api/v1/_smart_pabili_v3_orders.php"]="72e0609175773a67359eb7e39b680e442327cd6c"
 ["api/v1/_smart_pabili_v3_proofs.php"]="0a77e358bbf773b57660e3852215f44b4c9d9a05"
 ["api/v1/_store_organizer_dispatch.php"]="4529ee9d25eea956d526e07679ac4e301db2c284"
 ["assets/landing.js"]="eeb140331c9047e415086d2f14d0b4cb5e6f2687"
 ["index.php"]="ef731a9977edde6b4871ecfd1654345abf964428"
 ["api/v1/_pabili_catalog.php"]="5822707cf68c12f9241f67e2709d66f755566ca1"
 ["api/v1/_store_organizer_storefront.php"]="6cec86f42489beb7bc2af2bc482e6191a7ab51a5"
 ["api/v1/_smart_pabili_qrph.php"]="b732d9ea18b8abd923136b95fe97bb0416862495"
 ["api/v1/_smart_pabili_v3_payments.php"]="ade5edb9093deab75ce4043fdce7775c7261bece"
 ["api/v1/_smart_pabili_v3.php"]="30639637b3d54b9e5e255a24e5ddb0e62fc2be1b"
 ["admin/smart_pabili_v3.php"]="551da3fcc3d0a1576bf90da63acb31d726034e70"
 ["assets/pabili-catalog.js"]="22fea4759dd707b5ce8e3df3dc9b1bca80f8e6a1"
 ["api/v1/orders/purchase.php"]="a696eaae8d6995ef150ac87519246a0b22b5a4fb"
)
# Previously reviewed PRE-PR42 blobs that may still exist on Namecheap
# after an unsuccessful automatic cPanel deployment. No wildcards allowed.
declare -A APPROVED_PREVIOUS=(
 # Reviewed older shopping implementation without prepaid-adjustment helper.
 ["api/v1/_smart_pabili_shopping.php"]="c2bf7b072157d8b5cc59ac5259d1e05401790382"
 ["api/v1/_pabili_catalog.php"]="59c23d270902ce911e68429319ae69bd583fd547"
 ["api/v1/_smart_pabili_qrph.php"]="0172952e445dc53421e3b9064738517fdaf61672"
 ["api/v1/_smart_pabili_v3_payments.php"]="3c9d714e831fad800570f3512169da4ca015efe7"
)
# Exact previously deployed checkout release (PR47/49).
declare -A APPROVED_CHECKOUT_RELEASE=(
 # QR parser shipped before mixed merchant/personal payloads were blocked.
 ["api/v1/_smart_pabili_qrph.php"]="82774a3c9f9107154d9ae3509aa633d2a957c266"
 ["api/v1/_smart_pabili_v3_orders.php"]="b9252354fdf3cc9e4961adb894fb44d99c611472"
 ["api/v1/_smart_pabili.php"]="039e31df394a3668d2e38878215b1bc87c08567f"
 ["api/v1/_pabili_catalog.php"]="bec1dfd9ec5bd6f49c04254b313a41ac1a91a6a4"
)
# Reviewed prior release blobs, including the preceding COD diagnostic patch.
declare -A APPROVED_COD_PREVIOUS=(
 ["api/v1/_smart_pabili_shopping.php"]="5d65b976bc5daf889a639d1618e602d4590cbb3b"
 ["api/v1/_smart_pabili.php"]="55d98ddc1c2763c6a9534a1853bd3b4255fb760a"
 ["api/v1/_smart_pabili_v3_orders.php"]="7eea95f6ae2dadc11a2c885cc752cef84894c0e4"
 ["api/v1/_smart_pabili_v3_proofs.php"]="0e2b040dcae806f14d4ad9745cdd545732eef187"
 ["api/v1/_smart_pabili_v3_payments.php"]="aa03999fb7d1bf09f5108350ab8b1bef843b1c3b"
 ["admin/smart_pabili_v3.php"]="60ac9f31b7d018a8fb33ed1a66301698502523a7"
)
declare -A APPROVED_COD_DIAGNOSTICS=(
 ["api/v1/_smart_pabili.php"]="e0fe5b56f555ad00e440b551163d0eb91cc00326"
 ["api/v1/_smart_pabili_v3_orders.php"]="622234769df7346068213aa49fa817fbcee5c155"
 ["admin/smart_pabili_v3.php"]="a2a24d65710a21769eb052ffde8237c2dca8b727"
)
# Reviewed source hashes from the last successfully deployed 9243bb6
# are still accepted as LIVE baselines during the 15b88a3 QR code upgrade.
# No unknown LIVE SHA is permitted by this addition.
declare -A APPROVED_PERSONAL_GCASH_BASELINE=(
 ["api/v1/_smart_pabili_qrph.php"]="f4d4e5cba4e052e02e43f5e03c90313337f4fd57"
 ["api/v1/_smart_pabili_v3_payments.php"]="02f299bde4fc7e1869c008369491aacd41e1b4a8"
 ["api/v1/_smart_pabili_v3.php"]="b26bb24311dc5d38949e9fa4d83c994b1acde8bb"
 ["api/v1/orders/purchase.php"]="f0a5260f6de337bb169dfa513c1731d799964c42"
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
 [[ "$sha" == "${EXPECTED_OLD[$rel]}" || "$sha" == "${EXPECTED_NEW[$rel]}" || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "90ca942d0ade180f13933b91ef7bc420fcca2d10" ) || ( "$rel" == "api/v1/_smart_pabili_v3.php" && "$sha" == "3648f1899159b05e4f62669e2866a9f07d0d94d1" ) || ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && "$sha" == "a7656b0550fbccde991a2da8a4b5867169853392" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "eaebb251401b1266c2cb06846064114a61b08876" ) || ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && "$sha" == "5ccbce09ce9738163fee74afa3284bc7f0816cd0" ) || ( "$rel" == "api/v1/_smart_pabili_v3_orders.php" && "$sha" == "0a7f090d02a25ca3008cb4a33706fcb25ad1fb1d" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "ab88d99f9eeac0dbf69beb18bf90de6cd6207e49" ) || ( "$rel" == "api/v1/orders/purchase.php" && "$sha" == "0469e81c9198e78f9d36ba73351e10c1b5ca5f45" ) || ( "$rel" == "api/v1/_smart_pabili_v3_orders.php" && "$sha" == "743bc58199f8d5577a873de7976a58d620a60c44" ) || ( "$rel" == "api/v1/_smart_pabili_v3.php" && "$sha" == "fdc650929d9fdc6c1d07b4b50df0c757c768e2a2" ) || ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && "$sha" == "3c52b1c7fae22e0192f70ed812d1c026d4de676a" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "d533a81e094c45698b18a494702e2bd7c2c402af" ) || ( "$rel" == "api/v1/orders/purchase.php" && "$sha" == "150b6bd805b7edc404e5c3a97e630b4fec9da6d6" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "411575df21fc683d9c0066687db9d8fe7fc6f9ca" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "ceb6a46c568c480c99565d08015f3b05598b5b5a" ) || ( "$rel" == "api/v1/_smart_pabili_v3_orders.php" && "$sha" == "70449e7a0c3c0a80ea2b9e200530515e5f8e7c60" ) || ( "$rel" == "api/v1/_smart_pabili_rider_cash.php" && "$sha" == "b8b5dcc2044b61a1cf7996086effe737c22dc1c0" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "dd7a627db05035ecd1061bcd80d1abf37eea891a" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "a09434c3b92492997b129963ccc57735930b878e" ) || ( "$rel" == "api/v1/_smart_pabili_rider_cash.php" && "$sha" == "dd7709c1a9ee4fe247513c1b7feb6cd37e51b9ce" ) || ( "$rel" == "api/v1/_smart_pabili_v3_orders.php" && "$sha" == "9e9f2908372f87a9130ca67fca28c491142f1d57" ) || ( "$rel" == "api/v1/orders/purchase.php" && "$sha" == "86e82694537899b0ab91733e369f2c1236a82cb7" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "d27b9765cc043461b39c37a0947d0b87d2f7eac2" ) || ( "$rel" == "api/v1/_pricing.php" && "$sha" == "52c79917421af9791b231e92b2918fe3c842d57e" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "5c84920b79683c25a211aefea129e672324a6e70" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "08ca4761eaa65e3bad1766f035ad1edfa7bd136d" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "19a2a497d61dd66aa1595924e8ec35bba23dfce4" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "f0c30f91577dd34146888b1b5db139a43c2662e0" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "d42916671e96f425dda14a420539a72ab607c33a" ) || ( "$rel" == "api/v1/_pricing.php" && "$sha" == "e8abd5338c1c1c69ceb827616ab122e1d9854dc4" ) || ( "$rel" == "api/v1/_smart_pabili.php" && "$sha" == "8d144b414635bc750485c7322ac4565cb7c9fff3" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "8c13d373d421e7eb0403f18e8eedaa254517946f" ) || ( "$rel" == "api/v1/_pricing.php" && "$sha" == "59baf5d1706fb256862e0e00c699251314f5c629" ) || ( "$rel" == "api/v1/_smart_pabili.php" && "$sha" == "04fbd9ee7efacd8d71ec38694279dcf6e57e9dc3" ) || ( "$rel" == "api/v1/orders/create.php" && "$sha" == "7c769919ddd198efb496752d3bb8e74c7c488d40" ) || ( "$rel" == "api/v1/browser/checkout.php" && "$sha" == "5998f56dbccaeb4622b11a526f606ae93242ac02" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "6da7141b0b98f76f12f1750809fd1d941a81ce3d" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "0eba588735b96641f6f20cdffc203511b4c89c79" ) || "$sha" == "${APPROVED_PREVIOUS[$rel]:-}" || "$sha" == "${APPROVED_CHECKOUT_RELEASE[$rel]:-}" || "$sha" == "${APPROVED_COD_PREVIOUS[$rel]:-}" || "$sha" == "${APPROVED_COD_DIAGNOSTICS[$rel]:-}" || "$sha" == "${APPROVED_PERSONAL_GCASH_BASELINE[$rel]:-}" || ( "$rel" == "api/v1/_smart_pabili_v3.php" && "$sha" == "8e8fa6273ea316ac21c509140ecd12b396718236" ) || ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && "$sha" == "30bf2c73645a8f1493046e8c7ce8f3f92124aeb5" ) || ( "$rel" == "api/v1/orders/purchase.php" && "$sha" == "0a989e47fa05f26f2e350c8a19e2f33fa7290ea7" ) || ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && "$sha" == "14460a9db608544725739d589531e8b8dad3e739" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "78f49b96dd77cbc5d9b6685e09e44ce2eac91ed9" ) || ( "$rel" == "api/v1/orders/purchase.php" && "$sha" == "507cbf9b2f03f2bc82edaf56e0761302d8e7cf69" ) || ( "$rel" == "api/v1/_pricing.php" && "$sha" == "9e586ce8f08028e5c1bc069731a40745368f2aed" ) || ( "$rel" == "api/v1/browser/checkout.php" && "$sha" == "683a7835103117474a6c8dfe3f86fb94318c2ae7" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "90849725410058d2533d0781451dd99123cf5cd1" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "0ec36c8bc32fe0cbf75e81cb40dad8d125e1d53b" ) || ( "$rel" == "assets/landing.js" && "$sha" == "183d4c9c96374764bda219dd2ff983ec4bce450e" ) || ( "$rel" == "api/v1/browser/checkout.php" && "$sha" == "83cfb0237c8dab62144c1561d23aa800261b5b8f" ) || ( "$rel" == "index.php" && "$sha" == "aef2364a2f00f818b5779c5a1d8b485547f4a697" ) || ( "$rel" == "assets/landing.js" && "$sha" == "ce1e39066ad95269a2c69916ad4b0690ff04c444" ) || ( "$rel" == "index.php" && "$sha" == "e466458a4d0c1ff8a1c6daf549ba2bd4b5e3583f" ) || ( "$rel" == "api/v1/_store_organizer_dispatch.php" && "$sha" == "994bf9e086898db450483200ffb5eecee8554c82" ) || ( "$rel" == "admin/smart_pabili_v3.php" && "$sha" == "a184a97ecf74fdaf5a4e8ae2c18daa4a37b8e752" ) || ( "$rel" == "api/v1/_pabili_catalog.php" && "$sha" == "80766fcfe7ce800a33eddef49ca7dfe9c24b9390" ) || ( "$rel" == "api/v1/_store_organizer_dispatch.php" && "$sha" == "490b407499f996e0b7db9c860dd487db1a7d3632" ) || ( "$rel" == "api/v1/_pabili_catalog.php" && "$sha" == "ec5a9308ee5fb4f117125c1674cd16a7477f7ec7" ) || ( "$rel" == "api/v1/_store_organizer_storefront.php" && "$sha" == "9b6235e8ad6ba91dc6b977c357675767317f4c9a" ) || ( "$rel" == "api/v1/_pabili_catalog.php" && "$sha" == "d2769dd4a9a01a9a1051de3ee55d772b5ffe560a" ) || ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && "$sha" == "e5b54415609faf327232035501392294eb8fd9c2" ) ]] || {
  # Previously deployed Rider InstaPay and COD checkout versions.
  [[ ( "$rel" == "api/v1/_smart_pabili.php" && "$sha" == "bdc183ce191f08d177c838653d5a65953901a481" ) ||
     ( "$rel" == "api/v1/_smart_pabili_v3_payments.php" && ( "$sha" == "2a1f7610cf1f31e65a749b7be195b013d1bdbbbf" || "$sha" == "528bc95500327c6d7fb0edcc4acd7cc8a89367df" || "$sha" == "18ee7da47d3efedef425cb9bfea81f7ec9a24cd2" ) ) ||
     ( "$rel" == "api/v1/orders/purchase.php" && ( "$sha" == "96dfde09dea0f1af466eb8b6f303e0f0cf93f996" || "$sha" == "e0135f698a71517c7bf230f94b2a17b43b700736" ) ) ||
     ( "$rel" == "api/v1/_smart_pabili_v3_orders.php" && ( "$sha" == "19d4ba0f1a4701db43c1276ae6bb6b6a0606ed50" || "$sha" == "4a6b5abb61fdd52f4f5d725608b445df7cb91840" ) ) ]] || {
    echo "ERROR: unknown production version for $rel ($sha); nothing changed"; exit 1;
  }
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
 echo "ERROR: partial update failed. Restoring original files."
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
echo "SUCCESS: Customer checkout and rider-cash source files deployed."
echo "Outgoing provider/payment kill switches unchanged."
echo "No database, COD, wallet, orders or payments changed."
echo "Backup: $BACKUP"
