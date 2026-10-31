#!/usr/bin/env bash
# AYOO controlled deployment: reviewed Rider fixes, Admin dashboard, and guarded TEST-only COD earnings and read-only TEST simulation preview.
# Launch from cPanel Git Version Control via repository-root .cpanel.yml.
set -Eeuo pipefail
umask 077

SOURCE="$(pwd -P)"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUP_ROOT="/home/vremetxe/ayoo-deploy-backups"
FILES=(
  "api/v1/_smart_dispatch_reconciliation.php"
  "api/v1/_smart_dispatch.php"
  "admin/_financial_allocation.php"
  "admin/_financial_flow.php"
  "admin/_test_earnings_preview.php"
  "admin/index.php"
  "admin/_sidebar.php"
  "admin/transaction_control.php"
  "admin/transaction_control_api.php"
  "admin/smart_pabili_test.php"
  "admin/_smart_pabili_test_setup.php"
  "admin/assets/transaction-control.js"
  "admin/assets/transaction-control.css"
  "api/v1/_smart_pabili_test_fund.php"
  "api/v1/_smart_pabili_catalog_test.php"
  "api/v1/_smart_pabili_v3.php"
  "api/v1/_smart_pabili_cod_readiness.php"
  "api/v1/_smart_pabili_v3_proofs.php"
  "api/v1/_cod_allocation_policy.php"
  "api/v1/_phase5_cod.php"
  "api/v1/rider/finance/index.php"
  "api/v1/customer/orders/detail.php"
  "api/v1/_order_pricing_breakdown.php"
  "api/v1/_wallet_paymongo.php"
  "cli/smart_pabili_maintenance.php"
)

if [[ "$SOURCE" == "$LIVE" || "$SOURCE" == "$LIVE/"* ]]; then
  echo "ERROR: The cPanel Git repository must NOT be inside the live website."
  exit 1
fi
if [[ ! -f "$SOURCE/.cpanel.yml" || ! -d "$LIVE/api/v1" || ! -d "$LIVE/admin" || ! -f "$LIVE/api/v1/_smart_dispatch.php" || ! -f "$LIVE/admin/_financial_flow.php" || ! -f "$LIVE/admin/index.php" ]]; then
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

# Preserve finance/dashboard edits made on the production server since the audited GitHub snapshot.
# The old version is known to crash on SQL NULL settlement_json, but any other
# production changes must be reviewed and reconciled before deploying.
for rel in "admin/_financial_flow.php" "admin/index.php"; do
  expected_previous=""
  expected_recent=""
  expected_deployed=""
  expected_current=""
  expected_latest=""
  expected_new=""
  expected_6f=""
  case "$rel" in
    "admin/_financial_flow.php")
      expected_old="41c70d3da2df375bc4694b579aab2ee0354dcea1"
      expected_recent="1f26ba87782d825b6f2fc5cb6b7975a9a2f45dc3"
      ;;
    "admin/index.php")
      expected_old="dc5031a958539a2fb69b868a83470dce14845779"
      expected_previous="92160fc6a413abfee0fac31090925fb4a0213272"
      expected_recent="0c8beed91f35205e65e1a3e13d82dba5b71d9634"
      expected_deployed="eb9b2cffa3e20dc3a068af32d5a0741382ee232c"
      expected_current="5976a72b0c34f1124fb126e81710cc789da845dc"
      expected_latest="675d4678ac1e514ff5c9db2db43a0402b5048a84"
      expected_new="f25cd8fb49d5130ef1b70d9f747090ae0e837af6"
      expected_6f="d2c93275d7cccdfd9db1316333457d71f5e847b7"
      expected_new="d7e673fc3fd3fb637b101d266aa61080d7c7f490"
      ;;
  esac
  livehash="$(git hash-object "$LIVE/$rel")"
  wantedhash="$(git hash-object "$SOURCE/$rel")"
  if [[ "$livehash" != "$expected_old" && "$livehash" != "$expected_previous" && "$livehash" != "$expected_recent" && "$livehash" != "$expected_deployed" && "$livehash" != "$expected_current" && "$livehash" != "$expected_latest" && "$livehash" != "$expected_new" && "$livehash" != "$expected_6f" && "$livehash" != "$wantedhash" ]]; then
    echo "ERROR: Live $rel differs from reviewed GitHub baseline. Nothing deployed."
    echo "Actual Git blob hash: $livehash"
    exit 1
  fi
