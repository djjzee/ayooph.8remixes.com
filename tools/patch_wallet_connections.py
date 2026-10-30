from pathlib import Path

root = Path(__file__).resolve().parent.parent
changes = {}
def patch(path, old, new):
    text = changes.get(path, (root / path).read_text(encoding='utf-8'))
    if old not in text:
        raise RuntimeError(f'Missing expected source in {path}: {old[:80]}')
    changes[path] = text.replace(old, new, 1)

patch('api/v1/orders/create.php', "['cod','gcash']", "['cod','gcash','wallet']")
patch('api/v1/orders/create.php', "$paymentStatus=$paymentMethod==='gcash'?'pending':'unpaid';", "$paymentStatus=$paymentMethod==='wallet'?'paid':($paymentMethod==='gcash'?'pending':'unpaid');")
patch('api/v1/orders/create.php', ' $pdo->beginTransaction();', " if($paymentMethod==='wallet')ayooWalletSync($pdo,(int)$user['id']);\n $pdo->beginTransaction();")
patch('api/v1/orders/create.php', '$orderId=(int)$pdo->lastInsertId();', "$orderId=(int)$pdo->lastInsertId();\n if($paymentMethod==='wallet')ayooWalletCharge($pdo,(int)$user['id'],'order',$orderId,(int)round($total*100));")
patch('api/v1/browser/checkout.php', "if ($paymentMethod !== 'cod')", "if (!in_array($paymentMethod,['cod','wallet'],true))")
patch('api/v1/browser/checkout.php', '    $pdo->beginTransaction();', "    if($paymentMethod==='wallet')ayooWalletSync($pdo,(int)$user['id']);\n    $pdo->beginTransaction();")
patch('api/v1/browser/checkout.php', "VALUES (?,?,?,'pending','cod','unpaid',", "VALUES (?,?,?,'pending',?,?,")
patch('api/v1/browser/checkout.php', "$orderNo,(int)$user['id'],$g['vendor_id'],$g['subtotal']", "$orderNo,(int)$user['id'],$g['vendor_id'],$paymentMethod,$paymentMethod==='wallet'?'paid':'unpaid',$g['subtotal']")
patch('api/v1/browser/checkout.php', '        $orderId=(int)$pdo->lastInsertId();', "        $orderId=(int)$pdo->lastInsertId();\n        if($paymentMethod==='wallet')ayooWalletCharge($pdo,(int)$user['id'],'order',$orderId,(int)round($total*100));")
patch('api/v1/browser/checkout.php', "'payment_method'=>'cod','payment_status'=>'unpaid'", "'payment_method'=>$paymentMethod,'payment_status'=>$paymentMethod==='wallet'?'paid':'unpaid'")
patch('api/v1/browser/checkout.php', 'COD muna ang available payment option sa browser checkout.', 'Choose COD or AYOO Pay for this checkout.')
patch('api/v1/customer/orders/edit.php', " $pdo->prepare('DELETE FROM order_items WHERE order_id=?')", " if($o['payment_method']==='wallet')ayooWalletAdjustCharge($pdo,(int)$user['id'],(int)$o['id'],(int)round(($total-(float)$o['total'])*100));\n $pdo->prepare('DELETE FROM order_items WHERE order_id=?')")
patch('api/v1/rider/pharmacy/status.php', "$pdo->commit();", "ayooWalletSettle($pdo,'pharmacy',$id);$pdo->commit();")
patch('assets/landing.js', "cod:{label:'Cash on Delivery'", "wallet:{label:'AYOO Pay',short:'AYOO Pay',description:'Pay from your AYOO Pay balance. No transaction fee.',icon:null},\n    cod:{label:'Cash on Delivery'")
patch('assets/landing.js', "const methods=['cod','qrph'", "const methods=['wallet','cod','qrph'")
patch('assets/landing.js', "if(state.selectedPayment==='cod'){await submitCheckout();return;}", "if(['cod','wallet'].includes(state.selectedPayment)){await submitCheckout();return;}")
patch('assets/landing.js', "payment_method:'cod'", "payment_method:state.selectedPayment==='wallet'?'wallet':'cod'")
patch('assets/landing.js', '  async function startCheckout(){', '''  const walletLink=document.getElementById('customerWallet');
  if(walletLink)walletLink.onclick=async()=>{
    if(!authToken()){openCheckout();renderCustomerWalletLogin();return;}
    try{const j=await jsonPost('/api/v1/wallet/handoff.php',{},authToken());location.href=j.data.url;}catch(e){alert(e.message);}
  };
  function renderCustomerWalletLogin(){
    $('#checkoutContent').innerHTML='<div class="checkout-head"><span>AYOO PAY</span><h2>Sign in to your wallet</h2><p>Use your Customer app account.</p></div><form id="walletLoginForm" class="register-form"><label>Email or mobile number<input name="identifier" autocomplete="username" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><p id="walletLoginError" class="register-error"></p><button class="checkout-primary" type="submit">Open AYOO Pay</button></form>';
    $('#walletLoginForm').onsubmit=async e=>{e.preventDefault();const form=e.currentTarget,button=form.querySelector('button');button.disabled=true;try{const login=await jsonPost('/api/v1/auth/login.php',Object.fromEntries(new FormData(form)));localStorage.setItem('ayoo_customer_token',login.data.token);const handoff=await jsonPost('/api/v1/wallet/handoff.php',{},login.data.token);location.href=handoff.data.url;}catch(error){$('#walletLoginError').textContent=error.message;button.disabled=false;}};
  }
  async function startCheckout(){''')
patch('vendor/index.php', '<nav>', '<nav><a class="btn secondary" href="wallet.php">AYOO Pay</a>')
patch('rider/index.php', '<nav aria-label="Rider navigation">', '<nav aria-label="Rider navigation"><a class="secondary" href="wallet.php">AYOO Pay</a>')
patch('index.php', '<a href="/rider/">Rider</a>', '<a href="/rider/">Rider</a>\n      <button type="button" id="customerWallet">AYOO Pay</button>')
for path, text in changes.items():
    (root / path).write_text(text, encoding='utf-8', newline='\n')
print('Wallet checkout and portal links patched.')
