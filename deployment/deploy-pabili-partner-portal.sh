#!/usr/bin/env bash
# Code-only Pabili Partner deployment. Apply additive migrations separately before testing LIVE QR.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" != "$LIVE" && "$ROOT" != "$LIVE/"* && -d "$LIVE" && ! -L "$LIVE" ]] || { echo "ERROR: run from repository; unsafe live root"; exit 1; }
command -v php >/dev/null
command -v git >/dev/null
php "$ROOT/tests/pabili_partner_payment_input_test.php"
php "$ROOT/tests/pabili_partner_phase1_guard_test.php"
declare -a FILES=(
 "admin/_store_organizer_branch_workspace.php"
 "admin/store_organizer.php"
 "admin/_store_organizer_actions.php"
 "admin/_store_organizer_map.php"
 "admin/_pabili_catalog.php"
 "admin/_pabili_partner_catalog_bridge.php"
 "admin/pabili_partner_payment_review.php"
 "admin/pabili_partners.php"
 "pabili/partner/_core.php"
 "pabili/partner/_settings.php"
 "pabili/partner/_payment.php"
 "pabili/partner/index.php"
 "pabili/partner/media.php"
 "pabili/partner/portal.css"
 "pabili/partner/portal.js"
 "admin/_map_live_entities.php"
 "admin/assets/command-center.js"
 "admin/command_center.php"
)
declare -A EXPECTED_OLD=(
 ["admin/_store_organizer_branch_workspace.php"]="5b4234e7333ed835b7a24269ae585bb3e012750d"
 ["admin/store_organizer.php"]="d057ddda3e3011e8b708b9e65494eb252c0036e1"
 ["admin/_store_organizer_actions.php"]="68a4e150db8de8b0c3681e30ffea52ccf8a073ca"
 ["admin/_store_organizer_map.php"]="095050986f9802f38de536272111746cdb489cdd"
 ["admin/_pabili_catalog.php"]="367d2719a5b47e857de15a03a772686eb4a74697"
 ["admin/_pabili_partner_catalog_bridge.php"]="NEW"
 ["admin/pabili_partner_payment_review.php"]="65576b6c83a3128b2f648fcac21ceb57438fa1fc"
 ["admin/pabili_partners.php"]="352958cc14acc8e832ea9f02e8f49e66d3f4fe5a"
 ["pabili/partner/_settings.php"]="NEW"
 ["pabili/partner/_core.php"]="NEW"
 ["pabili/partner/_payment.php"]="1b237ad5d7407422fdc6f7c764b0070aebaa55f0"
 ["pabili/partner/index.php"]="6c02ca2f1220780b5d9d764deb9294912997a20d"
 ["pabili/partner/media.php"]="NEW"
 ["pabili/partner/portal.css"]="NEW"
 ["pabili/partner/portal.js"]="c559d7fbe19280a637430d525e2319c5e11e40c4"
 ["admin/_map_live_entities.php"]="8ad8f856092d118ad990dbf63b1e112226c54c98"
 ["admin/assets/command-center.js"]="10be6c31e60a43ddf53f99365eb817440284fca5"
 ["admin/command_center.php"]="127ffd8feffc234a83cbc2f6896a0549444b62e7"
)
declare -A EXPECTED_NEW=(
 ["admin/_store_organizer_branch_workspace.php"]="1d01187ff9fdc46ee2621e8ce8e01e56cb835caf"
 ["admin/store_organizer.php"]="d2740f0b33592c9382a1af22b263a920b6ec9544"
 ["admin/_store_organizer_actions.php"]="50b530c0dc5487e4fca30198f8cc2a8ab957e662"
 ["admin/_store_organizer_map.php"]="11f3d78bf6f955bfd959a6be5984219482950061"
 ["admin/_pabili_catalog.php"]="19831e0632f4d6f06c91fd82723ce695874f7d1c"
 ["admin/_pabili_partner_catalog_bridge.php"]="1cbbd8f06d67026f43b4b6cb83d59ed65801f690"
 ["admin/pabili_partner_payment_review.php"]="0e5115b5d841f62f772b257c1e4bff2e7bbdaf09"
 ["admin/pabili_partners.php"]="8df6c83b44c6460ee42d9227bd0ddcb45065d553"
 ["pabili/partner/_settings.php"]="d620a214b503e784239f76b65390a76ef754fad8"
 ["pabili/partner/_core.php"]="0100c1331953f81391ceca9423ac8eac5e94d3ee"
 ["pabili/partner/_payment.php"]="4de0d07f9dfaee742c854eaaa4ecb5b1516d82aa"
 ["pabili/partner/index.php"]="9244542a6fdb6657781ab53dd38046535e3759af"
 ["pabili/partner/media.php"]="543859db23411d9fbf025d34e8fc626e7b142b3c"
 ["pabili/partner/portal.css"]="1bb6fbb37f59305fcf5848b52ba11ec6924f9c70"
 ["pabili/partner/portal.js"]="b5202c7e672a853e18fb81d456c1d2d912431308"
 ["admin/_map_live_entities.php"]="e85ed960abcdf613c0e3a777a1efc4c973388f1c"
 ["admin/assets/command-center.js"]="7473fccea1b22214d5748ec4a621597b37b64e2a"
 ["admin/command_center.php"]="da5cefa8c59019d2a59eb4f1fd62ccda0eed495f"
)
# Check every component, including nonexistent new directories, for symlinks.
safe_parent(){
 local rel="$1" part current="$LIVE"
 local parent="$(dirname "$rel")"
 local -a dirs
 IFS=/ read -r -a dirs <<< "$parent"
 for part in "${dirs[@]}"; do
  current="$current/$part"
  [[ ! -L "$current" && ( ! -e "$current" || -d "$current" ) ]] || return 1
 done
}
all_current=true
for rel in "${FILES[@]}"; do
 src="$ROOT/$rel"; dst="$LIVE/$rel"
 safe_parent "$rel" && [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || { echo "ERROR: unsafe path $rel"; exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED_NEW[$rel]}" ]] || { echo "ERROR: source changed $rel"; exit 1; }
 if [[ "$rel" == *.php ]]; then php -l "$src" >/dev/null; fi
 if [[ -e "$dst" ]]; then
  [[ -f "$dst" ]] || exit 1
  sha="$(git hash-object "$dst")"
  # Initial repository Command Center JS (fd3a388) preceded free-routing fix dbf22b1.
  # Initial Command Center PHP (fd3a388) preceded free-OSM UI clarification 33ee8c9.
  # Reviewed targets retain no-billable-routing UI and partner additions.
  [[ "$sha" == "${EXPECTED_OLD[$rel]}" || "$sha" == "${EXPECTED_NEW[$rel]}" || ( "$rel" == "pabili/partner/index.php" && "$sha" == "1da16c6b2fd1d639853e8f0e3ced0f2a45e2cd86" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "1384c8ead81a3f99ba7ade5d39cbd0a8cf080df4" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "09250769c505dac86cf22bc1a6d9cc60f42b3893" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "c1ea02020ac922527c4b944cd0028c78b324d373" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "3f3f139e601dd7e3ad43573db9cf068252ee6d92" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "59efbbea66f01546a4410c0414ffd02cf706ed16" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "f38998679115e304a9682d070f874b2966089c5b" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "262897f9cb50316277c30317246d8ebfb43a3010" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "3b822f6891d1b0d71c58fd097848dc744abd3c93" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "ceaeee7d0454890fb4d1e7262b31aa6d53622ccc" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "b78f08ffdad8e07843a6de7c06b47482a2d10792" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "69c479583a6a7630a45011ea73a20734ded99933" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "13fdf0c4528e1cd1f7cdab186863cd9d5686f222" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "cd847c62780445666117822e7fc2166a3cc049c5" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "d01b65cd01d00870e368cb91db9ce2358733a46e" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "c33f4e725064b498242c078ab4387bd59b6055a6" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "0e9bfcc688849fd5197a6a701fc1a2125aac131e" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "9baebaf6c7e92fdd6731f3ff43fb806e6bc5e064" ) || ( "$rel" == "pabili/partner/_core.php" && "$sha" == "f46e747c5ea8260db8ce72a5bf9fb3d2c71d238d" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "b3ec23e99db566bc55889cbc64739b6a6ff14240" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "7922c047e415e147ce2943184d6be88e9662bc11" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "1387761b929ed2ef51641cf2e10a318cd7afec46" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "a08a9a07f81457f86b59c4d911ba6552b21a1554" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "54558f7d4dcb48e60d590b2a18659bc41d1cb41c" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "4b23823927459561ee19470fc2a72cedb3857c9c" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "b451900656c3088ec0685a380ac212f18a645c5c" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "3a9718cae04c809723be70c52dfea01ca342c368" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "a7c099d47c699ff8aa5c7a985220b4be694fd17f" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "be8c0a4535bd794ef9d8d47740f75c0691db9339" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "14e335ed902761260fda8a3c4bb5e9fe4110edfe" ) || ( "$rel" == "pabili/partner/_core.php" && "$sha" == "72240081e97fcaf59044c8b1366b27457d4fca41" ) || ( "$rel" == "pabili/partner/media.php" && "$sha" == "b979de7d8c7a08742e42c3b18974ff2ca058b8c6" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "45de40940be413c90d2a05974b004dadc0cb0b78" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "0be34000d97c51cd096de899a29a3475b5bd3119" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "3ed90c8b70afa64503cfc515d672457c0d5b1f1a" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "e85ffd4c78f463ab07b12631eaf2d9f383498ee1" ) || ( "$rel" == "admin/pabili_partner_payment_review.php" && "$sha" == "850b3ac16f89ef9deae6b1ac7294fa1a927d7d4a" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "96c39b60a5cf81e22d713012ab16ba8026348871" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "bf5f85e1f4998a60455e9cda04c81bf218ddf86b" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "72c8d3b149f51e8435accf265ba53b4cf80fd533" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "50169da7682591461e7fb25ea5db811fb3830f30" ) || ( "$rel" == "admin/pabili_partner_payment_review.php" && "$sha" == "817402f114e68b11a8e44365760125c950188974" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "dd2aab6eb85b6c6d93b3a1b343d32aa8cd419b2d" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "bc126d5266c5b8928a7ac40009c9ea7a033edc79" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "033ccc365da6d5aa008baa7bd996b006b982c8e6" ) || ( "$rel" == "admin/_map_live_entities.php" && "$sha" == "6482ac0da501f0a4bde5ee7f383112ded0ca8c02" ) || ( "$rel" == "admin/store_organizer.php" && "$sha" == "79ac05f77a7423ba6e11a095a6826042f7e11199" ) || ( "$rel" == "admin/_store_organizer_branch_workspace.php" && "$sha" == "5994c66d158f5cd8aa51082cd6c709b9e5546cb5" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "f98e053d43e7ea354835d2c77504f17f6f483b82" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "e6eefa0302b081fbfa96da354a9bd9bc43345afc" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "cba44dde8e14eefedd151566830405a1070f1c52" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "6cee69d6e755609ed0d6d570d270dcf2d6950065" ) || ( "$rel" == "admin/pabili_partner_payment_review.php" && "$sha" == "f5e28541f1a10c99439a6cd16eaea86eed26727a" ) || ( "$rel" == "admin/_pabili_partner_catalog_bridge.php" && "$sha" == "95172c71f147c6f25ee637b9d1d44b4679c96d6f" ) || ( "$rel" == "admin/pabili_partners.php" && "$sha" == "77785f3e47fec0019de32d923ecb46783f60d04b" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "bd7429454273be6fe73b094419ede24655de114b" ) || ( "$rel" == "pabili/partner/portal.css" && "$sha" == "77be4fdc97c8e062b3e1dbccdd77f60c8fe5b257" ) || ( "$rel" == "admin/pabili_partners.php" && ( "$sha" == "5ce51ca8bd16873ba2049f556dfe8322ce726833" || "$sha" == "b956164d026143319325e0f5180921ccced9337d" || "$sha" == "f1f1f91dfc4daa4fa388d36b1ae354bff00c2321" ) ) || ( "$rel" == "admin/assets/command-center.js" && "$sha" == "43e3cdf1416377e69fea8bcf9abd3d0a9eb8d00c" ) || ( "$rel" == "admin/_map_live_entities.php" && "$sha" == "5445334e9e79e403fa33a885b734cfd419c2a627" ) || ( "$rel" == "admin/command_center.php" && "$sha" == "4629cfbf5bada27d3a5bc2aaea06cddd3a7a00e4" ) || ( "$rel" == "admin/assets/command-center.js" && "$sha" == "0ac183f74ddf065c4e646f7770d48b17c6136b70" ) || ( "$rel" == "admin/command_center.php" && "$sha" == "339fb7130f2c945a85cd91969ff0e2fd70d3247f" ) || ( "$rel" == "admin/pabili_partner_payment_review.php" && "$sha" == "40a8a3fedde4bec4afe87033fb6aa6a6e3d9e834" ) || ( "$rel" == "pabili/partner/_settings.php" && "$sha" == "0a97d351f2a4397c421c469f8e7452cec4895494" ) || ( "$rel" == "pabili/partner/_payment.php" && "$sha" == "2a0892399ac5bd15b93c0102b2111741c4d770fb" ) || ( "$rel" == "pabili/partner/index.php" && "$sha" == "b60f6056a7d49569f40060a2733e68f62629bcfa" ) || ( "$rel" == "pabili/partner/portal.js" && "$sha" == "f8189a05c8a79cb07536f005574ee324e691084a" ) ]] || { echo "ERROR: unknown live version $rel ($sha); partner files not changed"; exit 1; }
  [[ "$sha" == "${EXPECTED_NEW[$rel]}" ]] || all_current=false
 else
  [[ "${EXPECTED_OLD[$rel]}" == NEW || "$rel" == "pabili/partner/_payment.php" || "$rel" == "pabili/partner/portal.js" || "$rel" == "pabili/partner/index.php" || "$rel" == "admin/pabili_partner_payment_review.php" || "$rel" == "admin/pabili_partners.php" ]] || { echo "ERROR: missing baseline $rel"; exit 1; }
  all_current=false
 fi
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: Pabili Partner code already deployed"; exit 0; fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || exit 1
mkdir -p "$BACKUPS"; chmod 0700 "$BACKUPS"
BACKUP="$(mktemp -d "$BACKUPS/pabili-partner-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")"
for rel in "${FILES[@]}"; do
 mkdir -p "$BACKUP/$(dirname "$rel")"
 if [[ -f "$LIVE/$rel" ]]; then cp -p "$LIVE/$rel" "$BACKUP/$rel"; fi
done
rollback(){
 echo "ERROR: restoring Pabili Partner files"
 for rel in "${FILES[@]}"; do
  if [[ -f "$BACKUP/$rel" ]]; then cp -p "$BACKUP/$rel" "$LIVE/$rel" || true; else rm -f "$LIVE/$rel" || true; fi
 done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
 dst="$LIVE/$rel"
 mkdir -p "$(dirname "$dst")"
 # Directories newly created under umask 077 must be accessible by the hosting web worker.
 if [[ "$rel" == pabili/partner/* ]]; then chmod 0755 "$LIVE/pabili/partner"; fi
 tmp="$(mktemp "$dst.deploy.XXXXXXXX")"
 cp "$ROOT/$rel" "$tmp";chmod 0644 "$tmp"
 if [[ "$rel" == *.php ]]; then php -l "$tmp" >/dev/null; fi
 [[ "$(git hash-object "$tmp")" == "${EXPECTED_NEW[$rel]}" ]]
 mv -f "$tmp" "$dst"
done
trap - ERR
echo "SUCCESS: Pabili Partner code deployed. Backup: $BACKUP"
echo "Apply all existing Pabili Partner migrations, then 20261129_pabili_partner_personal_qr_payloads.sql and 20261129_smart_pabili_rider_funding_sources.sql before enabling LIVE QR payments."
echo "No database, orders, balances or payment settings changed by this code-only deployment."
