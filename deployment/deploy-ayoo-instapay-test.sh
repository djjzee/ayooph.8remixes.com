#!/usr/bin/env bash
# AYOO InstaPay TEST-only bridge. Code only, no SQL, no LIVE transfer, no switch release.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" == "/home/vremetxe/repositories/ayooph.8remixes.com" ]] || { echo 'STOP: wrong repository path'; exit 1; }
[[ -d "$LIVE/admin" && -d "$LIVE/api/v1" && ! -L "$LIVE/admin" && ! -L "$LIVE/api/v1" ]] || { echo 'STOP: live site path invalid'; exit 1; }
command -v git >/dev/null
command -v php >/dev/null

# Expected SHA placeholders filled by the Windows installer from exact file content.
declare -A EXPECTED=(
 ["api/v1/_smart_pabili_instapay.php"]="38ac95fc86f843d4091657783500794086a7ce54"
 ["admin/ayoo_instapay_test.php"]="c4b3221d6a88483a90a6edc0975e385ddcbb2698"
 ["admin/_ayoo_funds_qr_card.php"]="12408c94f68594aa2a1f55b6cb8af14cbf91cd93"
)
FILE_LIST=("api/v1/_smart_pabili_instapay.php" "admin/ayoo_instapay_test.php" "admin/_ayoo_funds_qr_card.php")
for rel in "${FILE_LIST[@]}"; do
 src="$ROOT/$rel"
 dst="$LIVE/$rel"
 [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "STOP: unsafe source/target: $rel"; exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED[$rel]}" ]] || { echo "STOP: source SHA mismatch: $rel"; exit 1; }
 php -l "$src" >/dev/null
 if [[ -e "$dst" ]]; then
  [[ -f "$dst" ]] || { echo "STOP: target is not file: $rel"; exit 1; }
  old="$(git hash-object "$dst")"
  if [[ "$rel" == "admin/_ayoo_funds_qr_card.php" ]]; then
   [[ "$old" == "e83a9c2ff2ce1f90a567cac99620ed2fb91d7d33" || "$old" == "${EXPECTED[$rel]}" ]] || { echo 'STOP: unknown live Finance card'; exit 1; }
  elif [[ "$rel" == "api/v1/_smart_pabili_instapay.php" ]]; then
   [[ "$old" == "42b0bf53daa1950880f925a4682688f43199b7bd" || "$old" == "${EXPECTED[$rel]}" ]] || { echo 'STOP: unknown live InstaPay TEST module'; exit 1; }
  elif [[ "$rel" == "admin/ayoo_instapay_test.php" ]]; then
   # Previous, already deployed HTML page had a JSON content-type. The new
   # reviewed page fixes headers and keeps the same TEST-only payment gates.
   [[ "$old" == "f85727c7be91bdba17cb45df23699a7292135e09" || "$old" == "df0209dcbf7779e0d1ad3a286e015c7493d1e5be" || "$old" == "${EXPECTED[$rel]}" ]] || { echo 'STOP: unknown LIVE TEST Lab version'; exit 1; }
  else
   [[ "$old" == "${EXPECTED[$rel]}" ]] || { echo "STOP: unreviewed existing module: $rel"; exit 1; }
  fi
 fi
done
# Integration patch must already be committed to local repo (before cPanel deployment).
[[ "$(git hash-object "$ROOT/api/v1/orders/purchase.php")" == "e0135f698a71517c7bf230f94b2a17b43b700736" ]] || { echo 'STOP: Rider scan preview source SHA mismatch'; exit 1; }
php "$ROOT/tests/ayoo_instapay_bridge_offline_test.php"
grep -Fq "header('Content-Type: text/html; charset=utf-8', true);" "$ROOT/admin/ayoo_instapay_test.php" || { echo 'STOP: missing HTML response header'; exit 1; }
grep -Fq "form-action 'self'" "$ROOT/admin/ayoo_instapay_test.php" || { echo 'STOP: TEST form CSP not reviewed'; exit 1; }
all_current=true
for rel in "${FILE_LIST[@]}"; do
 [[ -e "$LIVE/$rel" && "$(git hash-object "$LIVE/$rel")" == "${EXPECTED[$rel]}" ]] || all_current=false
done
if [[ "$all_current" == true ]]; then echo 'OK: InstaPay TEST bridge already deployed; LIVE off'; exit 0; fi
[[ ! -L "$BACKUPS" ]] || { echo 'STOP: unsafe backup location'; exit 1; }
mkdir -p "$BACKUPS"; chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/ayoo-instapay-test-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILE_LIST[@]}"; do
 if [[ -e "$LIVE/$rel" ]]; then
  mkdir -p "$BACKUP/$(dirname "$rel")"; cp -p "$LIVE/$rel" "$BACKUP/$rel"
 fi
done
rollback() {
 echo 'STOP: deployment failed, restoring original tested files.'
 for rel in "${FILE_LIST[@]}"; do
  if [[ -f "$BACKUP/$rel" ]]; then cp -p "$BACKUP/$rel" "$LIVE/$rel" || true
  else rm -f "$LIVE/$rel" || true; fi
 done
}
trap rollback ERR
for rel in "${FILE_LIST[@]}"; do
 dst="$LIVE/$rel"; tmp="$(mktemp "$dst.instapay.XXXXXXXX")"
 cp "$ROOT/$rel" "$tmp"; chmod 0644 "$tmp"
 php -l "$tmp" >/dev/null
 [[ "$(git hash-object "$tmp")" == "${EXPECTED[$rel]}" ]]
 mv -f "$tmp" "$dst"
 [[ "$(git hash-object "$dst")" == "${EXPECTED[$rel]}" ]]
done
trap - ERR
echo 'SUCCESS: InstaPay TEST lab installed. Rider QR scan preview remains in Rider App.'
echo 'NO REAL MONEY SENT; LIVE outbound authorization unchanged.'
echo "Backup: $BACKUP"
