from pathlib import Path
import json, subprocess, re
root=Path(__file__).resolve().parents[1]
sql=(root/'database/035_phase1_admin_financial_settings.sql').read_text()
assert sql.count('CREATE TABLE IF NOT EXISTS') == 2
assert len(re.findall(r"\('[a-z_]+', '[^']+', '[a-z]+', '[^']+'\)",sql))==28
assert not re.search(r'(?im)^\s*(?:DROP|DELETE|TRUNCATE|ALTER|UPDATE)\s+',sql)
assert '`setting_key` varchar(100) NOT NULL' in sql and 'PRIMARY KEY (`setting_key`)' in sql
assert 'effective_at_utc' in sql and 'changed_at_utc' in sql
s=(root/'admin/_phase1_settings.php').read_text()
assert "['master','ceo']" in s and "settings.view" in s
assert 'admin_audit_logs' in s and 'beginTransaction()' in s and 'rollBack()' in s
assert 'automatic_real_money_payout' in (root/'api/v1/_phase1_financial.php').read_text()
assert 'phase1.financial_settings.saved' in s
s=(root/'admin/phase1_simulate.php').read_text()
assert 'verifyCsrf()' in s and 'requireAdminPermission' in s
assert not re.search(r'\b(?:INSERT|UPDATE|DELETE|DROP|TRUNCATE)\b',s,re.I)
for dest in ('api/v1/orders/create.php','api/v1/_pricing.php','api/v1/_wallet.php'):
 assert 'ayooPhase1' not in (root/dest).read_text()
print('PASS migration idempotency/static safety and phase isolation')
