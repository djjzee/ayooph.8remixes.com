<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/_bootstrap.php';
require_once dirname(__DIR__).'/_smart_pabili_shopping.php';
$method=$_SERVER['REQUEST_METHOD']??'';if(!in_array($method,['GET','POST'],true))ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$user=ayooAuthUser($pdo);$in=$method==='POST'?ayooInput():$_GET;
if(!in_array($user['role'],['customer','rider'],true))ayooJson(['success'=>false,'message'=>'Customer or assigned rider required.'],403);
if(!ayooSpReady($pdo))ayooJson(['success'=>true,'data'=>['shopping'=>null]]);
try{
 $pdo->beginTransaction();
 $q=$pdo->prepare('SELECT o.* FROM orders o WHERE (o.id=? OR o.order_no=?) AND o.financial_livemode=? FOR UPDATE');$q->execute([(int)($in['order_id']??0),(string)($in['order_no']??''),ayooFinancialLivemode()]);$o=$q->fetch(PDO::FETCH_ASSOC);
 if(!$o)throw new RuntimeException('Order not found.');
 $allowed=$user['role']==='customer'&&(int)$o['customer_id']===(int)$user['id'];
 if($user['role']==='rider'){$q=$pdo->prepare('SELECT id FROM riders WHERE user_id=?');$q->execute([(int)$user['id']]);$allowed=(int)$q->fetchColumn()===(int)$o['rider_id'];}
 if(!$allowed)throw new RuntimeException('Order not found.');
 if($o['fulfillment_mode']!=='smart_pabili'){$pdo->commit();ayooJson(['success'=>true,'data'=>['shopping'=>null]]);}
 ayooSpExpire($pdo,$o);
 $data=$method==='POST'?ayooSpAction($pdo,$o,$user,$in):ayooSpPayload($pdo,(int)$o['id'],(string)$user['role']);
 $pdo->commit();ayooJson(['success'=>true,'data'=>['shopping'=>$data]]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$business=$e instanceof RuntimeException&&!($e instanceof PDOException);if(!$business)error_log('[AYOO shopping] '.$e->getMessage());ayooJson(['success'=>false,'message'=>$business?$e->getMessage():'Unable to update shopping.'],409);}
