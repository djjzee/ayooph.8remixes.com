#!/usr/bin/env bash
# Deploy only the reviewed AYOO customer checkout presentation assets.
# This is intentionally separate from the guarded COD/finance deployment.
set -Eeuo pipefail
umask 077

SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUP_ROOT="/home/vremetxe/ayoo-deploy-backups"
FILES=(
  "index.php"
  "assets/landing.js"
  "assets/landing.css"
  "assets/payments/gcash.svg"
  "assets/payments/maya.svg"
  "assets/payments/shopeepay.svg"
  "assets/payments/cards.svg"
  "assets/payments/bpi.svg"
)

if [[ "$SOURCE" == "$LIVE" || "$SOURCE" == "$LIVE/"* ]]; then
  echo "ERROR: Git checkout must be separate from the public website."; exit 1
fi
if [[ ! -f "$SOURCE/.cpanel.yml" || ! -f "$LIVE/index.php" || ! -d "$LIVE/assets" ]]; then
  echo "ERROR: Source checkout or live AYOO root is missing. No files deployed."; exit 1
fi
command -v php >/dev/null 2>&1 || { echo "ERROR: php CLI unavailable."; exit 1; }
command -v git >/dev/null 2>&1 || { echo "ERROR: git CLI unavailable."; exit 1; }

# Every changed file must be exactly the previous approved Git version or
# the current target, not an unreviewed live edit. Check ALL before writing ANY.
for rel in "${FILES[@]}"; do
  [[ -f "$SOURCE/$rel" && -f "$LIVE/$rel" && ! -L "$SOURCE/$rel" && ! -L "$LIVE/$rel" ]] || {
    echo "ERROR: Missing or symlinked checkout file: $rel"; exit 1;
  }
  expected_previous=""
  case "$rel" in
    "index.php")
      expected_old="a069a868de3d0f1cc4f03b5d20e61d2356c590b0"
      expected_previous="6965b06e81f97488537df314f6db08cddae28c46" ;;
    "assets/landing.js")
      expected_old="c9ebca17a21016c4ab05ea2f02d66531e53101be"
      expected_previous="91470ca42e61e5e4cd64cd46a7689e063d8ce037" ;;
    "assets/landing.css")
      expected_old="5e77b8c86d0b871af188f77db80795d2aa6f9a4e"
      expected_previous="251984ead27a48a23d9b8643cc9acdd48accc421" ;;
    "assets/payments/gcash.svg") expected_old="bfa46b6c39d77be1baf23a863f5e87dc997428e9" ;;
    "assets/payments/maya.svg") expected_old="aeca841588f176a8088df2b3cf40677969437c95" ;;
    "assets/payments/shopeepay.svg") expected_old="46a13c88f35f9fcf843a2ae13ed7b121194d7b76" ;;
    "assets/payments/cards.svg") expected_old="2d601a969cb6f6b2d55dcd1df500f613dc5410d6" ;;
    "assets/payments/bpi.svg") expected_old="609e7b6514dd93edaa7d2086abd8ac6c6e3852fb" ;;
    *) echo "ERROR: Unreviewed deploy path: $rel"; exit 1 ;;
  esac
  actual="$(git hash-object "$LIVE/$rel")"
  desired="$(git hash-object "$SOURCE/$rel")"
  if [[ "$actual" != "$expected_old" && "$actual" != "$expected_previous" && "$actual" != "$desired" ]]; then
    echo "ERROR: Live $rel has additional changes (blob: $actual). Do not overwrite; reconcile with current live source."
    exit 1
  fi
done
php -l "$SOURCE/index.php" >/dev/null

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT"
REV="$(git rev-parse --short=12 HEAD)"
BACKUP="$BACKUP_ROOT/$(date -u +%Y%m%dT%H%M%SZ)-checkout-$REV"
mkdir -m 700 "$BACKUP"
for rel in "${FILES[@]}"; do
  mkdir -p "$BACKUP/$(dirname "$rel")"
  cp -p -- "$LIVE/$rel" "$BACKUP/$rel"
done

updated=()
rollback() {
  echo "ERROR: Checkout deployment failed; restoring backups."
  for rel in "${updated[@]}"; do
    cp -p -- "$BACKUP/$rel" "$LIVE/$rel" || true
  done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
  target="$LIVE/$rel"
  tmp="$(mktemp "$target.deploy.XXXXXXXX")"
  cp -- "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  mv -f -- "$tmp" "$target"
  updated+=("$rel")
  [[ "$(git hash-object "$target")" == "$(git hash-object "$SOURCE/$rel")" ]]
  if [[ "$rel" == *.php ]]; then php -l "$target" >/dev/null; fi
  echo "Deployed customer checkout: $rel"
done
trap - ERR
echo "AYOO customer checkout deployed from $REV; rollback backup: $BACKUP"
