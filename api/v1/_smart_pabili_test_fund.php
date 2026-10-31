<?php
declare(strict_types=1);

/**
 * The one AYOO Sandbox Purchase Fund budget. This is a local TEST-only
 * spending limit, NOT PayMongo cash, a wallet top-up or a LIVE asset.
 *
 * "Spent" is counted over ALL verified/simulated completed TEST store
 * purchases until the authenticated TEST transaction reset erases history.
 * Reopening this page or re-enabling Model 2 cannot replenish spent money.
 */
function ayooSpTestFundTable(PDO $pdo,string $table):bool {
    static $cache=[];
    $key=spl_object_id($pdo).':'.$table;
    if(isset($cache[$key]))return $cache[$key];
    if(!preg_match('/^[a-z0-9_]+$/D',$table))throw new InvalidArgumentException('Invalid fund table name.');
    if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'){
        $q=$pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
    }else{
        $q=$pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    }
    $q->execute([$table]);return $cache[$key]=(bool)$q->fetchColumn();
}

/** Integer arithmetic only, including values submitted from Admin forms. */
function ayooSpTestFundParse(string $raw):int {
    if(!preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/D',$raw,$m))
        throw new InvalidArgumentException('Enter a valid peso amount with at most 2 decimal places.');
    $pesos=(int)$m[1];$centavos=(int)str_pad($m[2]??'0',2,'0');
    $amount=$pesos*100+$centavos;
    if($amount>1000000000)
        throw new InvalidArgumentException('Sandbox fund maximum is ₱10,000,000.00.');
    return $amount;
}

function ayooSpTestFundRemaining(int $limit,int $spent,int $reserved):array {
    if($limit<0||$spent<0||$reserved<0)
        throw new LogicException('Negative Sandbox fund balance component.');
    $remaining=$limit-$spent-$reserved;
    return ['total_cents'=>$limit,'spent_cents'=>$spent,
        'reserved_cents'=>$reserved,'available_cents'=>max(0,$remaining),
        'shortfall_cents'=>max(0,-$remaining)];
}

/**
 * Lock the budget settings row for reservation and value changes, and read
 * the verified TEST payments. A missing budget is ZERO, never ₱1 million.
 */
function ayooSpTestFundStatus(PDO $pdo,bool $lock=false):array {
    if(!ayooSpTestFundTable($pdo,'system_settings'))
        throw new RuntimeException('AYOO System Settings table is missing.');
    $locking=$lock && $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
    $q=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='ayoo_sandbox_purchase_fund_cents' LIMIT 1".($locking?' FOR UPDATE':''));
    $q->execute();$raw=$q->fetchColumn();
    $configured=$raw!==false;
    if($configured&&(!is_string($raw)||!preg_match('/^[0-9]{1,11}$/D',$raw)))
        throw new RuntimeException('Invalid stored Sandbox Purchase Fund. Contact Admin.');
    $limit=$configured?(int)$raw:0;

    foreach(['ayoo_sp_v3_attempts','ayoo_sp_v3_reservations'] as $table){
        if(!ayooSpTestFundTable($pdo,$table)){
            return ayooSpTestFundRemaining($limit,0,0)+['configured'=>$configured,'ready'=>false];
        }
    }
    $spent=(int)$pdo->query("SELECT COALESCE(SUM(amount_cents+fee_cents),0)
       FROM ayoo_sp_v3_attempts WHERE livemode=0 AND status='succeeded'")->fetchColumn();

    $floatAvailable=ayooSpTestFundTable($pdo,'ayoo_sp_purchase_float_transactions');
    if($floatAvailable){
        $spent+=(int)$pdo->query("SELECT COALESCE(SUM(amount_cents),0)
           FROM ayoo_sp_purchase_float_transactions
           WHERE livemode=0 AND type='purchase' AND status='recorded'")->fetchColumn();
    }
    $floatExclusion=$floatAvailable
        ?" AND NOT EXISTS (SELECT 1 FROM ayoo_sp_purchase_float_transactions f
            WHERE f.order_id=r.order_id AND f.livemode=0 AND f.type='purchase' AND f.status='recorded')"
        :'';
    $reserved=(int)$pdo->query("SELECT COALESCE(SUM(r.amount_cents+r.fee_cents),0)
        FROM ayoo_sp_v3_reservations r
        WHERE r.livemode=0 AND r.state IN('held','submitted')
        AND NOT EXISTS (SELECT 1 FROM ayoo_sp_v3_attempts a
            WHERE a.order_id=r.order_id AND a.livemode=0 AND a.status='succeeded')"
        .$floatExclusion)->fetchColumn();

    return ayooSpTestFundRemaining($limit,$spent,$reserved)
       +['configured'=>$configured,'ready'=>true];
}

function ayooSpTestFundAvailable(PDO $pdo):array {
    // Never substitute this virtual budget for a LIVE PayMongo Wallet.
    if(ayooFinancialLivemode()!==0 || !ayooPaymentIsTest())
        throw new RuntimeException('Virtual Purchase Fund is only available in Sandbox Mode.');
    $state=ayooSpTestFundStatus($pdo,true);
    if(!$state['ready']||!$state['configured'])
        throw new RuntimeException('Configure the Sandbox Purchase Fund in Admin → Sandbox / Live first.');
    return $state;
}
