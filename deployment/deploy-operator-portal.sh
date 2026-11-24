#!/usr/bin/env bash
# Operator portal is additive; no SQL, finance writes or environment changes.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" != "$LIVE" && "$ROOT" != "$LIVE/"* && -d "$LIVE" && ! -L "$LIVE" ]] || { echo "ERROR: invalid repository or live root";exit 1; }
declare -a FILES=(
 "api/v1/_operator_portal.php"
 "operator/index.php"
 "operator/document.php"
 "operator/_dashboard.php"
 "operator/portal.css"
 "operator/map.js"
 "admin/operator_portal.php"
 "api/v1/rider/status/toggle.php"
 "api/v1/rider/location/update.php"
)
declare -A EXPECTED_NEW=(
 ["api/v1/_operator_portal.php"]="8198d25ca48e428a445d290810f484f612898372"
 ["operator/index.php"]="41bb9b65c0bc433be2ea505c522bac3f01ca53c0"
 ["operator/document.php"]="26f6b8a6fdc5afaf19f9e3a7b9bff69d2d46cacb"
 ["operator/_dashboard.php"]="2ad87181b28c178a0ef2dc897ec3ecd5e557d2c4"
 ["operator/portal.css"]="3fa7268b6aca4eb13f6c849e89eb9adc0bdd7416"
 ["operator/map.js"]="efa7937cd1e5881698bc102408fb24b9cc977121"
 ["admin/operator_portal.php"]="5a2f35b104b3ed391914ad2d21237cd89cc70c49"
 ["api/v1/rider/status/toggle.php"]="ecd7badf4e5a3c03657769a188bfd8ea786b36ba"
 ["api/v1/rider/location/update.php"]="518954f652f4c9af088252de35f124df65fdac7f"
)
declare -A EXPECTED_OLD=(
 ["api/v1/rider/status/toggle.php"]="55a0971f32bba4449347e24db7643a40026c483a"
 ["api/v1/rider/location/update.php"]="cd96e126204a583e8dee5cf10bf479f90389ab51"
)
[[ ! -e "$LIVE/operator" || ( -d "$LIVE/operator" && ! -L "$LIVE/operator" ) ]] || { echo "ERROR: unsafe operator directory";exit 1; }
all_current=true
for rel in "${FILES[@]}";do
 src="$ROOT/$rel";dst="$LIVE/$rel";dir="$(dirname "$dst")"
 [[ -f "$src" && ! -L "$src" && ! -L "$dst" && ! -L "$dir" ]] || { echo "ERROR: unsafe file $rel";exit 1; }
 [[ -d "$dir" || "$dir" == "$LIVE/operator" ]] || { echo "ERROR: missing destination directory $dir";exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: unreviewed source $rel";exit 1; }
 if [[ "$rel" == *.php ]];then php -l "$src" >/dev/null;fi
 if [[ -e "$dst" ]];then
  [[ -f "$dst" ]] || exit 1
  sha="$(git hash-object "$dst")"
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" || "$sha" == "${EXPECTED_OLD[$rel]:-}" || ( "$rel" == "api/v1/_operator_portal.php" && "$sha" == "752ea828cd2a2fc06adc4cc0fb9162e1e8ace1d8" ) ]] || { echo "ERROR: unknown production version for $rel ($sha); nothing changed";exit 1; }
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
 else
  [[ -z "${EXPECTED_OLD[$rel]:-}" ]] || { echo "ERROR: missing existing rider endpoint $rel";exit 1; }
  all_current=false
 fi
done
if [[ "$all_current" == true ]];then echo "SUCCESS: operator portal already installed";exit 0;fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || exit 1
mkdir -p "$BACKUPS";chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/operator-portal-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}";do
 mkdir -p "$BACKUP/$(dirname "$rel")"
 if [[ -f "$LIVE/$rel" ]];then cp -p "$LIVE/$rel" "$BACKUP/$rel";fi
done
rollback(){
 echo "ERROR: restoring original operator portal files"
 for rel in "${FILES[@]}";do
  if [[ -f "$BACKUP/$rel" ]];then cp -p "$BACKUP/$rel" "$LIVE/$rel" || true;else rm -f "$LIVE/$rel" || true;fi
 done
}
trap rollback ERR
mkdir -p "$LIVE/operator";chmod 0755 "$LIVE/operator"
for rel in "${FILES[@]}";do
 dst="$LIVE/$rel";tmp="$(mktemp "$dst.deploy.XXXXXXXX")";cp "$ROOT/$rel" "$tmp";chmod 0644 "$tmp"
 if [[ "$rel" == *.php ]];then php -l "$tmp" >/dev/null;fi
 [[ "$(git hash-object "$tmp")" == "${EXPECTED_NEW[$rel]}" ]];mv -f "$tmp" "$dst"
 [[ "$(git hash-object "$dst")" == "${EXPECTED_NEW[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: operator portal deployed; admin must install portal tables once."
echo "No rider accounts, orders, wallets or payment records changed. Backup: $BACKUP"
