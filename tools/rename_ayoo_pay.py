from pathlib import Path
import sys
import json
import shutil
from datetime import datetime

root=Path(__file__).resolve().parent.parent
replacements={'AYOO Wallet':'AYOO Pay','AYOO WALLET':'AYOO PAY','Ayoo Wallet':'Ayoo Pay','AYOO wallet':'AYOO Pay','ayoo wallet':'AYOO Pay'}
def branded(text):
    for old,new in replacements.items():text=text.replace(old,new)
    return text

if '--android' in sys.argv:
    base=Path('C:/Users/Jonathan Castillo/AndroidStudioProjects')
    targets=[]
    for name in ['Ayoocustomerapp','Ayoovendorapp','Ayooriderapp']:
        project=(base/name).resolve()
        for path in (project/'app/src/main/java').rglob('*.kt'):
            resolved=path.resolve()
            if not resolved.is_relative_to(project):raise RuntimeError('Android target escaped its project')
            before=path.read_text(encoding='utf-8');after=branded(before)
            if before!=after:targets.append((path,after))
    backup=root/'storage/private/android-pay-rename'/datetime.now().strftime('%Y%m%d_%H%M%S')
    backup.mkdir(parents=True,exist_ok=True)
    for path,after in targets:
        dest=backup/path.relative_to(base);dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest)
        path.write_text(after,encoding='utf-8',newline='\n')
    print(f'Renamed visible AYOO branding in {len(targets)} Android files. Originals backed up.')
else:
    targets=[]
    for directory in ['api','admin','vendor','rider','wallet','assets']:
        targets.extend(p for p in (root/directory).rglob('*') if p.suffix in ['.php','.js','.md'])
    targets.extend([root/'index.php',root/'tools/android-wallet/WalletLaunchButton.kt.template'])
    targets.extend(p for p in (root/'tools').rglob('*') if p.suffix in ['.py','.php'] and p.name != 'rename_ayoo_pay.py')
    count=0
    for path in targets:
        before=path.read_text(encoding='utf-8');after=branded(before)
        if before!=after:path.write_text(after,encoding='utf-8',newline='\n');count+=1
    # Refresh cached interface assets without changing routes or payment codes.
    for relative,old,new in [('index.php','/assets/landing.js?v=9.1','/assets/landing.js?v=pay-9.1'),('wallet/index.php','wallet.js?v=1','wallet.js?v=2'),('rider/index.php','assets/rider.js?v=1','assets/rider.js?v=2'),('vendor/index.php','assets/vendor.js?v=8','assets/vendor.js?v=pay-9')]:
        path=root/relative;text=path.read_text(encoding='utf-8');path.write_text(text.replace(old,new),encoding='utf-8',newline='\n')
    print(f'Renamed visible AYOO branding in {count} website/template files. Internal identifiers and balances preserved.')
