<?php
declare(strict_types=1);

/**
 * AYOO Customer Credit V1: consent-based TEST receivable.
 * Spendable wallet balance never becomes negative. A separate outstanding
 * receivable is shown as the customer's negative NET AYOO Pay position.
 * The rider does not pay this debt and cannot accept debt on their own.
 */
function ayooCustomerCreditReady(PDO $pdo):bool {
 try {
  return (bool)$pdo->query("SHOW TABLES LIKE 'ayoo_customer_credit'")->fetchColumn()
    && (bool)$pdo->query("SHOW TABLES LIKE 'ayoo_customer_credit_repayments'")->fetchColumn();
 } catch(Throwable $e){return false;}
}
function ayooCustomerCreditOfferEnabled(PDO $pdo):bool {
 return ayooCustomerCreditReady($pdo)
   && ayooFinancialLivemode()===0 && ayooPaymentIsTest()
   && ayooEnv('AYOO_CUSTOMER_CREDIT_TEST_ENABLED','0')==='1';
}
function ayooCustomerCreditAllowedAmount(int $due):bool {
 return $due>=1 && $due<=10000; // Strict max ₱100 per order for isolated pilot.
}
function ayooCustomerCreditRepaymentSplit(int $topup,int $owed):array {
 if($topup<0||$owed<0)throw new LogicException('Negative credit/top-up not permitted.');
 $repay=min($topup,$owed);
 return ['repay_cents'=>$repay,'wallet_cents'=>$topup-$repay];
}
function ayooCustomerCreditOrder(PDO $pdo,int $order):?array {
 if(!ayooCustomerCreditReady($pdo))return null;
 $q=$pdo->prepare('SELECT * FROM ayoo_customer_credit WHERE order_id=? AND livemode=? LIMIT 1');
 $q->execute([$order,ayooFinancialLivemode()]);
 return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function ayooCustomerCreditSummary(PDO $pdo,int $customer):array {
 $empty=['outstanding_cents'=>0,'offers'=>[]];
 if(!ayooCustomerCreditReady($pdo))return $empty;
 $q=$pdo->prepare("SELECT COALESCE(SUM(remaining_cents),0) FROM ayoo_customer_credit
    WHERE customer_id=? AND livemode=? AND state='issued'");
 $q->execute([$customer,ayooFinancialLivemode()]);
 $empty['outstanding_cents']=(int)$q->fetchColumn();
 $q=$pdo->prepare("SELECT order_id,amount_cents,state,accepted_at_utc,created_at_utc FROM ayoo_customer_credit
    WHERE customer_id=? AND livemode=? AND state IN('offered','approved')
    ORDER BY id DESC LIMIT 10");
 $q->execute([$customer,ayooFinancialLivemode()]);$empty['offers']=$q->fetchAll(PDO::FETCH_ASSOC);
 return $empty;
}
function ayooCustomerCreditOffer(PDO $pdo,array $order,int $due):array {
 if(!$pdo->inTransaction())throw new LogicException('Credit offer requires order lock and transaction.');
 if(!ayooCustomerCreditOfferEnabled($pdo))throw new RuntimeException('Customer Credit TEST pilot is not enabled.');
 if(!ayooCustomerCreditAllowedAmount($due))throw new RuntimeException('Customer Credit TEST limit is ₱100 per order.');
 if(!in_array((string)$order['payment_method'],['gcash','maya','shopeepay','qrph','card','bpi','ubp'],true))
  throw new RuntimeException('Customer Credit is only offered for verified external prepaid purchase differences.');
 if(!in_array((string)$order['status'],['picked_up','on_the_way'],true))
  throw new RuntimeException('Only an active delivery with a final receipt may request Customer Credit.');
 if((int)$order['financial_livemode']!==ayooFinancialLivemode())throw new RuntimeException('Payment mode mismatch.');
 $id=(int)$order['id'];$customer=(int)$order['customer_id'];
 // Serialize concurrent riders offering credit to the same customer.
 $owner=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='customer' FOR UPDATE");
 $owner->execute([$customer]);if(!$owner->fetchColumn())throw new RuntimeException('Customer not found.');
 $q=$pdo->prepare("SELECT 1 FROM ayoo_customer_credit WHERE customer_id=? AND livemode=? AND order_id<>?
    AND state IN('offered','approved','issued') LIMIT 1 FOR UPDATE");
 $q->execute([$customer,ayooFinancialLivemode(),$id]);
 if($q->fetchColumn())throw new RuntimeException('Resolve existing Customer Credit before requesting another.');
 $q=$pdo->prepare("SELECT id,amount_cents,state FROM ayoo_customer_credit WHERE order_id=? FOR UPDATE");$q->execute([$id]);$prior=$q->fetch(PDO::FETCH_ASSOC);
 if($prior){
  if((int)$prior['amount_cents']!==$due||!in_array($prior['state'],['offered','approved'],true))
   throw new RuntimeException('Credit offer already locked. AYOO Finance review required.');
 }else{
  $pdo->prepare("INSERT INTO ayoo_customer_credit(order_id,customer_id,rider_id,livemode,amount_cents,state)
       VALUES(?,?,?,?,?,'offered')")->execute([$id,$customer,(int)$order['rider_id'],ayooFinancialLivemode(),$due]);
 }
 return ayooCustomerCreditOrder($pdo,$id)??[];
}
function ayooCustomerCreditConsent(PDO $pdo,int $orderId,int $customer):array {
 if(!$pdo->inTransaction()||!ayooCustomerCreditOfferEnabled($pdo))throw new RuntimeException('Customer Credit TEST is unavailable.');
 $q=$pdo->prepare("SELECT c.*,o.status order_status,o.customer_id owner_id
   FROM ayoo_customer_credit c JOIN orders o ON o.id=c.order_id
   WHERE c.order_id=? AND c.customer_id=? AND c.livemode=? FOR UPDATE");
 $q->execute([$orderId,$customer,ayooFinancialLivemode()]);$c=$q->fetch(PDO::FETCH_ASSOC);
 if(!$c||(int)$c['owner_id']!==$customer)throw new RuntimeException('This Customer Credit offer does not belong to you.');
 if($c['state']==='approved')return $c; // Repeated consent is idempotent.
 if($c['state']!=='offered'||!in_array($c['order_status'],['picked_up','on_the_way'],true))
  throw new RuntimeException('Customer Credit offer has expired or is already closed.');
 $pdo->prepare("UPDATE ayoo_customer_credit SET state='approved',consent_version='v1-topup-offset',
     accepted_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='offered'")->execute([(int)$c['id']]);
 return ayooCustomerCreditOrder($pdo,$orderId)??[];
}
function ayooCustomerCreditIssue(PDO $pdo,int $order,int $rider,int $customer,int $due):void {
 if(!$pdo->inTransaction()||!ayooCustomerCreditOfferEnabled($pdo))throw new RuntimeException('Customer Credit TEST is disabled.');
 if(!ayooCustomerCreditAllowedAmount($due))throw new RuntimeException('Invalid final credit amount.');
 $q=$pdo->prepare("SELECT * FROM ayoo_customer_credit WHERE order_id=? AND rider_id=? AND customer_id=? AND livemode=? FOR UPDATE");
 $q->execute([$order,$rider,$customer,ayooFinancialLivemode()]);$c=$q->fetch(PDO::FETCH_ASSOC);
 if(!$c||$c['state']!=='approved'||(int)$c['amount_cents']!==$due
    ||$c['accepted_at_utc']===null||$c['consent_version']!=='v1-topup-offset')
  throw new RuntimeException('Customer must explicitly accept the exact credit amount and next-top-up deduction first.');
 $pdo->prepare("UPDATE ayoo_customer_credit SET state='issued',remaining_cents=amount_cents,
   issued_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND state='approved'")->execute([(int)$c['id']]);
}
function ayooCustomerCreditCloseOffer(PDO $pdo,int $order):void {
 if(!ayooCustomerCreditReady($pdo))return;
 $pdo->prepare("UPDATE ayoo_customer_credit SET state='cancelled' WHERE order_id=? AND livemode=? AND state IN('offered','approved')")
  ->execute([$order,ayooFinancialLivemode()]);
}
/** Original face value funds AYOO's receivable, independently of repayments. */
function ayooCustomerCreditIssued(PDO $pdo,int $order):int {
 if(!ayooCustomerCreditReady($pdo))return 0;
 $q=$pdo->prepare("SELECT amount_cents FROM ayoo_customer_credit WHERE order_id=? AND livemode=? AND state IN('issued','settled') LIMIT 1");
 $q->execute([$order,ayooFinancialLivemode()]);return (int)($q->fetchColumn()?:0);
}
/**
 * Move existing customer wallet funds into a separately tracked receivable.
 * The caller must already hold a DB transaction and have a unique reference.
 * For top-ups, the verified deposit is FIRST added to wallet in the same
 * transaction. For checkout, existing spendable funds are used before a new
 * order payment is authorized.
 */
function ayooCustomerCreditRepay(PDO $pdo,int $user,int $maxCents,string $source,?int $topupId=null):int {
 if(!$pdo->inTransaction()||!ayooCustomerCreditReady($pdo)||$maxCents<=0)return 0;
 if(!preg_match('/^(topup|checkout):[A-Za-z0-9:_-]{1,90}$/D',$source))
  throw new LogicException('Invalid source for Customer Credit repayment.');
 $q=$pdo->prepare("SELECT role FROM users WHERE id=? LIMIT 1");$q->execute([$user]);
 if($q->fetchColumn()!=='customer')return 0;
 $left=min($maxCents,max(0,ayooWalletBalance($pdo,$user)));$paid=0;
 $q=$pdo->prepare("SELECT id,remaining_cents FROM ayoo_customer_credit
   WHERE customer_id=? AND livemode=? AND state='issued' AND remaining_cents>0
   ORDER BY id ASC FOR UPDATE");
 $q->execute([$user,ayooFinancialLivemode()]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $c){
  if($left<=0)break;
  $pay=min($left,(int)$c['remaining_cents']);if($pay<=0)continue;
  $key=$source.':debt:'.$c['id'];
  $pdo->prepare("INSERT INTO ayoo_customer_credit_repayments(credit_id,topup_id,source_key,amount_cents)
    VALUES(?,?,?,?)")->execute([(int)$c['id'],$topupId,$key,$pay]);
  ayooWalletPost($pdo,'customer-credit:repay:'.$key,
    ['user:'.$user=>-$pay,'system:customer-credit-receivable'=>$pay],
    'Customer-approved interest-free credit repayment from AYOO Pay');
  $pdo->prepare("UPDATE ayoo_customer_credit
     SET remaining_cents=remaining_cents-?,state=IF(remaining_cents=0,'settled','issued')
     WHERE id=? AND state='issued'")->execute([$pay,(int)$c['id']]);
  $left-=$pay;$paid+=$pay;
 }
 return $paid;
}
/** Must follow a provider-verified top-up in the same transaction. */
function ayooCustomerCreditApplyTopup(PDO $pdo,int $user,int $topupId,int $amount):int {
 return ayooCustomerCreditRepay($pdo,$user,$amount,'topup:'.$topupId,$topupId);
}
/** On next AYOO Pay order, collect previously consented credit first. */
function ayooCustomerCreditApplyCheckout(PDO $pdo,int $user,string $service,int $orderId):int {
 if(!in_array($service,['order','pabili','pharmacy'],true)||$orderId<=0)
  throw new LogicException('Unsupported credit repayment checkout source.');
 if(!ayooCustomerCreditReady($pdo))return 0;
 return ayooCustomerCreditRepay($pdo,$user,ayooWalletBalance($pdo,$user),
   'checkout:'.$service.':'.$orderId);
}
