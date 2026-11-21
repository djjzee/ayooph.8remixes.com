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
for path, sha in new.items():
    actual = subprocess.check_output(["git", "hash-object", path], text=True).strip()
    assert actual == sha, f"Unreviewed live source for {path}: {actual}"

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
