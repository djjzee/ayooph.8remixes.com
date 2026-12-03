#!/usr/bin/env python3
"""AYOO cPanel deployment guard update for reviewed commit 15b88a3.

Safe: changes only local deployment configuration/scripts. No server, DB,
wallet, live transfers, Git history or GitHub operations are performed.
Default mode is check-only. Run with --apply after reading the output.
"""
from __future__ import annotations
import argparse
import hashlib
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

BASE_COMMIT = "15b88a34d058245fc39018275260a4367ba85c60"
REPO_DEFAULT = r"C:\Users\Jonathan Castillo\ayooph.8remixes.com"
CPANEL = Path(".cpanel.yml")
OLD_DEPLOY = Path("deployment/deploy-pabili-cart-merchant-qr.sh")
NEW_DEPLOY = Path("deployment/deploy-personal-gcash-qr.sh")
ORIGINAL_GIT_BLOBS = {
    str(CPANEL): "7150c7c78e2e1922accc65fabc95e3d859840ddc",
    str(OLD_DEPLOY): "54b5058e3826f15c80424fb81cf19b152318bc5c",
}
# Exact Git blob SHA-1 identifiers for the already reviewed QR release.
PREVIOUS_AND_CURRENT = {
    "api/v1/_smart_pabili_qrph.php": (
        "f4d4e5cba4e052e02e43f5e03c90313337f4fd57",
        "82774a3c9f9107154d9ae3509aa633d2a957c266",
    ),
    "api/v1/_smart_pabili_v3_payments.php": (
        "02f299bde4fc7e1869c008369491aacd41e1b4a8",
        "a7656b0550fbccde991a2da8a4b5867169853392",
    ),
    "api/v1/_smart_pabili_v3.php": (
        "b26bb24311dc5d38949e9fa4d83c994b1acde8bb",
        "3648f1899159b05e4f62669e2866a9f07d0d94d1",
    ),
    "api/v1/orders/purchase.php": (
        "f0a5260f6de337bb169dfa513c1731d799964c42",
        "507cbf9b2f03f2bc82edaf56e0761302d8e7cf69",
    ),
}
NEW_SOURCE_BLOBS = {
    "api/v1/_smart_pabili_personal_qr.php": "ac68533e20c089f19dc647dfd7f85eaee7e4f1f4",
    "admin/ayoo_personal_gcash_qr.php": "0abc80c64a5d178de2e9a8441ab3e9836b984b7c",
}

def git_sha(path: Path) -> str:
    data = path.read_bytes().replace(b"\r\n", b"\n")
    return hashlib.sha1(f"blob {len(data)}\0".encode() + data).hexdigest()

