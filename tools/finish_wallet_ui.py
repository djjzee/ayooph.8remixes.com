from pathlib import Path
root=Path(__file__).resolve().parent.parent
p=root/'wallet/index.php'
s=p.read_text(encoding='utf-8')
old='</header><span class="eyebrow">'
new='</header><?php if($user):?><form method="post" action="logout.php" style="text-align:right;margin-bottom:20px"><input type="hidden" name="csrf" value="<?=walletH((string)$_SESSION[\'wallet_csrf\'])?>"><button class="text-button" type="submit">Sign out of wallet</button></form><?php endif;?><span class="eyebrow">'
if old not in s:raise RuntimeError('Wallet header marker missing')
s=s.replace(old,new,1)
s=s.replace('Your money, your next move','Your money, your next move')
p.write_text(s,encoding='utf-8',newline='\n')
print('Wallet sign-out control added.')
