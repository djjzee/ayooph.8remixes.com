from pathlib import Path
root=Path(__file__).resolve().parent.parent
changes={}
def patch(path,old,new):
    text=changes.get(path,(root/path).read_text(encoding='utf-8'))
    if old not in text: raise RuntimeError(f'Missing source: {path}: {old[:70]}')
    changes[path]=text.replace(old,new,1)
for path in ['api/v1/pabili/create.php','api/v1/pharmacy/create.php','api/v1/pharmacy/accept_quote.php','api/v1/pabili/cancel.php','api/v1/rider/pabili/purchase.php']:
    patch(path,'declare(strict_types=1);',"declare(strict_types=1);\nrequire_once "+("dirname(__DIR__,2)" if '/rider/' in path else 'dirname(__DIR__)')+".'/_wallet.php';")
for path in ['api/v1/pabili/create.php','api/v1/pharmacy/create.php']:
    patch(path,"['cod','gcash']","['cod','gcash','wallet']")
patch('api/v1/pabili/create.php',"$paymentStatus=$payment==='gcash'?'pending':'unpaid';","$paymentStatus=$payment==='wallet'?'paid':($payment==='gcash'?'pending':'unpaid');")
patch('api/v1/pabili/create.php','$id=(int)$pdo->lastInsertId();',"$id=(int)$pdo->lastInsertId();if($payment==='wallet')ayooWalletCharge($pdo,(int)$user['id'],'pabili',$id,(int)round($total*100));")
patch('api/v1/pabili/cancel.php',' $pdo->commit();'," ayooWalletSettle($pdo,'pabili',$id);\n $pdo->commit();")
patch('api/v1/pharmacy/accept_quote.php','SELECT id,status,quoted_subtotal,delivery_fee,promo_code,vendor_id','SELECT id,status,quoted_subtotal,delivery_fee,promo_code,vendor_id,payment_method')
patch('api/v1/pharmacy/accept_quote.php',' $pdo->prepare("UPDATE pharmacy_requests'," if($r['payment_method']==='wallet'){ayooWalletCharge($pdo,(int)$user['id'],'pharmacy',$id,(int)round($total*100));$pdo->prepare(\"UPDATE pharmacy_requests SET payment_status='paid' WHERE id=?\")->execute([$id]);}\n $pdo->prepare(\"UPDATE pharmacy_requests")
patch('api/v1/rider/pabili/purchase.php','SELECT id,customer_id,delivery_fee,promo_code,platform_commission_rate','SELECT id,customer_id,delivery_fee,promo_code,platform_commission_rate,payment_method,estimated_budget,total')
patch('api/v1/rider/pabili/purchase.php',' $pdo->prepare("UPDATE pabili_requests'," if($r['payment_method']==='wallet'){if($amount>(float)$r['estimated_budget'])throw new RuntimeException('Actual purchase exceeds the customer-authorized wallet budget. Contact the customer before buying.');ayooWalletAdjustCharge($pdo,(int)$r['customer_id'],$id,(int)round(($total-(float)$r['total'])*100),'pabili');}\n $pdo->prepare(\"UPDATE pabili_requests")
patch('vendor/assets/vendor.js',"$('#requestPayout').onclick=()=>openModal('payoutModal')","$('#requestPayout').onclick=()=>{location.href='wallet.php'}")
for path,text in changes.items():(root/path).write_text(text,encoding='utf-8',newline='\n')
print('Wallet Pabili, Pharmacy and payout navigation patched.')
