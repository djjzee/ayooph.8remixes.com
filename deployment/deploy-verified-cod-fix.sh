#!/usr/bin/env bash
# AYOO controlled deployment: only the verified Rider COD booking fix.
# Launch from cPanel Git Version Control via repository-root .cpanel.yml.
set -Eeuo pipefail
umask 077

SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUP_ROOT="/home/vremetxe/ayoo-deploy-backups"
FILES=(
  "api/v1/_smart_dispatch_reconciliation.php"
  "api/v1/_smart_dispatch.php"
)

if [[ "$SOURCE" == "$LIVE" || "$SOURCE" == "$LIVE/"* ]]; then
  echo "ERROR: The cPanel Git repository must NOT be inside the live website."
  exit 1
fi
if [[ ! -f "$SOURCE/.cpanel.yml" || ! -d "$LIVE/api/v1" || ! -f "$LIVE/api/v1/_smart_dispatch.php" ]]; then
  echo "ERROR: Invalid checkout or live deployment path. Nothing deployed."
  exit 1
fi
if ! command -v php >/dev/null 2>&1; then
  echo "ERROR: PHP CLI is required for syntax checks. Nothing deployed."
  exit 1
fi
for rel in "${FILES[@]}"; do
  [[ -f "$SOURCE/$rel" && ! -L "$SOURCE/$rel" ]] || { echo "ERROR: Missing/unsafe source $rel"; exit 1; }
  [[ ! -L "$LIVE/$rel" ]] || { echo "ERROR: Refuse to overwrite symlink $rel"; exit 1; }
  php -l "$SOURCE/$rel" >/dev/null
done

# Fail closed if the live entrypoint has diverged from the audited pre-fix baseline.
# This prevents accidentally overwriting other, possibly newer, live patches.
EXPECTED_OLD_DISPATCH="c43e65614ad2cb900f9853b15c978e4d0b1d4faa"
oldhash="$(git hash-object "$LIVE/api/v1/_smart_dispatch.php")"
approvedhash="$(git hash-object "$SOURCE/api/v1/_smart_dispatch.php")"
if [[ "$oldhash" != "$EXPECTED_OLD_DISPATCH" && "$oldhash" != "$approvedhash" ]]; then
  echo "ERROR: Live dispatch differs from reviewed GitHub baseline. Review the diff before deployment."
  echo "Actual live Git blob hash: $oldhash"
  exit 1
fi
if [[ -f "$LIVE/api/v1/_smart_dispatch_reconciliation.php" ]]; then
  livehelperhash="$(git hash-object "$LIVE/api/v1/_smart_dispatch_reconciliation.php")"
  repohelperhash="$(git hash-object "$SOURCE/api/v1/_smart_dispatch_reconciliation.php")"
  if [[ "$livehelperhash" != "$repohelperhash" ]]; then
    echo "ERROR: Existing live reconciliation helper differs from audited GitHub code."
    exit 1
  fi
fi

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT"
REV="$(git rev-parse --short=12 HEAD)"
BACKUP="$BACKUP_ROOT/$(date -u +%Y%m%dT%H%M%SZ)-$REV"
mkdir -m 700 "$BACKUP"

# Back up both live destinations before changing either of them.
for rel in "${FILES[@]}"; do
  mkdir -p "$BACKUP/$(dirname "$rel")"
  if [[ -f "$LIVE/$rel" ]]; then
    cp -p "$LIVE/$rel" "$BACKUP/$rel"
  fi
done

updated=()
rollback() {
  echo "ERROR: Deployment failed, restoring previously deployed files."
  for rel in "${updated[@]}"; do
    if [[ -f "$BACKUP/$rel" ]]; then
      cp -p "$BACKUP/$rel" "$LIVE/$rel" || true
    else
      rm -f -- "$LIVE/$rel" || true
    fi
  done
}
trap rollback ERR

# Dependency first, entrypoint second, with atomic per-file replacement.
for rel in "${FILES[@]}"; do
  target="$LIVE/$rel"
  tmp="$(mktemp "$target.deploy.XXXXXXXX")"
  cp -- "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  mv -f -- "$tmp" "$target"
  updated+=("$rel")
  php -l "$target" >/dev/null
  echo "Deployed $rel"
done
trap - ERR
echo "AYOO Rider COD fix deployed from $REV; rollback backup: $BACKUP"
