<?php
declare(strict_types=1);
$root=dirname(__DIR__).'/api/v1/';
$files=[
 'orders/create.php'=>'ayooCustomerOrderMarkup($pdo,$subtotal,$vendorId)',
 'pricing/quote.php'=>'ayooCustomerOrderMarkup($pdo,$subtotal,$vendorId)',
 'browser/cart_quote.php'=>"ayooCustomerOrderMarkup(\$pdo,(float)\$g['subtotal'],(int)\$g['vendor_id'])",
 'browser/_checkout_common.php'=>"ayooCustomerOrderMarkup(\$pdo,(float)\$g['subtotal'],(int)\$g['vendor_id'])",
 'browser/checkout.php'=>"ayooCustomerOrderMarkup(\$pdo,(float)\$priceGroup['subtotal'],(int)\$priceGroup['vendor_id'])",
];
foreach($files as $file=>$needle){
 if(!str_contains(file_get_contents($root.$file),$needle))throw new RuntimeException('Missing commission integration: '.$file);
}
$pricing=file_get_contents($root.'_pricing.php');
foreach(['ayoo_pp_catalog_links','master_global_comm_','master_city_','rider_commission_deduction','grossRider-$riderDeduction+$timeAdjustment+$returnAllowance'] as $needle){
 if(!str_contains($pricing,$needle))throw new RuntimeException('Missing pricing guard: '.$needle);
}
echo "PASS: commission checkout integration source checks\n";
