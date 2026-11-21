#!/usr/bin/env bash
set -Eeuo pipefail
bash -n deployment/deploy-admin-environment-nav.sh
python3 - <<'PY'
import pathlib,re,subprocess
script=pathlib.Path('deployment/deploy-admin-environment-nav.sh').read_text()
cpanel=pathlib.Path('.cpanel.yml').read_text()
assert '/bin/bash deployment/deploy-admin-environment-nav.sh' in cpanel, 'Admin deploy task missing'
assert '/bin/bash deployment/deploy-pabili-cart-merchant-qr.sh' in cpanel, 'Reviewed merchant QR task must be enabled'
assert cpanel.index('deploy-admin-environment-nav.sh') < cpanel.index('deploy-pabili-cart-merchant-qr.sh'), 'Admin dependencies must deploy before merchant QR changes'
assert '/bin/bash deployment/deploy-rider-cash-advance.sh' not in cpanel, 'Superseded Rider SHA script cannot run with latest PHP source'
block=re.search(r'declare -A EXPECTED_NEW=\((.*?)\)\s*# Previous reviewed',script,re.S)
assert block, 'Missing SHA manifest'
manifest=dict(re.findall(r'\["([^"]+)"\]="([a-f0-9]{40})"',block.group(1)))
expected={
    'admin/database_switch.php','admin/_sidebar.php','admin/transaction_control.php',
    'admin/transaction_control_api.php','admin/integrations.php',
    'admin/assets/transaction-control.js','admin/smart_pabili_test.php'
}
assert set(manifest)==expected, f'Unexpected scoped deploy files: {set(manifest)^expected}'
for path,sha in manifest.items():
    actual=subprocess.check_output(['git','hash-object',path],text=True).strip()
    assert actual==sha,f'{path}: source SHA drift {actual} != reviewed {sha}'
assert 'EXPECTED_OLD' in script and 'APPROVED_PREVIOUS' in script, 'Must fail closed on unknown live edits'
assert 'trap rollback ERR' in script, 'Must restore live PHP files on copy failure'
assert 'php -l "$src"' in script, 'Must lint PHP sources before changing live files'
assert 'all_current' in script, 'Must be idempotent'
for forbidden in ('mysql -','mysqldump','DROP TABLE','TRUNCATE','PAYMONGO_LIVE_SECRET_KEY','ayooPaymentWriteMode('):
    assert forbidden not in script, f'Forbidden finance or credential side effect: {forbidden}'
print('Verified seven reviewed LIVE-only Admin PHP/JS files, rollback and no-SQL deployment safety.')
PY
