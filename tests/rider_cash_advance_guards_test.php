<?php
declare(strict_types=1);
// Safe source-only regression checks; this test never connects to the live DB.
$root=dirname(__DIR__);
$read=static fn(string $path):string => (string)file_get_contents($root.'/'.$path);
$cash=$read('api/v1/_smart_pabili_rider_cash.php');
$orders=$read('api/v1/_smart_pabili_v3_orders.php');
$payments=$read('api/v1/_smart_pabili_v3_payments.php');
$proofs=$read('api/v1/_smart_pabili_v3_proofs.php');
$float=$read('api/v1/_smart_pabili_v2.php');
$route=$read('api/v1/orders/purchase.php');
$finance=$read('api/v1/rider/finance/index.php');
$admin=$read('admin/smart_pabili_v3.php');
$checks=[
    // Enrollment and verified-recipient checks apply to AYOO-funded QR only.
    // Rider cash must not be restricted to a partner/approved store.
    'Personal cash is not gated on merchant approval'=>!str_contains($cash,'SELECT enabled,frozen FROM ayoo_sp_v3_stores')
        && !str_contains($cash,'This store is not approved for Smart Pabili checkout.'),
    'QR retains store approval, rider confirmation and risk checks'=>str_contains($payments,'ayoo_sp_v3_stores')
        && str_contains($payments,'merchant_confirmation_required:')
        && str_contains($payments,'recipient_revoked:')
        && str_contains($payments,'ayooSpV3Risk('),
    'One cash claim per order'=>str_contains($cash,'UNIQUE KEY uq_cash_advance_order (order_id)'),
    'Idempotent cash request key'=>str_contains($cash,'UNIQUE KEY uq_cash_advance_request (request_key)'),
    'QR attempts inspected before cash'=>str_contains($cash,"status NOT IN('failed','blocked') LIMIT 1 FOR UPDATE"),
    'QR authorization blocked after cash'=>substr_count($payments,'ayooSpCashClaimed($pdo,$id)')>=2,
    'Purchase Float blocked after cash'=>str_contains($float,'Cash advance already declared for this store. Purchase Float is locked.'),
    'Unspent QR fund reservation released'=>str_contains($cash,"state='released'")&&str_contains($cash,"state='held'"),
    'Cash never auto-credits rider wallet'=>!str_contains($cash,"'user:'.")&&!str_contains($cash,'ayooWalletCreditRiderSettlement'),
    'Rider-paid cash is a payable liability'=>str_contains($cash,'system:sp_rider_cash_advance_payable'),
    'Finance receipt, pickup, drop-off evidence'=>str_contains($cash,"['receipt','pickup_items','dropoff_package']"),
    'External payout reference required'=>str_contains($cash,'authentic verified bank/GCash payout transaction reference'),
    'Independent reimbursement reviewer'=>str_contains($cash,'(int)$c[\'reviewed_by\']===$actor'),
    'Rejected cash cannot unlock proofs'=>str_contains($float,'$claim[\'status\']!==\'rejected\''),
    'No settlement until approved cash'=>str_contains($proofs,'$cashReviewed'),
    'Cancellation retains purchase review'=>str_contains($proofs,'cancel_after_rider_cash'),
    'Rider finance separately displays cash'=>str_contains($finance,'\'cash_advances\'=>$cashAdvances'),
    'Cash method exposed only when installed'=>str_contains($orders,"'cash_advance_enabled']=ayooSpCashReady"),
    'Admin installation is opt-in'=>str_contains($admin,"'cash_install'"),
    'Admin reimbursement is manually recorded'=>str_contains($admin,"'cash_review'"),
    'API cash action is explicit'=>str_contains($route,"'rider_cash_paid'")
];
foreach($checks as $label=>$ok){
    if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}
    echo "PASS: $label\n";
}
echo "Rider Cash Advance safety checks passed (static only; DB integration is separate).\n";