done
# Finances are high-risk: only deploy audited source or an exact prior
# live baseline. Never overwrite a newer unreviewed production modification.
if [[ ! -d "$LIVE/cli" ]]; then
  echo "ERROR: Live maintenance CLI directory is missing. Nothing deployed."
  exit 1
fi
for rel in "api/v1/_smart_pabili_v3_proofs.php" "api/v1/_wallet_paymongo.php" "cli/smart_pabili_maintenance.php"; do
  reviewed_current=""
  case "$rel" in
    "api/v1/_smart_pabili_v3_proofs.php")
      reviewed_old="63cd0f1ce0fa499ea84a4f8a3d77a1b7e6b359e1"
      reviewed_current="bc0c01ddd4cb9e8057602f4bbc93eec710ca67ba" ;;
    "api/v1/_wallet_paymongo.php") reviewed_old="0df924cd6f01327c3babfa12c9af47700e29b408" ;;
    "cli/smart_pabili_maintenance.php") reviewed_old="69ce4d328a58f5a4ba07e704ddcccc522ebd5d24" ;;
  esac
  if [[ ! -f "$LIVE/$rel" ]]; then
    echo "ERROR: Missing high-risk live file $rel. Nothing deployed."
    exit 1
  fi
  livehash="$(git hash-object "$LIVE/$rel")"
  wantedhash="$(git hash-object "$SOURCE/$rel")"
  if [[ "$livehash" != "$reviewed_old" && "$livehash" != "$reviewed_current" && "$livehash" != "$wantedhash" ]]; then
    echo "ERROR: Live $rel differs from audited old/new code. Nothing deployed."
    echo "Actual Git blob hash: $livehash"
    exit 1
  fi
done
if [[ -f "$LIVE/api/v1/_smart_pabili_cod_readiness.php" ]]; then
  livehash="$(git hash-object "$LIVE/api/v1/_smart_pabili_cod_readiness.php")"
  wantedhash="$(git hash-object "$SOURCE/api/v1/_smart_pabili_cod_readiness.php")"
  if [[ "$livehash" != "$wantedhash" ]]; then
    echo "ERROR: Existing COD readiness helper is unexpected. Nothing deployed."
    exit 1
  fi
fi

for spec in \
  "admin/_sidebar.php:cebb356064a814f59a5b44f523d41ac48e03f169" \
  "admin/transaction_control.php:9a472697ca788868d5cdd9c1a2da0a0ee0637407" \
  "admin/transaction_control_api.php:a095219bce6bd14be12d2972c862df07e9df1188" \
  "admin/assets/transaction-control.js:e2d03c2733b7bc56335eedbe7180cd54451239ef" \
  "admin/assets/transaction-control.css:0f8d0a47cdde6b01543f84c9796145feb99cd9cf"; do
  rel="${spec%%:*}"
  approved_old="${spec#*:}"
  approved_current=""
  approved_previous=""
  approved_6f=""
  approved_latest=""
  case "$rel" in
    "admin/transaction_control.php")
      approved_current="38b789250fb667441a9a8e7921772767f0999867"
      approved_6f="0a2e0d52a43db8ff2e521602d4e97f4c1c6d5187" ;;
    "admin/transaction_control_api.php")
      approved_current="f9118bbed910a78b66f577a883d939c4c503a262"
      approved_previous="7d6444fed1ff735d04b71adc63872f1a39ad48f8"
      approved_6f="d117318bb21fdc156d446439358ea79419accc0c"
      approved_latest="c10b45ba501f3a88cc8f9e9183d5b976cfa6a863" ;;
    "admin/assets/transaction-control.js") approved_current="f5ddcabb07f5a68e86c9a70d9e5a2fbe2d972cbe" ;;
    "admin/assets/transaction-control.css") approved_current="527dd8532008c4487fcf7a2d6def86a405a717f4" ;;
  esac
  if [[ -f "$LIVE/$rel" ]]; then
    livehash="$(git hash-object "$LIVE/$rel")"
    wantedhash="$(git hash-object "$SOURCE/$rel")"
    if [[ "$livehash" != "$approved_old" && "$livehash" != "$approved_current" && "$livehash" != "$approved_previous" && "$livehash" != "$approved_6f" && "$livehash" != "$approved_latest" && "$livehash" != "$wantedhash" ]]; then
      echo "ERROR: Existing $rel differs from exact audited versions. Nothing deployed."
      exit 1
    fi
  fi
done

