#!/usr/bin/env bash
# Deploy ONLY the reviewed LIVE-only production Admin controls.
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
  "admin/assets/transaction-control.js"
  "admin/smart_pabili_test.php"
)
# Git blob SHA-1 verified against the reviewed code on GitHub.
declare -A EXPECTED_NEW=(
  ["admin/database_switch.php"]="6b04336148e47073dc6b9bed004162253b226ddd"
  ["admin/_sidebar.php"]="4f6e19c3b6ca72ed2324a6ce6b81688b260dbb13"
  ["admin/transaction_control.php"]="e5164a3ad93bb3e528efce562085edaef26d318b"
  ["admin/transaction_control_api.php"]="1830abd055de3b75923ddd86a5027cc8f6857948"
  ["admin/integrations.php"]="b6bdc4625db386d8f42f94a37c49b0d2f6cccf16"
  ["admin/assets/transaction-control.js"]="6e262e5390bf51020a931304dc32b5181630ad2f"
  ["admin/smart_pabili_test.php"]="34b9f8d5aa440dbfac5cb9a63b7947188169e999"
)
# Previous reviewed webroot blobs at last confirmed cPanel deployment 3dcf06d6.
# Unknown live modifications FAIL CLOSED; never overwrite unexpected manual edits.
declare -A EXPECTED_OLD=(
  ["admin/database_switch.php"]="NEW"
  ["admin/_sidebar.php"]="23f289a8460baa2e9344041a854b88f3d69f3dd7"
  ["admin/transaction_control.php"]="9231fa6c2642d12d171585ef538de0c9a9d03161"
  ["admin/transaction_control_api.php"]="7328d2ffac50819c20be9815103c35bf979c80b9"
  ["admin/integrations.php"]="d506714d1cbdc805a4e57ed81c7d1015f6079d53"
  ["admin/assets/transaction-control.js"]="e3ddedc0998cefa3a6276423f5854a23e5f3d688"
  ["admin/smart_pabili_test.php"]="86806a4337fa77f58641f32eb66e18b3a40d2d67"
)
# Previously reviewed interim releases and post-rollback live files.
declare -A APPROVED_PREVIOUS=(
  ["admin/database_switch.php"]="7369f7647a7f154493893382c24d36021f2a576d"
  ["admin/_sidebar.php"]="91b51ed714f4cef031193d68bac5df679ba09555"
  ["admin/transaction_control.php"]="6c7b6db436f55f2c79b3e4825af706f583c645a4"
  ["admin/transaction_control_api.php"]="da7094c67d700e1ca008dab317f0f2cb30fa04a9"
  ["admin/integrations.php"]="e51982ea165ffb37f42df211c7b43ea43733f7e7"
  ["admin/assets/transaction-control.js"]="34f8ed9068297e99cd04578fb40579beb5b98b62"
)
declare -A WAS_PRESENT=()
all_current=true
# Full preflight before any file is changed.
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"
  dst="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: unsafe source/destination: $rel"; exit 1; }
  if [[ "$rel" == *.php ]]; then
    php -l "$src" >/dev/null || { echo "ERROR: PHP syntax invalid: $rel"; exit 1; }
  fi
  sha="$(git hash-object "$src")"
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: unreviewed Git source file: $rel"; exit 1; }
  if [[ -e "$dst" ]]; then
    [[ -f "$dst" ]] || { echo "ERROR: unexpected live destination type: $rel"; exit 1; }
    WAS_PRESENT["$rel"]=1
    live_sha="$(git hash-object "$dst")"
    [[ "$live_sha" == "${EXPECTED_OLD[$rel]}" || "$live_sha" == "${APPROVED_PREVIOUS[$rel]:-}" || "$live_sha" == "${EXPECTED_NEW[$rel]}" || ( "$rel" == "admin/_sidebar.php" && "$live_sha" == "c7a4f2612bcea03efdf00aab7b95c79f3ce6d5cf" ) || ( "$rel" == "admin/_sidebar.php" && "$live_sha" == "b8e4602ffc0c6acf28535cb057cebc6c117c3808" ) || ( "$rel" == "admin/_sidebar.php" && ( "$live_sha" == "a4214f75269d61979c549da6982bf3905becf4dc" || "$live_sha" == "e7c693a05386c58905b4f88b0f3e1c09d5e1a83b" || "$live_sha" == "97f4e4a14d3f38b725e57afcaa2071fae9584b44" ) ) ]] || {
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
  if [[ "$rel" == *.php ]]; then php -l "$tmp" >/dev/null; fi
  mv -f "$tmp" "$dst"
  [[ "$(git hash-object "$dst")" == "${EXPECTED_NEW[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: AYOO LIVE-only Admin and retired test control routes deployed (6 reviewed PHP files + 1 JS)."
echo "Backup: $BACKUP"
echo "No database records, PayMongo credentials, money or COD balances were changed."
