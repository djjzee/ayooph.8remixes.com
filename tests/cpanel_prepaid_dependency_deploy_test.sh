#!/usr/bin/env bash
set -Eeuo pipefail
bash -n deployment/deploy-prepaid-adjustment-dependency.sh
python3 - <<'PY'
from pathlib import Path
import subprocess
script=Path("deployment/deploy-prepaid-adjustment-dependency.sh").read_text()
cpanel=Path(".cpanel.yml").read_text()
helper="api/v1/_smart_pabili_prepaid_adjustment.php"
sha=subprocess.check_output(["git","hash-object",helper],text=True).strip()
assert sha=="601e493392560c19d354a076a93282fb8ab09774", "helper source changed since financial review"
assert f'EXPECTED_SHA="{sha}"' in script, "server deployment source not pinned"
assert "php -l" in script and "mv " in script and "trap cleanup EXIT" in script, "missing lint/atomic copy/cleanup"
assert "live helper differs from reviewed SHA" in script, "must fail-closed on unknown existing files"
dep="deployment/deploy-prepaid-adjustment-dependency.sh"
nav="deployment/deploy-admin-environment-nav.sh"
merchant="deployment/deploy-pabili-cart-merchant-qr.sh"
assert all(f"/bin/bash {n}" in cpanel for n in (dep,nav,merchant))
assert cpanel.index(dep)<cpanel.index(nav)<cpanel.index(merchant), "dependency must arrive before its dependents"
assert "/bin/bash deployment/deploy-rider-cash-advance.sh" not in cpanel, "Obsolete cash-advance source hashes must not break current deployment"
payment=Path("api/v1/_smart_pabili_v3_payments.php").read_text()
assert "_smart_pabili_prepaid_adjustment.php" in payment.splitlines()[2], "payment file no longer requires helper here"
for forbidden in ("DELETE FROM","TRUNCATE","DROP TABLE","PAYMONGO_LIVE_SECRET_KEY","UPDATE orders","ayooPaymentWriteMode"):
    assert forbidden not in script, "dependency deploy may not touch real money, SQL or provider settings"
print("Verified exact helper SHA, cPanel task order and fail-closed safe installation.")
PY
