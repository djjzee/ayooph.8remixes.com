#!/usr/bin/env bash
# AYOO address-only release: Geoapify + MapLibre web pickers (including Vendor registration).
# Scope is reviewed mapping + road-distance functions only: NO COD, wallet, finance formulas, SQL or APK files.
set -Eeuo pipefail
umask 077

SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUP_ROOT="/home/vremetxe/ayoo-deploy-backups"
FILES=(
  "api/v1/location/address_lookup.php"
  "rider/assets/address.js"
  "rider/address.php"
  "assets/address-sync.js"
  "assets/landing.js"
  "index.php"
  "admin/assets/store-organizer-maps.js"
  "admin/store_organizer.php"
  "vendor/register.php"
  "vendor/assets/register.js"
  "api/v1/_free_routing.php"
  "api/v1/_phase2_delivery.php"
  "api/v1/_live_route.php"
  "admin/master_map.php"
  "admin/assets/master-map-free.js"
  "admin/_service_map.php"
  "admin/assets/service-area-map.js"
  "api/v1/vendor/store/address_picker.php"
)

# Exact reviewed blobs: a prior approved live version OR this Geoapify release.
# Vendor PREVIOUS hashes were verified from the 2026-11-01 live cPanel tar backup.
# The live Vendor PHP/JS differs from the archived source only by CRLF vs LF line endings;
# hashes are deliberately exact so unrelated production edits still stop deployment.
# Unreviewed live edits stop the deployment before any production file is touched.
declare -A PREVIOUS=(
  ["api/v1/location/address_lookup.php"]=""
  ["rider/assets/address.js"]="94a1e60e6b1fe3100448dd743e323a2ef6a5dc8e"
  ["rider/address.php"]="f0f054163ee84b3b87d5ccd39def2a8f9e6d8b12"
  ["assets/address-sync.js"]="3364833cbc51cd75cf80b3b209e7920a3af16ebb"
  ["assets/landing.js"]="a9230f1c36df5ecdc61cd9564499582a4c147684"
  ["index.php"]="a838eca8b0c0cf24ccb0098ba8da3f0eab89059d"
  ["admin/assets/store-organizer-maps.js"]="61c239dac0c78cd54874cbccced0e423776be171"
  ["admin/store_organizer.php"]="6f8253d5baf8ee031bd3ca2f5e982c652f8b03c8"
  ["vendor/register.php"]="645e709882e8a3ddee9635651e50e0427d99e0f8"
  ["vendor/assets/register.js"]="092d67aa5b4ebe77bc287aadf7084f840488b7bc"
  ["api/v1/_free_routing.php"]=""
  ["api/v1/_phase2_delivery.php"]="adf0cbdf64cbd39eedb58637acf3ca7a0fe97552"
  ["api/v1/_live_route.php"]="14eb588672a5e1aab528c9519eb2a142741f064b"
  ["admin/master_map.php"]="24b1ce4d4736774e0beddf8ecd1ad0db6dbe311f"
  ["admin/assets/master-map-free.js"]=""
  ["admin/_service_map.php"]="8cb15a6fcbe4b322e66919885ea0af829725e63e"
  ["admin/assets/service-area-map.js"]="4dd7a957ad8d78ae18093554a140ead8f85d00f6"
  ["api/v1/vendor/store/address_picker.php"]="5fbb68e86e1f46c51d254c9a907a1da5b3762688"
)
declare -A TARGET=(
  ["api/v1/location/address_lookup.php"]="7fba85b384abdfeeaf99780480e0c090f256cca0"
  ["rider/assets/address.js"]="8ff36ed25ffe56d8d8542eb6748a04aba4407342"
  ["rider/address.php"]="b65d34a15a11fb03e9044a755c16316424a95412"
  ["assets/address-sync.js"]="cd93aae59fc899c231223c0c068378bfd956eb09"
  ["assets/landing.js"]="01829ebf4dd07861fae23e598a1937dd8a056f72"
  ["index.php"]="7da7868e46143f77c74961f452cd89df452aa6fc"
  ["admin/assets/store-organizer-maps.js"]="3b2e3c7f038b2c3dbe31771031b3f018abd6f324"
  ["admin/store_organizer.php"]="d057ddda3e3011e8b708b9e65494eb252c0036e1"
  ["vendor/register.php"]="dbe86dc977d37bffcca73a35c44c2b327468eb25"
  ["vendor/assets/register.js"]="8f9651b33f764c52c9ae6f9583d4cb3d85f06211"
  ["api/v1/_free_routing.php"]="50f3c3acf3dd903329c5e1e84ac46f2ecce24ef8"
  ["api/v1/_phase2_delivery.php"]="d90dff06d24af63d687d8814c6b23b131653fd54"
  ["api/v1/_live_route.php"]="712fe3930d098868f68088db8e993737d8742d59"
  ["admin/master_map.php"]="075c7bf9a0099fa600203b40dfce0f1ae36134a0"
  ["admin/assets/master-map-free.js"]="56bc48d8d04867711b1e0a4421e495f2f3c43535"
  ["admin/_service_map.php"]="837887f3db063ef108df60df07b8a70385e382a3"
  ["admin/assets/service-area-map.js"]="99ec19b5e27a9488a61ecdae69dbbff0973939d5"
  ["api/v1/vendor/store/address_picker.php"]="4dff8583ed37949ad4fd791d6f8b58ae86a369d9"
)

if [[ "$SOURCE" == "$LIVE" || "$SOURCE" == "$LIVE/"* ]]; then
  echo "ERROR: Git checkout is inside the public website; refusing to deploy."
  exit 1
