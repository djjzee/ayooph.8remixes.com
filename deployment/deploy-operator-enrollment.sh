#!/usr/bin/env bash
# Add operator enrollment pages, no SQL or money movement during deployment.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" != "$LIVE" && "$ROOT" != "$LIVE/"* ]] || { echo "ERROR: run from Git repository"; exit 1; }
declare -a FILES=(
 "api/v1/_operator_transfer.php"
 "admin/operator_transfer.php"
 "api/v1/_operators.php"
 "api/v1/rider/auth/operator_code.php"
 "partners/operator.php"
 "admin/operators.php"
 "partners/index.php"
)
declare -A EXPECTED_NEW=(
 ["api/v1/_operator_transfer.php"]="cdbcd246257f99f4f4f7202e9e299b96b1eae235"
 ["admin/operator_transfer.php"]="8276b4dd287eb6f0f183976d7ef3edebd9158b55"
 ["api/v1/_operators.php"]="606b1c8a6ef7b243df6ebbdd2ec12151faa391be"
 ["api/v1/rider/auth/operator_code.php"]="4971a9937545d20dbe37ad0b254918d045588318"
 ["partners/operator.php"]="9b4b8a7a90c942213e6bbee83c8ac5c38e5e4ebd"
 ["admin/operators.php"]="aee83d24579ac732b441e6aadb07a416a2a8f9cf"
 ["partners/index.php"]="6942dede86759a65e76e0349258bb4bb3d1acb05"
)
all_current=true
for rel in "${FILES[@]}"; do
 src="$ROOT/$rel";dst="$LIVE/$rel"
 [[ -f "$src" && ! -L "$src" && -d "$(dirname "$dst")" && ! -L "$(dirname "$dst")" && ! -L "$dst" ]] || { echo "ERROR: unsafe file $rel";exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: unreviewed source $rel";exit 1; }
 php -l "$src" >/dev/null
 if [[ -e "$dst" ]]; then
  [[ -f "$dst" ]] || exit 1
  sha="$(git hash-object "$dst")"
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" || ( "$rel" == "admin/operators.php" && "$sha" == "c622c9afd9c17c8d5bb4807b6630e243184b6902" ) || ( "$rel" == "admin/operators.php" && "$sha" == "2c638fbf432337cc727c5635059d31403e194fac" ) || ( "$rel" == "api/v1/_operators.php" && "$sha" == "84fbbe2eb9ad2d93f52cce13c86a88d3b4c00ec0" ) || ( "$rel" == "partners/operator.php" && "$sha" == "afa12b8c99a6d687183db10e07b001bab742ad92" ) || ( "$rel" == "api/v1/_operators.php" && "$sha" == "ba094fc74ca9e4950e6933912e880a95dee48d0b" ) || ( "$rel" == "admin/operators.php" && ( "$sha" == "9c88ee7f6e29dbf06bbe211aec2b43506a8c29ff" || "$sha" == "27f878e15bcbaaa0d3efb9ae07fd57e9e85077ff" ) ) || ( "$rel" == "admin/operators.php" && "$sha" == "5c4163d44c87ddad0735c972aab1a4339e383c67" ) || ( "$rel" == "partners/operator.php" && "$sha" == "75ab8dc329c7a30e19b6039d3faf989cff0e4d2b" ) || ( "$rel" == "admin/operators.php" && "$sha" == "efa533ad6d8df43b086c663aea60ac71040cbc64" ) || ( "$rel" == "partners/index.php" && ( "$sha" == "d6e6ab9cded2bf69fd5ba8210095534335dac48e" || "$sha" == "1cf14b4a0fdb7b21f7cf03a81512fb77c5a61b35" ) ) ]] || { echo "ERROR: unknown production version for $rel ($sha); nothing changed";exit 1; }
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
 else
  [[ "$rel" != "partners/index.php" ]] || { echo "ERROR: missing partner hub";exit 1; }
  all_current=false
 fi
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: operator application files already deployed";exit 0;fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || exit 1
mkdir -p "$BACKUPS";chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/operators-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}";do
 mkdir -p "$BACKUP/$(dirname "$rel")"
 if [[ -f "$LIVE/$rel" ]];then cp -p "$LIVE/$rel" "$BACKUP/$rel";fi
done
rollback(){
 echo "ERROR: restoring original operator files"
 for rel in "${FILES[@]}";do
  if [[ -f "$BACKUP/$rel" ]];then cp -p "$BACKUP/$rel" "$LIVE/$rel" || true;else rm -f "$LIVE/$rel" || true;fi
 done
}
trap rollback ERR
for rel in "${FILES[@]}";do
 dst="$LIVE/$rel";tmp="$(mktemp "$dst.deploy.XXXXXXXX")";cp "$ROOT/$rel" "$tmp";chmod 0644 "$tmp";php -l "$tmp" >/dev/null;[[ "$(git hash-object "$tmp")" == "${EXPECTED_NEW[$rel]}" ]];mv -f "$tmp" "$dst"
done
trap - ERR
echo "SUCCESS: operator application and appointment files deployed."
echo "No database, orders, wallet or payment records changed. Backup: $BACKUP"