# Preserve exact prior production sources for the single TEST fund rollout.
for spec in \
  "admin/smart_pabili_test.php:5a11aff06a1c79ee833ddbc71f5b08fe396efc01" \
  "admin/_smart_pabili_test_setup.php:7c9d480b0d3310a9c3a9d773b59210fa3545c9fe" \
  "api/v1/_smart_pabili_v3.php:aa37a9f29130c808de24456324c8d90fd64ff348" \
  "api/v1/_smart_pabili_catalog_test.php:7243f6ca2c15c6a49facf488c08ff1c819adf776"; do
  rel="${spec%%:*}"
  approved_old="${spec#*:}"
  if [[ -f "$LIVE/$rel" ]]; then
    livehash="$(git hash-object "$LIVE/$rel")"
    wantedhash="$(git hash-object "$SOURCE/$rel")"
    if [[ "$livehash" != "$approved_old" && "$livehash" != "$wantedhash" ]]; then
      echo "ERROR: Existing $rel differs from exact reviewed TEST source. Nothing deployed."
      exit 1
    fi
  fi
done
if [[ -f "$LIVE/api/v1/_smart_pabili_test_fund.php" ]]; then
  livehash="$(git hash-object "$LIVE/api/v1/_smart_pabili_test_fund.php")"
  wantedhash="$(git hash-object "$SOURCE/api/v1/_smart_pabili_test_fund.php")"
  if [[ "$livehash" != "$wantedhash" ]]; then
    echo "ERROR: Unreviewed existing virtual fund helper. Nothing deployed."
    exit 1
  fi
fi

# Scoped COD and order detail changes: only replace exact reviewed baselines
# or files already identical to the target; always refuse unreviewed live edits.
for spec in \
  "api/v1/_cod_allocation_policy.php:34ac233ac76351c7e2370a871c7f09f9fe804c48" \
  "api/v1/_phase5_cod.php:71d950fbbd365b15c6882e4012cda49303c4543d" \
  "api/v1/rider/finance/index.php:b0960d7f8a3bfa7bbb54a6681fb645581f8a67c5" \
  "api/v1/customer/orders/detail.php:110b1862078fdc783e8b0a24ad5335a8c8fe3406"; do
  rel="${spec%%:*}"
  approved_old="${spec#*:}"
  if [[ -f "$LIVE/$rel" ]]; then
    livehash="$(git hash-object "$LIVE/$rel")"
    wantedhash="$(git hash-object "$SOURCE/$rel")"
    if [[ "$livehash" != "$approved_old" && "$livehash" != "$wantedhash" ]]; then
      echo "ERROR: Existing $rel differs from reviewed COD/order-detail source. Nothing deployed."
      exit 1
    fi
  fi
done
if [[ -f "$LIVE/api/v1/_order_pricing_breakdown.php" ]]; then
  livehash="$(git hash-object "$LIVE/api/v1/_order_pricing_breakdown.php")"
  wantedhash="$(git hash-object "$SOURCE/api/v1/_order_pricing_breakdown.php")"
  if [[ "$livehash" != "$wantedhash" ]]; then
    echo "ERROR: Existing pricing breakdown helper differs from reviewed code."
    exit 1
  fi
fi

if [[ -f "$LIVE/admin/_test_earnings_preview.php" ]]; then
  livehash="$(git hash-object "$LIVE/admin/_test_earnings_preview.php")"
  wantedhash="$(git hash-object "$SOURCE/admin/_test_earnings_preview.php")"
  if [[ "$livehash" != "$wantedhash" && "$livehash" != "1199a29af5ae225da23afedf409e17b48dde8832" && "$livehash" != "79b81812bf1afa13412e79f3ce275eb553e1d6cd" && "$livehash" != "36158708eeeac2ad12f8f4c144963961bcaa21cf" ]]; then
    echo "ERROR: Existing TEST preview helper differs from audited GitHub versions. Nothing deployed."
    exit 1
  fi
fi
if [[ -f "$LIVE/admin/_financial_allocation.php" ]]; then
  livehash="$(git hash-object "$LIVE/admin/_financial_allocation.php")"
  wantedhash="$(git hash-object "$SOURCE/admin/_financial_allocation.php")"
  if [[ "$livehash" != "$wantedhash" ]]; then
    echo "ERROR: Existing live finance allocation helper differs. Nothing deployed."
    exit 1
  fi
fi

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT"
REV="$(git rev-parse --short=12 HEAD)"
BACKUP="$BACKUP_ROOT/$(date -u +%Y%m%dT%H%M%SZ)-$REV"
mkdir -m 700 "$BACKUP"

# Back up all existing live destinations before changing any of them.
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
echo "AYOO guarded COD net remittance + customer fee transparency deployed from $REV; rollback backup: $BACKUP"
