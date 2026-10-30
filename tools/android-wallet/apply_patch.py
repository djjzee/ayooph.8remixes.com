from pathlib import Path
import json
import shutil
import sys
import difflib
from datetime import datetime

workspace=Path(__file__).resolve().parents[2]
android_root=Path('C:/Users/Jonathan Castillo/AndroidStudioProjects')
projects={'customer':('Ayoocustomerapp','com.jcdevstudio.ayoocustomerapp','AyooCustomerApp.kt'),
          'vendor':('Ayoovendorapp','com.jcdevstudio.ayoovendorapp','AyooVendorApp.kt'),
          'rider':('Ayooriderapp','com.jcdevstudio.ayooriderapp','AyooRiderApp.kt')}
template=(Path(__file__).parent/'WalletLaunchButton.kt.template').read_text(encoding='utf-8')
edits={}
for role,(project,package,main) in projects.items():
    project_root=(android_root/project).resolve()
    ui=(project_root/'app/src/main/java'/Path(*package.split('.'))/'ui').resolve()
    if not ui.is_relative_to(project_root): raise RuntimeError('Unexpected project path')
    path=ui/main
    text=path.read_text(encoding='utf-8')
    if 'WalletLaunchButton(' in text: raise RuntimeError(f'{project} already has a wallet patch; inspect before reapplying')
    if role=='customer':
        old='    private val session = SessionManager(appContext)'
        if old not in text:raise RuntimeError('Customer session marker missing')
        text=text.replace(old,old+'\n    val walletAuthToken: String? get() = session.token',1)
        start=text.index('private fun AccountScreen(state: AyooState) {')
        position=text.index('        item {',start)
        text=text[:position]+'        item { WalletLaunchButton(state.walletAuthToken) }\n'+text[position:]
        old='                if (paymentMethod == "gcash") {'
        replacement='''                OutlinedButton(onClick = { paymentMethod = "wallet"; error = null }, modifier = Modifier.fillMaxWidth()) {
                    Text(if (paymentMethod == "wallet") "✓ AYOO Pay" else "AYOO Pay")
                }
                if (paymentMethod == "wallet") Text("Pay from AYOO Pay. AYOO covers transaction fees.", color = MidGray, fontSize = 11.sp)
                if (paymentMethod == "gcash") {'''
        if old not in text:raise RuntimeError('Customer payment selector missing')
        text=text.replace(old,replacement,1)
        p=ui/'PabiliStage3Screens.kt';s=p.read_text(encoding='utf-8');old='listOf("cod" to "Cash on delivery", "gcash" to "GCash")'
        if old not in s:raise RuntimeError('Pabili payment selector missing')
        edits[p]=s.replace(old,'listOf("wallet" to "AYOO Pay", "cod" to "Cash on delivery", "gcash" to "GCash")',1)
        p=ui/'PharmacyStage4Screens.kt';s=p.read_text(encoding='utf-8');old='            if (payment == "gcash") Text('
        if old not in s:raise RuntimeError('Pharmacy payment selector missing')
        edits[p]=s.replace(old,'            OutlinedButton(onClick = { payment = "wallet" }, modifier = Modifier.fillMaxWidth()) { Text(if (payment == "wallet") "✓ AYOO Pay" else "AYOO Pay") }\n'+old,1)
    else:
        start=text.index('private fun AccountScreen(' if role=='vendor' else 'private fun RiderAccountScreen(')
        lazy=text.index('    LazyColumn(',start)
        position=text.index('        item {',lazy)
        text=text[:position]+'        item { WalletLaunchButton(session.token) }\n'+text[position:]
    edits[path]=text
    edits[ui/'WalletLaunchButton.kt']=template.replace('__PACKAGE__',package)

if '--check' in sys.argv:
    diffs=[]
    for path,text in edits.items():
        original=path.read_text(encoding='utf-8') if path.exists() else ''
        diffs.extend(difflib.unified_diff(original.splitlines(True),text.splitlines(True),fromfile=str(path),tofile=str(path)))
    (Path(__file__).parent/'review.patch').write_text(''.join(diffs),encoding='utf-8')
    print('Validated 8 Android file changes. Review saved in tools/android-wallet/review.patch. No Android files changed.')
    raise SystemExit(0)
backup=workspace/'storage/private/android-wallet-backups'/datetime.now().strftime('%Y%m%d_%H%M%S')
backup.mkdir(parents=True,exist_ok=True)
manifest=[]
for path,text in edits.items():
    path=path.resolve()
    if not any(path.is_relative_to((android_root/p[0]).resolve()) for p in projects.values()):raise RuntimeError('Write escaped the three named Android projects')
    if path.exists():
        dest=backup/path.relative_to(android_root);dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest)
    manifest.append(str(path))
for path,text in edits.items():path.write_text(text,encoding='utf-8',newline='\n')
(backup/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
print('Patched Customer, Vendor and Rider apps with AYOO Pay. Original edited files backed up in the AYOO workspace.')
