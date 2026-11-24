#!/usr/bin/env python3
"""Regression test for exact allowlisted historic hashes in cPanel deploy script."""
from pathlib import Path
import re
import subprocess

script = Path("deployment/deploy-rider-cash-advance.sh").read_text()
subprocess.run(["bash", "-n", "deployment/deploy-rider-cash-advance.sh"], check=True)

def values(name):
    match = re.search(r"declare -A " + re.escape(name) + r"=\(\s*(.*?)\s*\)", script, re.S)
    assert match, name
    entries = re.findall(r'\["([^"]+)"\]="([^"]+)"', match.group(1))
    assert len(entries) == len({key for key, _ in entries}), f"{name}: duplicate keys would silently overwrite approved hashes"
    return dict(entries)

new = values("EXPECTED_NEW")
old = values("EXPECTED_OLD")
prev = values("PREVIOUS_REVIEWED")
assert len(new) == 15 and set(new) == set(old), "Source deployment scope must remain unchanged"
# The Rider cash-advance script is a historical, fixed-SHA installer. Four
# of its inputs now have an independently reviewed QR/merchant-only update.
# The old installer must NEVER silently accept those new files; deployment
# of the new release uses its own separately SHA-pinned seven-file script.
superseded = {
    "api/v1/_smart_pabili_qrph.php": "f4d4e5cba4e052e02e43f5e03c90313337f4fd57",
    "api/v1/_smart_pabili_v3.php": "fdc650929d9fdc6c1d07b4b50df0c757c768e2a2",
    "api/v1/_smart_pabili_v2.php": "0d703956d6d78ff9dbed5849afe06da6ed1fe7c5",
    "api/v1/_smart_pabili_v3_orders.php": "7eea95f6ae2dadc11a2c885cc752cef84894c0e4",
    "api/v1/_smart_pabili_v3_proofs.php": "0e2b040dcae806f14d4ad9745cdd545732eef187",
    "api/v1/_smart_pabili_v3_payments.php": "aa03999fb7d1bf09f5108350ab8b1bef843b1c3b",
    "admin/smart_pabili_v3.php": "60ac9f31b7d018a8fb33ed1a66301698502523a7",
    "api/v1/orders/purchase.php": "86e82694537899b0ab91733e369f2c1236a82cb7",
}
modern = Path("deployment/deploy-pabili-cart-merchant-qr.sh").read_text()
bicycle = Path("deployment/deploy-bicycle-riders.sh").read_text()
for path, sha in new.items():
    actual = subprocess.check_output(["git", "hash-object", path], text=True).strip()
    if path == "admin/actions.php":
        assert actual == "5648a11b0c4ef45295b578c02d8440105ed27d43"
        assert f'["{path}"]="{sha}"' in bicycle and f'["{path}"]="{actual}"' in bicycle
    elif path in superseded:
        assert actual == superseded[path], f"Unreviewed superseding merchant QR version for {path}: {actual}"
        assert f'["{path}"]="{sha}"' in modern, f"Historic baseline not accepted by newer scoped installer: {path}"
        assert f'["{path}"]="{actual}"' in modern, f"New rollout source not SHA-pinned: {path}"
    else:
        assert actual == sha, f"Unreviewed original source for {path}: {actual}"

for path, value in prev.items():
    tokens = value.split()
    assert tokens and all(re.fullmatch("[0-9a-f]{40}", h) for h in tokens), path
    assert len(tokens) == len(set(tokens)), path

target = "api/v1/rider/orders/status.php"
observed = "897b4b93931017ad5b3cf0e1eb00593b4b4f42fb"
assert observed in prev[target].split(), "The actual Namecheap live blob must remain an exact reviewed SHA"
assert "200dbee48c1e7653ed9ade09735d6e0a5e9a8ade" in prev[target].split(), "Other approved baseline still accepted"
assert '== *" ${LIVE_HASH[$rel]} "*' in script, "Enforce whole-hash token equality, not substring or bypass"
assert "source file changed since review" in script, "Keep pinning new source SHA"
assert "unknown" not in script or "ERROR: live" in script, "Keep fail-closed live preflight"
assert "trap rollback ERR" in script and "php -l" in script, "Keep rollback and PHP lint"
print("Verified exact old SHA 897b4b, all historical approved SHA lists, unchanged source manifest and rollback.")
