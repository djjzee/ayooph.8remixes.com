#!/usr/bin/env bash
# AYOO scope: Rider COD eligibility only. Never copy checkout, pricing, payout, wallet or SQL files.
# Does not reset or settle any rider balances. Backups and exact live file preflight.
set -Eeuo pipefail
umask 077
SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUP_ROOT="/home/vremetxe/ayoo-deploy-backups"
REL="api/v1/_smart_dispatch_reconciliation.php"
REVIEWED_PREVIOUS="aaa17045c4758de370ba2ae22ca31129fa37eaca"
[[ "$SOURCE" != "$LIVE" && "$SOURCE" != "$LIVE/"* ]] || { echo "ERROR: Deployment checkout must be separate from live website."; exit 1; }
[[ -f "$SOURCE/.cpanel.yml" && -f "$SOURCE/$REL" && -f "$LIVE/$REL" ]] || { echo "ERROR: Missing audited source or live reconciliation file."; exit 1; }
[[ ! -L "$LIVE/$REL" && ! -L "$SOURCE/$REL" ]] || { echo "ERROR: Refusing to update a symlink."; exit 1; }
command -v php >/dev/null || { echo "ERROR: PHP CLI required."; exit 1; }
command -v git >/dev/null || { echo "ERROR: Git required for file verification."; exit 1; }
php -l "$SOURCE/$REL"
NEW_HASH="$(git hash-object "$SOURCE/$REL")"
OLD_HASH="$(git hash-object "$LIVE/$REL")"
if [[ "$OLD_HASH" != "$REVIEWED_PREVIOUS" && "$OLD_HASH" != "$NEW_HASH" ]]; then
  echo "ERROR: Live Rider reconciliation differs from reviewed versions. Nothing changed."
  echo "Actual live Git blob hash: $OLD_HASH"
  exit 1
fi
if [[ "$OLD_HASH" == "$NEW_HASH" ]]; then
  echo "SUCCESS: Rider COD capacity reconciliation patch is already installed."
  exit 0
fi
mkdir -p "$BACKUP_ROOT"
chmod 0700 "$BACKUP_ROOT"
BACKUP="$BACKUP_ROOT/$(date -u +%Y%m%dT%H%M%SZ)-rider-cod-$(git rev-parse --short=12 HEAD)"
mkdir -m 0700 "$BACKUP"
cp -p "$LIVE/$REL" "$BACKUP/rider-dispatch-reconciliation.before.php"
TARGET="$LIVE/$REL"
TMP="$(mktemp "$TARGET.deploy.XXXXXXXX")"
rollback() {
  echo "ERROR: Rider-only deploy failed. Restoring previous live reconciliation file."
  cp -p "$BACKUP/rider-dispatch-reconciliation.before.php" "$TARGET" || true
  rm -f "$TMP" || true
}
trap rollback ERR
cp "$SOURCE/$REL" "$TMP"
chmod 0644 "$TMP"
php -l "$TMP" >/dev/null
mv -f "$TMP" "$TARGET"
php -l "$TARGET" >/dev/null
[[ "$(git hash-object "$TARGET")" == "$NEW_HASH" ]] || { echo "ERROR: Deployed blob verification failed."; false; }
trap - ERR
echo "SUCCESS: Rider COD capacity gate updated. No SQL, finance balances, jobs or orders changed."
echo "Rollback copy: $BACKUP/rider-dispatch-reconciliation.before.php"