fi
[[ -f "$SOURCE/.cpanel.yml" && -f "$LIVE/index.php" && -d "$LIVE/api/v1" ]] || {
  echo "ERROR: AYOO checkout or public website root not found."; exit 1;
}
command -v git >/dev/null 2>&1 || { echo "ERROR: git CLI missing."; exit 1; }
command -v php >/dev/null 2>&1 || { echo "ERROR: php CLI missing."; exit 1; }

# The already-deployed first Geoapify release is an acceptable source for this precision patch.
declare -A INTERMEDIATE=(
  ["api/v1/location/address_lookup.php"]="ddb1a08b33544aa64bc8edeee74d86f55116f93c"
  ["rider/assets/address.js"]="e4ae068127a89dc5933b5d64986b4c6ba9a9f78f"
  ["rider/address.php"]="406723b10d219d804ab87d4a625b8e6a9883f8f5"
  ["assets/address-sync.js"]="cd93aae59fc899c231223c0c068378bfd956eb09"
  ["assets/landing.js"]="ef71d48219a8b28865dbc60fb687e20d7f0cfb3b"
  ["index.php"]="704f33d8499473d2c9795f498561fb07df31f443"
  ["admin/assets/store-organizer-maps.js"]="3acc502b64c68d3b6fb1b3849bb64d078310d376"
  ["admin/store_organizer.php"]="cf1b731c7cc82da852b8e15bf33c1b76300018ae"
  ["vendor/register.php"]=""
  ["vendor/assets/register.js"]=""
  ["api/v1/_free_routing.php"]=""
  ["api/v1/_phase2_delivery.php"]="adf0cbdf64cbd39eedb58637acf3ca7a0fe97552"
  ["api/v1/_live_route.php"]="14eb588672a5e1aab528c9519eb2a142741f064b"
  ["admin/master_map.php"]="24b1ce4d4736774e0beddf8ecd1ad0db6dbe311f"
  ["admin/assets/master-map-free.js"]=""
  ["admin/_service_map.php"]="8cb15a6fcbe4b322e66919885ea0af829725e63e"
  ["admin/assets/service-area-map.js"]="4dd7a957ad8d78ae18093554a140ead8f85d00f6"
  ["api/v1/vendor/store/address_picker.php"]="5fbb68e86e1f46c51d254c9a907a1da5b3762688"
)

# Full preflight: refuse to overwrite unknown production changes.
for rel in "${FILES[@]}"; do
  src="$SOURCE/$rel"
  dest="$LIVE/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dest" ]] || {
    echo "ERROR: Source missing or symlink: $rel"; exit 1;
  }
  source_blob="$(git hash-object "$src")"
  if [[ "$source_blob" != "${TARGET[$rel]}" ]]; then
    echo "ERROR: Release file $rel differs from reviewed Geoapify patch ($source_blob)."; exit 1;
  fi
  if [[ -f "$dest" ]]; then
    live_blob="$(git hash-object "$dest")"
    if [[ "$live_blob" != "${PREVIOUS[$rel]}" && "$live_blob" != "${INTERMEDIATE[$rel]}" && "$live_blob" != "${TARGET[$rel]}" ]]; then
      echo "ERROR: Live $rel has unreviewed changes (blob: $live_blob). No files deployed."
      echo "ACTION: Compare the live file against GitHub before retrying. Do not force overwrite."
      exit 1
    fi
  elif [[ -n "${PREVIOUS[$rel]}" ]]; then
    echo "ERROR: Missing expected live file $rel. No files deployed."; exit 1
  fi
  if [[ "$rel" == *.php ]]; then
    php -l "$src" || { echo "ERROR: PHP syntax invalid: $rel"; exit 1; }
  fi
done

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT"
REV="$(git rev-parse --short=12 HEAD)"
BACKUP="$BACKUP_ROOT/$(date -u +%Y%m%dT%H%M%SZ)-addresses-$REV"
mkdir -m 700 "$BACKUP"
for rel in "${FILES[@]}"; do
  if [[ -f "$LIVE/$rel" ]]; then
    mkdir -p "$BACKUP/$(dirname "$rel")"
    cp -p -- "$LIVE/$rel" "$BACKUP/$rel"
  fi
done

updated=()
rollback() {
  echo "ERROR: Geoapify deployment failed; restoring production files."
  for rel in "${updated[@]}"; do
    if [[ -f "$BACKUP/$rel" ]]; then
      cp -p -- "$BACKUP/$rel" "$LIVE/$rel" || true
    else
      rm -f -- "$LIVE/$rel" || true
    fi
  done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
  dest="$LIVE/$rel"
  if [[ -f "$dest" && "$(git hash-object "$dest")" == "${TARGET[$rel]}" ]]; then
    echo "Already current: $rel"
    continue
  fi
  mkdir -p "$(dirname "$dest")"
  tmp="$(mktemp "$dest.geoapify.XXXXXXXX")"
  cp -- "$SOURCE/$rel" "$tmp"
  chmod 0644 "$tmp"
  mv -f -- "$tmp" "$dest"
  updated+=("$rel")
  [[ "$(git hash-object "$dest")" == "${TARGET[$rel]}" ]]
  if [[ "$rel" == *.php ]]; then php -l "$dest" >/dev/null; fi
  echo "Deployed address patch: $rel"
done
trap - ERR
echo "SUCCESS: AYOO Geoapify/MapLibre address, map and motorcycle road routing components deployed; Git HEAD $REV"
echo "Backup: $BACKUP"
echo "Note: Configure GEOAPIFY_API_KEY or config/geoapify.local.php in the protected live site."
