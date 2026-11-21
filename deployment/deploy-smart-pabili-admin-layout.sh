#!/usr/bin/env bash
# Scoped AYOO Smart Pabili Admin layout repair: one reviewed PHP + one CSS.
# No SQL, payments, wallets, COD or rider state changes.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: checkout is live webroot"; exit 1; }
[[ -d "$SOURCE/admin/assets" && -d "$LIVE/admin/assets" && ! -L "$LIVE/admin" && ! -L "$LIVE/admin/assets" ]] || { echo "ERROR: unsafe or absent Admin asset directories"; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
declare -a FILES=("admin/smart_pabili.php" "admin/assets/smart-pabili-admin.css")
declare -A EXPECTED_NEW=(
  ["admin/smart_pabili.php"]="56b29afa158be3cca4afd2e36f53c40a5dc1c38d"
  ["admin/assets/smart-pabili-admin.css"]="6fa558642587d7bcb8a4ceb1e8c6a3208a0e0fdb"
)
declare -A EXPECTED_OLD=(
  ["admin/smart_pabili.php"]="a6583b37727bad3ee7da94e6d7f069aa6811ebbd"
  ["admin/assets/smart-pabili-admin.css"]="NEW"
)
declare -A HAD_OLD=()
already_current=true
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"
  dst="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: unsafe source or destination: $rel"; exit 1; }
  [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: unreviewed source version: $rel"; exit 1; }
  if [[ "$rel" == *.php ]]; then php -l "$src" >/dev/null; fi
  if [[ -e "$dst" ]]; then
    [[ -f "$dst" ]] || { echo "ERROR: unexpected destination type: $rel"; exit 1; }
    HAD_OLD["$rel"]=1
    sha="$(git hash-object "$dst")"
    [[ "$sha" == "${EXPECTED_NEW[$rel]}" || "$sha" == "${EXPECTED_OLD[$rel]}" ]] || {
      echo "ERROR: live file changed from reviewed baseline: $rel ($sha). No files changed."; exit 1;
    }
    [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || already_current=false
  else
    [[ "${EXPECTED_OLD[$rel]}" == "NEW" ]] || { echo "ERROR: required live file is absent: $rel"; exit 1; }
    HAD_OLD["$rel"]=0
    already_current=false
  fi
done
if [[ "$already_current" == true ]]; then
  echo "SUCCESS: Smart Pabili Admin responsive layout already deployed."
  exit 0
fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup directory"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/smart-pabili-layout-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}"; do
  if [[ "${HAD_OLD[$rel]}" == 1 ]]; then
    mkdir -p "$BACKUP/$(dirname "$rel")"
    cp -p "$LIVE/$rel" "$BACKUP/$rel"
  fi
done
rollback() {
  echo "ERROR: Smart Pabili layout deployment failed; reverting modified files."
  for rel in "${FILES[@]}"; do
    if [[ "${HAD_OLD[$rel]}" == 1 ]]; then
      cp -p "$BACKUP/$rel" "$LIVE/$rel" || true
    else
      rm -f "$LIVE/$rel" || true
    fi
  done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
  dst="$LIVE/$rel"
  tmp="$(mktemp "$dst.deploy.XXXXXXXX")"
  cp "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  if [[ "$rel" == *.php ]]; then php -l "$tmp" >/dev/null; fi
  [[ "$(git hash-object "$tmp")" == "${EXPECTED_NEW[$rel]}" ]]
  mv -f "$tmp" "$dst"
  [[ "$(git hash-object "$dst")" == "${EXPECTED_NEW[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: AYOO Smart Pabili Admin sidebar, mobile layout, cards and tables deployed."
echo "Backup: $BACKUP"
echo "No SQL, payment, order, COD or wallet data changed."
