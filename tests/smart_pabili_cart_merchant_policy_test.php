<?php
declare(strict_types=1);
$root=dirname(__DIR__);
require_once $root.'/api/v1/_smart_pabili_qrph.php';
function policy(bool $v,string $reason):void{if(!$v)throw new RuntimeException("Smart Pabili policy: ".$reason);}
$legacy=(string)file_get_contents($root.'/api/v1/_pabili_catalog.php');
$organizer=(string)file_get_contents($root.'/api/v1/_store_organizer_storefront.php');
$qr=(string)file_get_contents($root.'/api/v1/_smart_pabili_v3_payments.php');
$gate=(string)file_get_contents($root.'/api/v1/_smart_pabili_v3.php');
$checkout=(string)file_get_contents($root.'/api/v1/browser/checkout.php');
$admin=(string)file_get_contents($root.'/admin/smart_pabili_v3.php');
$web=(string)file_get_contents($root.'/assets/pabili-catalog.js');

policy(str_contains($legacy,"'cart_eligible'=>\$cartReady") &&
       str_contains($legacy,"'branch_eligible'=>\$cartReady") &&
       str_contains($legacy,"'is_open'=>\$status['operating_is_open']===true"),
       'Pabili legacy catalog availability cannot be driven by the Finance preflight');
policy(str_contains($legacy,"'checkout_ready'=>\$checkoutReady") &&
       str_contains($legacy,"'checkout_message'=>\$checkoutReason") &&
       str_contains($legacy,"ayooPcPurchasePreflight(\$p") &&
       !str_contains($legacy,"if(!array_filter(\$kinds"),
       'Legacy catalog retains separate checkout readiness');
policy(str_contains($organizer,"'branch_eligible'=>\$cartEligible") &&
       str_contains($organizer,"'is_open'=>\$model==='smart_pabili'") &&
       str_contains($organizer,"'checkout_ready'=>\$checkoutReady"),
       'Organizer merchant finance preflight cannot block cart selection');
policy(str_contains($legacy,"\$cartReady=!empty(\$active)") &&
       str_contains($organizer,"\$cartEligible=\$model==='smart_pabili'?!empty(\$active)"),
       'Available assisted catalog items remain selectable while store and Finance toggles are off');
policy(str_contains($web,'store.cart_eligible ?? store.is_open') &&
       str_contains($web,'store.checkout_ready === false'),
       'Website cart remains available but warns checkout needs Finance');
policy(str_contains($checkout,'ayooSpAssertCheckout($pdo') &&
       str_contains($gate,'function ayooSpV3CanCheckout(PDO $pdo)') &&
       str_contains($gate,'ayooSpV3LiveGate($pdo)'),
       'Verified checkout/provider protections must not be bypassed');
policy(ayooSpV3MerchantQrKindAllowed('merchant_qr') &&
       ayooSpV3MerchantQrKindAllowed('business_gcash'),
       'Verified business QR policy must accept merchant QR Ph and business GCash');
foreach(['personal_gcash','sandbox_fixture','instapay_p2p','unverified_business',''] as $kind)
    policy(!ayooSpV3MerchantQrKindAllowed($kind),"Unverified personal/unknown QR must be denied: ".$kind);
$inspectStart=strpos($qr,'function ayooSpV3InspectQr(');
$authorizeStart=strpos($qr,'function ayooSpV3Authorize(');
policy($inspectStart!==false&&$authorizeStart!==false&&$authorizeStart>$inspectStart,
       'Secure server-side QR inspection and payment authorization functions remain');
$inspect=substr($qr,$inspectStart,$authorizeStart-$inspectStart);
policy(str_contains($inspect,'ayooSpV3MerchantQrKindAllowed') &&
       str_contains($inspect,'personal_gcash_account_not_bound') &&
       str_contains($inspect,'ayooPersonalQrApproved') &&
       str_contains($inspect,"'scan_only'=>true") &&
       str_contains($inspect,"'payment_sent'=>false"),
       'Unverified personal QR is held for binding without money movement');
$authorize=substr($qr,$authorizeStart);
policy(str_contains($authorize,'personal_gcash_account_not_bound:') &&
       str_contains($authorize,'recipient_confirmation_required:') &&
       str_contains($authorize,'ayooSpV3MerchantQrKindAllowed') &&
       str_contains($authorize,'ayooSpV3Risk('),
       'Authorization confirms approved merchant or registered personal P2P and preserves risk/cap checks');
policy(!str_contains($admin,'<option value="personal_gcash">') &&
       !str_contains($admin,"v3Start('personal_first_use')"),
       'Personal QR enrollment and first-use action removed from Admin UI');
policy(str_contains($gate,'!ayooSpV3MerchantQrKindAllowed($type)'),
       'Forged Finance request cannot enroll a new personal GCash merchant recipient');
echo "Smart Pabili Add to Cart / checkout isolation and merchant QR Ph allowlist passed.\n";
