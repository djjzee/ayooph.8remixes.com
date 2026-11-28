#!/usr/bin/env bash
# AYOO LIVE: vehicle-aware rider registration and dispatch, backup first.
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
declare -a FILES=(
 "api/v1/rider/auth/register.php"
 "admin/rider_verification.php"
 "api/v1/_smart_dispatch.php"
 "api/v1/_rider_jobs_board.php"
 "admin/_settings_panel.php"
 "admin/actions.php"
 "admin/rider_edit.php"
 "api/v1/rider/orders/accept.php"
 "api/v1/rider/pabili/accept.php"
 "api/v1/rider/pharmacy/accept.php"
 "api/v1/rider/orders/available.php"
 "api/v1/rider/pabili/available.php"
 "api/v1/rider/pharmacy/available.php"
 "api/v1/_free_routing.php"
)
declare -A EXPECTED_OLD=(
 ["api/v1/rider/auth/register.php"]="4ee83bba4b083dd8587a713f1385b15e353f2b38"
 ["admin/rider_verification.php"]="6f68395544a63061a5094df2672eb5f34cc2e841"
 ["api/v1/_smart_dispatch.php"]="63f6472a61eff4fcf73e8011cacbea25c2ba45bf"
 ["api/v1/_rider_jobs_board.php"]="0c1c7d06672da6b26290e2a543d07835b7bfde5f"
 ["admin/_settings_panel.php"]="c7e36b059ecc2129a9e1f864d76b0be121498166"
 ["admin/actions.php"]="821851104ce693b814814e384e44db2e86695054"
 ["admin/rider_edit.php"]="40f6fb3e2a1560e0c73f2f62513df635e9d22b98"
 ["api/v1/rider/orders/accept.php"]="9f11d27bda857aa80ea67592b304d683c61a066b"
 ["api/v1/rider/pabili/accept.php"]="bc22d0a8423b0bc0d09e8d720a14a654f8c68483"
 ["api/v1/rider/pharmacy/accept.php"]="a3d1187c6148ce761d500d8d04004c9e963d0e10"
 ["api/v1/rider/orders/available.php"]="86d2a8d5b4fc7f4eaf1e5440e8828aa3f80cae23"
 ["api/v1/rider/pabili/available.php"]="c14c05d261e69e6d39ac14ce859b59dac4bd6277"
 ["api/v1/rider/pharmacy/available.php"]="e7431d7c8520363643af02a6ab06191337e69764"
 ["api/v1/_free_routing.php"]="38977872e630ee8d42a4077abcdbdc221dac3c3f"
)
declare -A EXPECTED_NEW=(
 ["api/v1/rider/auth/register.php"]="b3def6a83644d9107494152c2b37500acdb4bef1"
 ["admin/rider_verification.php"]="4c0ce0d36df8fc3576a4b6b230c1cd118af855fa"
 ["api/v1/_smart_dispatch.php"]="ce93fb3af08391bd86fe04b3edfc86b20f650726"
 ["api/v1/_rider_jobs_board.php"]="49a67eb3f0314087e26f92f12c51e04a9a12da92"
 ["admin/_settings_panel.php"]="17c544cc2c4b5b64fdb85501edde0ddc36722bd5"
 ["admin/actions.php"]="ca52cd9468fb111025b83acb2b8f2dae41851027"
 ["admin/rider_edit.php"]="1432d5770c966fab607e31b8a8e4430d0bcaf50e"
 ["api/v1/rider/orders/accept.php"]="9cb3e2d7f9dbb7ea4d320ff382ef02a0429707fe"
 ["api/v1/rider/pabili/accept.php"]="2a4006fb4b38082c55e61557eecaac7f90ed46c8"
 ["api/v1/rider/pharmacy/accept.php"]="bec58a0c47b07976bfa83b2acd2c885a1acf71e7"
 ["api/v1/rider/orders/available.php"]="3968496f2a0cb0f232876d00e01d2f0a9d63c57f"
 ["api/v1/rider/pabili/available.php"]="beb0b7ab4d9101c138003391da8ef7001e10fb3f"
 ["api/v1/rider/pharmacy/available.php"]="d2e5cdeecf8809a02fa61d47c46114a12b0671a9"
 ["api/v1/_free_routing.php"]="bc27edae37a64b9bfd566a49cf24852ca9831da0"
)
# Reviewed earlier live version: differs only in legacy Phase 2 tip display.
# Preserve current main behavior, including the existing tip calculation.
all_current=true
# Fail closed before touching ANY live file, including on unexpected hotfixes.
for rel in "${FILES[@]}"; do
 src="$ROOT/$rel"
 dst="$LIVE/$rel"
 [[ -f "$src" && ! -L "$src" && -f "$dst" && ! -L "$dst" ]] || { echo "ERROR: missing or unsafe file: $rel"; exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: source not reviewed: $rel"; exit 1; }
 if [[ "$rel" == *.php ]]; then php -l "$src" >/dev/null; fi
 sha="$(git hash-object "$dst")"
 [[ "$sha" == "${EXPECTED_OLD[$rel]}" || "$sha" == "${EXPECTED_NEW[$rel]}" || ( "$rel" == "admin/_settings_panel.php" && "$sha" == "38e1c6f1294dd40e4b8067f61cd7d6c863ba810c" ) || ( "$rel" == "admin/actions.php" && "$sha" == "5648a11b0c4ef45295b578c02d8440105ed27d43" ) || ( "$rel" == "api/v1/_smart_dispatch.php" && "$sha" == "2b507c89aff5d727474b49b4ecc751f05817d872" ) || ( "$rel" == "api/v1/_rider_jobs_board.php" && "$sha" == "46723fad1bfd2e133ec41f04f6b04c479bb4e753" ) || ( "$rel" == "api/v1/_smart_dispatch.php" && "$sha" == "dbcf77d757fe0d73fcedb35badd077a73439456a" ) || ( "$rel" == "api/v1/_rider_jobs_board.php" && "$sha" == "17ad70b220d53888565656baae24edf0a462a811" ) || ( "$rel" == "api/v1/_smart_dispatch.php" && "$sha" == "f4f7809722265c6bf10683c8b30504cac982f861" ) || ( "$rel" == "api/v1/_rider_jobs_board.php" && "$sha" == "192b5279215d38cda184a4be69554da5e37bc451" ) || ( "$rel" == "api/v1/_rider_jobs_board.php" && "$sha" == "eb0fdee9d9b962caba994b996c5ccfab2a0e6cbe" ) || ( "$rel" == "api/v1/_free_routing.php" && "$sha" == "d74492c20f9165b3a55520e602a60a14ef58c1d3" ) || ( "$rel" == "api/v1/rider/auth/register.php" && "$sha" == "d7a46989bac92e3048c4083c2832875aaa1cafd8" ) || ( "$rel" == "admin/rider_verification.php" && "$sha" == "f39e91deaf5a0d6bfbd31693519f567f2dc6986c" ) || ( "$rel" == "admin/rider_edit.php" && "$sha" == "7dca3b67eb991fc07a0f5e34adfdb8f60305ade7" ) || ( "$rel" == "api/v1/rider/orders/available.php" && "$sha" == "d45fce5039b43bcd2eaf1574d572b069ff51b5a9" ) ]] || {
  echo "ERROR: unknown production version for $rel ($sha); nothing changed"; exit 1;
 }
 [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: Bicycle registration and dispatch patch already installed";exit 0;fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup directory"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/bicycle-riders-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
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
echo "SUCCESS: Bicycle registration and dispatch source files deployed."
echo "Outgoing provider/payment kill switches unchanged."
echo "No database, COD, wallet, orders or payments changed."
echo "Backup: $BACKUP"