def write_lf(path: Path, data: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8", newline="\n") as f:
        f.write(data)

def exact_once(source: str, old: str, replacement: str, reason: str) -> str:
    count = source.count(old)
    if count != 1:
        raise RuntimeError(f"STOP: {reason}; expected one match, found {count}.")
    return source.replace(old, replacement, 1)

def make_patches(root: Path):
    cpanel = (root / CPANEL).read_text(encoding="utf-8").replace("\r\n", "\n")
    deploy = (root / OLD_DEPLOY).read_text(encoding="utf-8").replace("\r\n", "\n")
    # New PHP helper MUST be installed before updating V3 code that requires it.
    task = "    - /bin/bash deployment/deploy-pabili-cart-merchant-qr.sh"
    cpanel = exact_once(cpanel, task,
        "    - /bin/bash deployment/deploy-personal-gcash-qr.sh\n" + task,
        "cPanel deployment task")
    pre, sep, post = deploy.partition("declare -A EXPECTED_NEW=(")
    if not sep: raise RuntimeError("STOP: Cannot find EXPECTED_NEW hash guard.")
    hashes, sep2, rest = post.partition("\n)\n# Previously reviewed")
    if not sep2: raise RuntimeError("STOP: Cannot isolate EXPECTED_NEW block.")
    for path, (old_sha, new_sha) in PREVIOUS_AND_CURRENT.items():
        hashes = exact_once(hashes, f'["{path}"]="{old_sha}"',
            f'["{path}"]="{new_sha}"', path + " expected hash")
    deploy = pre + sep + hashes + sep2 + rest
    prior_lines = '\n'.join(
        f' ["{p}"]="{old}"' for p, (old, new) in PREVIOUS_AND_CURRENT.items()
    )
    guard = """# Reviewed source hashes from the last successfully deployed 9243bb6
# are still accepted as LIVE baselines during the 15b88a3 QR code upgrade.
# No unknown LIVE SHA is permitted by this addition.
declare -A APPROVED_PERSONAL_GCASH_BASELINE=(
""" + prior_lines + "\n)\n"
    deploy = exact_once(deploy, "all_current=true\n",
            guard + "all_current=true\n", "baseline guard placement")
    deploy = exact_once(deploy,
            '|| "$sha" == "${APPROVED_COD_DIAGNOSTICS[$rel]:-}"',
            '|| "$sha" == "${APPROVED_COD_DIAGNOSTICS[$rel]:-}" || "$sha" == "${APPROVED_PERSONAL_GCASH_BASELINE[$rel]:-}"',
            "LIVE baseline allowlist")
    # This script handles only two new dependencies. The existing audited
    # checkout script still checks/copies the 29 existing website files.
    shell = r'''#!/usr/bin/env bash
# AYOO 15b88a3: install vetted personal GCash QR dependency before V3 rollout.
# Code-only, NO SQL, NO wallet outgoing calls and NO configuration toggles.
set -Eeuo pipefail
umask 077
ROOT="$(pwd -P)"
EXPECTED_ROOT="/home/vremetxe/repositories/ayooph.8remixes.com"
LIVE="/home/vremetxe/ayooph.8remixes.com"
BACKUPS="/home/vremetxe/ayoo-deploy-backups"
[[ "$ROOT" == "$EXPECTED_ROOT" && "$ROOT" != "$LIVE" ]] || { echo "ERROR: Unexpected source root"; exit 1; }
[[ -d "$LIVE/api/v1" && -d "$LIVE/admin" && ! -L "$LIVE/api/v1" && ! -L "$LIVE/admin" ]] || { echo "ERROR: Unexpected live site layout"; exit 1; }
command -v git >/dev/null
command -v php >/dev/null
# These Git blob hashes bind the script to the reviewed, exact QR implementation.
declare -A EXPECTED=(
 ["api/v1/_smart_pabili_personal_qr.php"]="ac68533e20c089f19dc647dfd7f85eaee7e4f1f4"
 ["admin/ayoo_personal_gcash_qr.php"]="0abc80c64a5d178de2e9a8441ab3e9836b984b7c"
 ["api/v1/_smart_pabili_qrph.php"]="82774a3c9f9107154d9ae3509aa633d2a957c266"
 ["api/v1/_smart_pabili_v3.php"]="3648f1899159b05e4f62669e2866a9f07d0d94d1"
 ["api/v1/_smart_pabili_v3_payments.php"]="a7656b0550fbccde991a2da8a4b5867169853392"
 ["api/v1/orders/purchase.php"]="507cbf9b2f03f2bc82edaf56e0761302d8e7cf69"
)
FILES=("api/v1/_smart_pabili_personal_qr.php" "admin/ayoo_personal_gcash_qr.php")
for rel in "${!EXPECTED[@]}"; do
 src="$ROOT/$rel"
 [[ -f "$src" && ! -L "$src" ]] || { echo "ERROR: source missing: $rel"; exit 1; }
 [[ "$(git hash-object "$src")" == "${EXPECTED[$rel]}" ]] || { echo "ERROR: source changed without approval: $rel"; exit 1; }
 php -l "$src" >/dev/null || { echo "ERROR: PHP syntax failure: $rel"; exit 1; }
done
php "$ROOT/tests/ayoo_personal_gcash_approved_qr_test.php" >/dev/null || { echo "ERROR: personal QR offline test failed"; exit 1; }
# Fail closed on any pre-existing unknown file BEFORE writing to webroot.
all_current=true
for rel in "${FILES[@]}"; do
 dest="$LIVE/$rel"
 [[ ! -L "$dest" ]] || { echo "ERROR: unsafe symlink: $rel"; exit 1; }
 if [[ -e "$dest" ]]; then
  [[ -f "$dest" && "$(git hash-object "$dest")" == "${EXPECTED[$rel]}" ]] || { echo "ERROR: unknown live file: $rel"; exit 1; }
 else
  all_current=false
 fi
done
if [[ "$all_current" == true ]]; then echo "SUCCESS: AYOO personal QR helper and Admin page already installed"; exit 0; fi
[[ ! -e "$BACKUPS" || ( -d "$BACKUPS" && ! -L "$BACKUPS" ) ]] || { echo "ERROR: unsafe backup location"; exit 1; }
mkdir -p "$BACKUPS"
chmod 0700 "$BACKUPS"
created=()
rollback() {
 echo "ERROR: Personal QR helper staging failed; removing only newly created files"
 for rel in "${created[@]}"; do rm -f -- "$LIVE/$rel" || true; done
}
trap rollback ERR
for rel in "${FILES[@]}"; do
 dest="$LIVE/$rel"
 if [[ -f "$dest" ]]; then continue; fi
 temp="$(mktemp "$dest.deploy.XXXXXXXX")"
 cp -- "$ROOT/$rel" "$temp"
 chmod 0644 "$temp"
 php -l "$temp" >/dev/null
 [[ "$(git hash-object "$temp")" == "${EXPECTED[$rel]}" ]]
 mv -f -- "$temp" "$dest"
 created+=("$rel")
 [[ "$(git hash-object "$dest")" == "${EXPECTED[$rel]}" ]]
done
trap - ERR
echo "SUCCESS: personal GCash QR support files installed; outgoing payment NOT activated."
echo "SQL migration remains separate. No PayMongo funds were touched."
'''
    return {CPANEL: cpanel, OLD_DEPLOY: deploy, NEW_DEPLOY: shell}

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--web-root", default=REPO_DEFAULT)
    p.add_argument("--apply", action="store_true")
    args = p.parse_args()
    root = Path(args.web_root).resolve()
    print("AYOO cPanel deploy fix for commit 15b88a3")
    print("Website:", root)
    print("Mode:", "APPLY" if args.apply else "CHECK ONLY")
    if not root.is_dir(): sys.exit("STOP: Website repository path not found. No files changed.")
    try:
        head = subprocess.check_output(["git", "-C", str(root), "rev-parse", "HEAD"], text=True, stderr=subprocess.STDOUT).strip()
        if head != BASE_COMMIT: raise RuntimeError(f"STOP: Expected website HEAD {BASE_COMMIT}, got {head}. No changes made.")
        for path, sha in ORIGINAL_GIT_BLOBS.items():
            f = root / path
            if not f.is_file(): raise RuntimeError(f"STOP: Missing {path}")
            actual = git_sha(f)
            if actual != sha: raise RuntimeError(f"STOP: {path} changed; expected {sha}, found {actual}. Review first.")
        for path, (_, sha) in PREVIOUS_AND_CURRENT.items():
            f = root / path
            if not f.is_file() or git_sha(f) != sha: raise RuntimeError(f"STOP: Patched source mismatch: {path}. No changes made.")
        for path, sha in NEW_SOURCE_BLOBS.items():
            f = root / path
            if not f.is_file() or git_sha(f) != sha: raise RuntimeError(f"STOP: Added personal QR source mismatch: {path}. No changes made.")
        if (root / NEW_DEPLOY).exists(): raise RuntimeError(f"STOP: {NEW_DEPLOY} already exists; no overwrite.")
        changes = make_patches(root)
        print("Pre-flight PASS. Prepared 3 deployment files:")
        for path in changes: print(" -", path)
        print("No PHP, database, wallet or APK source is changed by this fix.")
        if not args.apply:
            print("CHECK ONLY: No files changed. To apply, run the same command with --apply.")
            return
        backup = Path(tempfile.mkdtemp(prefix="ayoo-cpanel-originals-"))
        for path in [CPANEL, OLD_DEPLOY]:
            dst = backup / path
            dst.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(root / path, dst)
        print("Original deployment files saved OUTSIDE the repo:", backup)
        try:
            for path, body in changes.items(): write_lf(root / path, body)
        except BaseException:
            for path in [CPANEL, OLD_DEPLOY]: shutil.copy2(backup / path, root / path)
            if (root / NEW_DEPLOY).exists(): (root / NEW_DEPLOY).unlink()
            raise
        print("DEPLOYMENT CONFIG PATCH APPLIED LOCALLY.")
        print("Next: review the 3 deployment files and commit/push ONLY those files via GitHub Desktop.")
        print("Do NOT run the scripts from Windows. Namecheap cPanel invokes them on approved deployment.")
        print("Do NOT trigger a real GCash payment; PayMongo P2P reconciliation remains unverified.")
    except (RuntimeError, OSError, subprocess.CalledProcessError) as e:
        sys.exit(str(e))
if __name__ == "__main__": main()
