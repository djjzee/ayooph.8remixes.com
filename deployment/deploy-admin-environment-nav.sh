#!/usr/bin/env bash
# Deploy ONLY the reviewed AYOO Admin LIVE/STAGING navigator.
# Does not access SQL, environment secrets, PayMongo, wallets or COD.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: checkout is live webroot"; exit 1; }
[[ -d "$SOURCE/admin" && -d "$LIVE/admin" && ! -L "$LIVE/admin" ]] || { echo "ERROR: expected AYOO Admin webroot missing/unsafe"; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
FILES=(
  "admin/database_switch.php"
  "admin/_sidebar.php"
  "admin/transaction_control.php"
  "admin/transaction_control_api.php"
  "admin/integrations.php"
)
# Git blob SHA-1 verified against the reviewed code on GitHub.
declare -A EXPECTED_NEW=(
  ["admin/database_switch.php"]="7369f7647a7f154493893382c24d36021f2a576d"
  ["admin/_sidebar.php"]="91b51ed714f4cef031193d68bac5df679ba09555"
  ["admin/transaction_control.php"]="4a9317619a235ef9e3c70b30156b4bddd605009f"
  ["admin/transaction_control_api.php"]="ac62be1eacb5a6337c4245dccba000a12f2e3743"
  ["admin/integrations.php"]="e51982ea165ffb37f42df211c7b43ea43733f7e7"
)
# Previous reviewed webroot blobs at last confirmed cPanel deployment 3dcf06d6.
# Unknown live modifications FAIL CLOSED; never overwrite unexpected manual edits.
declare -A EXPECTED_OLD=(
  ["admin/database_switch.php"]="NEW"
  ["admin/_sidebar.php"]="23f289a8460baa2e9344041a854b88f3d69f3dd7"
  ["admin/transaction_control.php"]="9231fa6c2642d12d171585ef538de0c9a9d03161"
  ["admin/transaction_control_api.php"]="7328d2ffac50819c20be9815103c35bf979c80b9"
  ["admin/integrations.php"]="d506714d1cbdc805a4e57ed81c7d1015f6079d53"
)
declare -A WAS_PRESENT=()
all_current=true
# Full preflight before any file is changed.
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"
  dst="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: unsafe source/destination: $rel"; exit 1; }
  php -l "$src" >/dev/null || { echo "ERROR: PHP syntax invalid: $rel"; exit 1; }
  sha="$(git hash-object "$src")"
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: unreviewed Git source file: $rel"; exit 1; }
  if [[ -e "$dst" ]]; then
    [[ -f "$dst" ]] || { echo "ERROR: unexpected live destination type: $rel"; exit 1; }
    WAS_PRESENT["$rel"]=1
    live_sha="$(git hash-object "$dst")"
    [[ "$live_sha" == "${EXPECTED_OLD[$rel]}" || "$live_sha" == "${EXPECTED_NEW[$rel]}" ]] || {
      echo "ERROR: live Admin file differs from approved baseline: $rel ($live_sha); no files changed"; exit 1;
    }
    [[ "$live_sha" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
  else
    [[ "${EXPECTED_OLD[$rel]}" == "NEW" ]] || { echo "ERROR: unexpectedly absent live file: $rel"; exit 1; }
    WAS_PRESENT["$rel"]=0
    all_current=false
  fi
done
if [[ "$all_current" == true ]]; then
  echo "SUCCESS: reviewed Admin Switch Database already deployed"
  exit 0
fi
[[ -d "$BACKUPS" && ! -L "$BACKUPS" || ! -e "$BACKUPS" ]] || { echo "ERROR: unexpected backup path"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/admin-nav-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}"; do
  if [[ "${WAS_PRESENT[$rel]}" == 1 ]]; then
    mkdir -p "$BACKUP/$(dirname "$rel")"
    cp -p "$LIVE/$rel" "$BACKUP/$rel"
  fi
done
rollback() {
  echo "ERROR: Admin file deployment failed; restoring original live Admin files"
  for rel in "${FILES[@]}"; do
    if [[ "${WAS_PRESENT[$rel]}" == 1 ]]; then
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
  php -l "$tmp" >/dev/null
  mv -f "$tmp" "$dst"
  [[ "$(git hash-object "$dst")" == "${EXPECTED_NEW[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: Admin Switch Database deployed (5 reviewed PHP files)."
echo "Backup: $BACKUP"
echo "No database records, PayMongo credentials, money or COD balances were changed."
