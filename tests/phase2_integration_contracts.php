<?php
/** Source-level invariants; does not replace MySQL/Geoapify motorcycle routing integration testing. */
declare(strict_types=1);
$root=dirname(__DIR__);
function readP2(string $name):string {global $root;$src=file_get_contents($root.'/'.$name);if(!is_string($src))throw new RuntimeException('Cannot read '.$name);return $src;}
$n=0;
function ckP2(bool $passed,string $label):void{global $n;if(!$passed)throw new RuntimeException('FAILED: '.$label);$n++;echo 'PASS: '.$label."\n";}
$route=readP2('api/v1/_phase2_delivery.php');
$dispatch=readP2('api/v1/_phase2_dispatch.php');
$cart=readP2('api/v1/browser/cart_quote.php');
$checkout=readP2('api/v1/browser/checkout.php');
$paid=readP2('api/v1/browser/_checkout_common.php');
$paymentStart=readP2('api/v1/browser/payments/start.php');
$rider=readP2('api/v1/rider/orders/accept.php');
$vendor=readP2('api/v1/vendor/orders/status.php');
$web=readP2('assets/landing.js');
$sql=readP2('database/036_phase2_road_delivery_test.sql');
ckP2(str_contains($route,'ayooEnvironmentIsTest()')&&str_contains($route,'AYOO_PHASE2_DELIVERY_ENABLED'),'LIVE cannot enter new pricing engine');
$freeRoute=readP2('api/v1/_free_routing.php');
ckP2(str_contains($route,'ayooFreeRoadRoute')&&str_contains($freeRoute,'api.geoapify.com/v1/routing')&&str_contains($freeRoute,"'mode'=>'motorcycle'"),'free-tier motorcycle road route source for pricing and ETA');
ckP2(!str_contains($route,'routes.googleapis.com')&&!str_contains($freeRoute,'routes.googleapis.com'),'No billable Google Routes fallback in pricing');
ckP2(str_contains($freeRoute,">=450")&&str_contains($freeRoute,'Free routing quota is temporarily exhausted'),'Road routing has fail-closed daily free credit budget');
ckP2(str_contains($route,'ayooPhase2Settings($pdo)')&&str_contains($route,'ayooPhase1Calculate($settings'),'Phase 1 DB settings and simulator engine reused');
ckP2(str_contains($cart,'ayooPhase2ApplyStores($pdo,$groups')&&str_contains($checkout,'ayooPhase2ApplyStores($pdo,$groups')&&str_contains($paid,'ayooPhase2ApplyStores($pdo,$groups'),'quote, checkout, and payment pre-snapshot share pricing');
ckP2(str_contains($checkout,'ayooPhase2AssertClientPrice($in,$phase2Quote)')&&str_contains($paymentStart,'ayooPhase2AssertClientPrice($in,$snapshot)'),'COD/wallet/PayMongo reject client price tampering');
ckP2(str_contains($checkout,'ayooPhase2Record(')&&str_contains($paid,'ayooPhase2Record('),'accepted order financial snapshot persisted for both payment paths');
ckP2(str_contains($rider,'ayooPhase2Offer(')&&str_contains($rider,'ayoo_phase2_order_financials')&&str_contains($rider,'ayoo_phase2_operating_expenses'),'Rider acceptance stores road pickup and separate AYOO operating expense');
ckP2(str_contains($dispatch,'ayooPhase2CodCheck')&&str_contains($dispatch,"status='approved'")&&str_contains($dispatch,"rider_cod_limit"),'approved riders and existing COD capacity enforced');
ckP2(str_contains($vendor,'ayoo_phase2_dispatch')&&str_contains($vendor,"ready_for_pickup"),'vendor Ready for pickup begins radius expansion clock');
ckP2(str_contains($web,'quoteRevision++')&&str_contains($web,'function persistLocation')&&str_contains($web,'quoted_total:state.cartQuote?.total'),'address/cart price invalidation and confirmed total sent to backend');
ckP2(str_contains($paymentStart,"if(ayooPhase2Enabled() && !empty(\$cfg['livemode']))"),'TEST workflow rejects live PayMongo keys');
ckP2(!preg_match('/^\s*(?:DROP|DELETE|TRUNCATE|ALTER\s+TABLE\s+orders|UPDATE\s+orders|USE\s+)\b/im',$sql),'TEST SQL migration is additive without deleting existing orders');
ckP2(str_contains($sql,'PRIMARY KEY(order_id)')&&str_contains($sql,'INSERT INTO ayoo_phase1_financial_settings'),'financial snapshot one-per-order and idempotent settings insert');
echo "ALL {$n} PHASE 2 CONTRACT CHECKS PASSED\n";
