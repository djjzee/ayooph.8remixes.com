<?php
declare(strict_types=1);

require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_smart_pabili_test_fund.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

function tcJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function tcMaster(): array
{
    $admin = requireAdmin();
    if (($admin['admin_level'] ?? '') !== 'master') tcJson(['success'=>false,'message'=>'Master Admin access required.'], 403);
    return $admin;
}

function tcTables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ayoo_transaction_reset_jobs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        public_id CHAR(32) NOT NULL UNIQUE,
        operation ENUM('test','all') NOT NULL,
        status ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
        current_step TINYINT UNSIGNED NOT NULL DEFAULT 0,
        progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
        status_message VARCHAR(255) NOT NULL DEFAULT 'Waiting to start',
        actor_user_id BIGINT UNSIGNED NOT NULL,
        actor_email VARCHAR(255) NOT NULL,
        previous_maintenance CHAR(1) NOT NULL DEFAULT '0',
        backup_prefix VARCHAR(64) DEFAULT NULL,
        counters_json LONGTEXT DEFAULT NULL,
        error_message VARCHAR(1000) DEFAULT NULL,
        created_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        started_at_utc DATETIME(6) DEFAULT NULL,
        completed_at_utc DATETIME(6) DEFAULT NULL,
        INDEX idx_reset_status(status), INDEX idx_reset_actor(actor_user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ayoo_transaction_reset_audit (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        job_public_id CHAR(32) NOT NULL,
        operation ENUM('test','all','mode') NOT NULL,
        actor_user_id BIGINT UNSIGNED NOT NULL,
        actor_email VARCHAR(255) NOT NULL,
        event_key VARCHAR(80) NOT NULL,
        details_json LONGTEXT DEFAULT NULL,
        created_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        INDEX idx_reset_audit_job(job_public_id), INDEX idx_reset_audit_created(created_at_utc)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tcPassword(PDO $pdo, array $admin, string $password): void
{
    $attempts = $_SESSION['transaction_control_attempts'] ?? ['count'=>0,'at'=>time()];
    if (time() - (int)$attempts['at'] > 600) $attempts = ['count'=>0,'at'=>time()];
    if ((int)$attempts['count'] >= 5) throw new RuntimeException('Too many password attempts. Try again after ten minutes.');
    $q = $pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='admin' AND status='active'");
    $q->execute([(int)$admin['id']]);
    if (!password_verify($password, (string)$q->fetchColumn())) {
        $attempts['count']++;
        $_SESSION['transaction_control_attempts'] = $attempts;
        throw new RuntimeException('Administrator password is incorrect.');
    }
    unset($_SESSION['transaction_control_attempts']);
}

function tcAudit(PDO $pdo, array $admin, string $job, string $operation, string $event, array $details = []): void
{
    $q = $pdo->prepare('INSERT INTO ayoo_transaction_reset_audit(job_public_id,operation,actor_user_id,actor_email,event_key,details_json) VALUES(?,?,?,?,?,?)');
    $q->execute([$job,$operation,(int)$admin['id'],(string)$admin['email'],$event,json_encode($details, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]);
}

function tcTableExists(PDO $pdo, string $table): bool
{
    $q=$pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);return (bool)$q->fetchColumn();
}

function tcColumnExists(PDO $pdo, string $table, string $column): bool
{
    $q=$pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');$q->execute([$table,$column]);return (bool)$q->fetchColumn();
}

function tcModeColumn(PDO $pdo, string $table): ?string
{
    if (tcColumnExists($pdo,$table,'financial_livemode')) return 'financial_livemode';
    if (tcColumnExists($pdo,$table,'livemode')) return 'livemode';
    return null;
}


/** Refuse one-click TEST reset when shared LIVE balances could be touched. */
function tcSandboxPreflight(PDO $pdo,bool $deferPendingTestTopups=false):void {
 if(ayooFinancialLivemode()!==0)throw new RuntimeException('Select Sandbox Mode before reset.');
 foreach(['orders','pabili_requests','pharmacy_requests','financial_adjustments',
   'vendor_payout_requests','rider_payout_requests','ayoo_wallet_events',
   'ayoo_wallet_topups','ayoo_wallet_withdrawals','browser_payment_sessions',
   'ayoo_phase6_events','ayoo_phase6_settlements'] as $table){
  if(!tcTableExists($pdo,$table))continue;
  $col=tcModeColumn($pdo,$table);
  if($col===null){
   // Empty legacy tables contain no LIVE or ambiguous financial records.
   // Non-empty unclassified tables still fail closed.
   if((int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===0)continue;
   throw new RuntimeException('Financial mode marker missing in non-empty '.$table.'.');
  }
  $n=(int)$pdo->query('SELECT COUNT(*) FROM '.chr(96).$table.chr(96).' WHERE '.chr(96).$col.chr(96).'=1 OR '.chr(96).$col.chr(96).' IS NULL')->fetchColumn();
  if($n>0)throw new RuntimeException('LIVE or unclassified records exist in '.$table.'. Isolate the TEST dataset first.');
 }
 // Additional Smart Pabili TEST payment/transfer tables cannot carry
 // LIVE/unclassified entries while a shared TEST cleanup is running.
 // Tables without a mode marker must be scoped through their parent order,
 // never deleted wholesale just because this webroot is in Sandbox Mode.
 foreach(['ayoo_sp_v3_attempts','ayoo_sp_v3_reservations',
          'ayoo_sp_purchase_float_transactions','ayoo_sp_fund_transfers',
          'ayoo_sp_purchase_funding'] as $table){
  if(!tcTableExists($pdo,$table))continue;
  $mode=tcModeColumn($pdo,$table);
  if($mode===null)continue;
  $n=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'` WHERE `'.$mode.'`=1 OR `'.$mode.'` IS NULL')->fetchColumn();
  if($n>0)throw new RuntimeException('LIVE or unclassified store transfer records exist in '.$table.'. Reconcile before reset.');
 }
 foreach([
  ['ayoo_wallet_topups',['paid','failed','cancelled','expired']],
  ['ayoo_wallet_withdrawals',['succeeded','failed','rejected','cancelled']],
  ['browser_payment_sessions',['paid','failed','cancelled','expired']]
 ] as [$table,$statuses]){
  if(!tcTableExists($pdo,$table))continue;
  if($deferPendingTestTopups&&$table==='ayoo_wallet_topups')continue;
  $col=tcModeColumn($pdo,$table);
  $allowed=implode(',',array_map(static fn($v)=>$pdo->quote($v),$statuses));
  $sql='SELECT COUNT(*) FROM '.chr(96).$table.chr(96).' WHERE '.chr(96).$col.chr(96).'=0 AND (status IS NULL OR status NOT IN ('.$allowed.'))';
  $pendingCount=(int)$pdo->query($sql)->fetchColumn();
  if($pendingCount>0){
   if($table==='ayoo_wallet_topups'){
    $ids=$pdo->query("SELECT id FROM ayoo_wallet_topups WHERE livemode=0
      AND (status IS NULL OR status NOT IN ('paid','failed','cancelled','expired'))
      ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);
    throw new RuntimeException('Sandbox reset blocked: '.$pendingCount
      .' TEST wallet top-up(s) still pending (IDs: '.implode(',',array_map('intval',$ids))
      .'). Verify the PayMongo TEST checkout outcome first, then cancel or expire it if unpaid. No data deleted.');
   }
   throw new RuntimeException('Sandbox reset blocked: '.$pendingCount
      .' pending payment(s) in '.$table.'. Reconcile provider status before resetting; no data deleted.');
  }
 }
    // V3 store payments may still be queued or have an UNKNOWN provider
    // outcome. Never erase these even in TEST: first reconcile the attempt.
    if(tcTableExists($pdo,'ayoo_sp_v3_attempts')
       &&tcColumnExists($pdo,'ayoo_sp_v3_attempts','livemode')
       &&tcColumnExists($pdo,'ayoo_sp_v3_attempts','status')){
        $pending=(int)$pdo->query("SELECT COUNT(*) FROM ayoo_sp_v3_attempts
          WHERE livemode=0 AND status IN ('queued','submitting','pending','unknown_status')")->fetchColumn();
        if($pending>0)throw new RuntimeException(
          'Pending or uncertain TEST store payment(s) must be reconciled before sandbox reset.');
    }
    // Legacy COD remittance records have no financial_livemode column.
    // Never presume they are safe if current financial records still exist.
    if(tcTableExists($pdo,'ayoo_phase5_cod_remittances')) {
        $pending=(int)$pdo->query("SELECT COUNT(*) FROM ayoo_phase5_cod_remittances WHERE status='pending'")->fetchColumn();
        if($pending>0)throw new RuntimeException('Pending COD remittances must be resolved before sandbox reset.');
    }
}

/**
 * Before an authenticated TEST reset, verify pending topups against the
 * PayMongo TEST Payment Intent. Do not infer unpaid from a NULL payment_id.
 * Cancel only if the TEST provider accepts cancellation and confirms status.
 */
function tcResolveTestTopups(PDO $pdo,array $admin,string $jobId):int {
 if(ayooFinancialLivemode()!==0||!ayooPaymentIsTest())
  throw new RuntimeException('Sandbox TEST mode required for provider reconciliation.');
 if(!tcTableExists($pdo,'ayoo_wallet_topups'))return 0;
 require_once dirname(__DIR__).'/api/v1/_wallet_paymongo.php';
 $rows=$pdo->query("SELECT id,checkout_id,amount_cents FROM ayoo_wallet_topups
   WHERE livemode=0 AND (status IS NULL OR status NOT IN ('paid','failed','cancelled','expired'))
   ORDER BY id LIMIT 11")->fetchAll(PDO::FETCH_ASSOC);
 if(count($rows)>10)throw new RuntimeException('Too many pending TEST topups to reset in one batch. Reconcile manually.');
 $cfg=ayooPaymongoSettings(false);ayooPaymongoAssertConfigured($cfg);
 $n=0;
 foreach($rows as $r){
  $id=(int)$r['id'];$intent=trim((string)$r['checkout_id']);
  if(!preg_match('/^pi_[A-Za-z0-9]+$/D',$intent))
    throw new RuntimeException('Topup #'.$id.' has no supported TEST payment intent. Reset blocked.');
  $uri='/v1/payment_intents/'.rawurlencode($intent);
  $get=static fn()=>ayooPaymongoApi('GET',$uri,null,$cfg);
  $json=$get();$a=$json['data']['attributes']??[];
  if(($json['data']['id']??'')!==$intent || ($a['livemode']??null)!==false
     ||($a['currency']??'')!=='PHP'||(int)($a['amount']??-1)!==(int)$r['amount_cents'])
    throw new RuntimeException('TEST provider ID/mode/amount mismatch for topup #'.$id.'. No reset.');
  $status=(string)($a['status']??'');
  if($status==='succeeded'){
    // PayMongo is paid: use the existing verified, idempotent wallet posting.
    ayooWalletReconcileTopup($pdo,$intent);
    tcAudit($pdo,$admin,$jobId,'test','reset_paid_topup_verified',['topup_id'=>$id]);
    $n++;continue;
  }
  if(in_array($status,['awaiting_payment_method','awaiting_next_action'],true)){
    // The Master Admin requested deletion of TEST transactions only.
    // PayMongo will refuse if payment is already paid/processing.
    ayooPaymongoApi('POST',$uri.'/cancel',null,$cfg);
    $verified=$get();$va=$verified['data']['attributes']??[];
    if(($verified['data']['id']??'')!==$intent || ($va['livemode']??null)!==false
       ||($va['currency']??'')!=='PHP'
       ||(int)($va['amount']??-1)!==(int)$r['amount_cents']
       ||($va['status']??'')!=='cancelled')
      throw new RuntimeException('Provider cancellation cannot be verified for TEST topup #'.$id.'.');
    $status='cancelled';
  }
  if($status!=='cancelled')
    throw new RuntimeException('TEST topup #'.$id.' is '.$status.' at PayMongo. Cannot safely reset yet.');
  $q=$pdo->prepare("UPDATE ayoo_wallet_topups SET status='cancelled'
      WHERE id=? AND livemode=0 AND checkout_id=? AND amount_cents=? AND payment_id IS NULL
       AND status NOT IN ('paid','failed','cancelled','expired')");
  $q->execute([$id,$intent,(int)$r['amount_cents']]);
  tcAudit($pdo,$admin,$jobId,'test','reset_provider_cancelled_topup',
      ['topup_id'=>$id,'local_updated'=>$q->rowCount()===1]);
  $n++;
 }
 return $n;
}

function tcSandboxBackupTables():array {
 return explode(' ','orders pabili_requests pharmacy_requests order_items order_item_configuration_rows order_messages order_reviews order_issues order_status_history rider_job_events ayoo_sp_orders ayoo_sp_purchase_funding ayoo_sp_stock_reports ayoo_sp_events ayoo_sp_items ayoo_sp_requests ayoo_sp_checkout_requests ayoo_sp_v3_reservations ayoo_sp_v3_authorizations ayoo_sp_v3_attempts ayoo_sp_v3_risk_events ayoo_sp_v3_incidents ayoo_sp_v3_proofs ayoo_sp_v3_proof_challenges ayoo_order_item_selection_snapshots ayoo_pabili_catalog_order_snapshots ayoo_pabili_order_flow ayoo_phase4_pickup_events ayoo_phase4_pickup_state ayoo_phase3_checkout_requests ayoo_phase3_order_financials ayoo_phase2_operating_expenses ayoo_phase2_order_financials ayoo_phase2_dispatch ayoo_order_receipts ayoo_so_order_branches pabili_status_history rider_pabili_job_events pharmacy_request_history rider_pharmacy_job_events ayoo_phase6_ledger_lines ayoo_phase6_events ayoo_phase6_settlements ayoo_phase6_payout_batches ayoo_phase6_vendor_pending ayoo_phase6_vendor_protection financial_adjustments vendor_payout_requests rider_payout_requests ayoo_phase5_cod_allocations ayoo_phase5_cod_audit ayoo_phase5_cod_alerts ayoo_phase5_cod_incidents ayoo_phase5_cod_remittances ayoo_phase5_cod_obligations rider_cod_remittances ayoo_wallet_entries ayoo_wallet_events ayoo_wallet_accounts ayoo_wallet_handoffs ayoo_wallet_legacy_deliveries ayoo_wallet_topups ayoo_wallet_withdrawals browser_payment_sessions paymongo_webhook_events ayoo_sp_purchase_float_transactions ayoo_sp_v2_cashier_totals ayoo_sp_v3_webhooks ayoo_sp_v3_fund_snapshots ayoo_sp_fund_transfers promotion_redemptions ayoo_dispatch_assignments ayoo_dispatch_offers ayoo_dispatch_logs ayoo_call_signals ayoo_call_locks ayoo_call_qa_bookings ayoo_calls ayoo_sp_purchase_float_accounts ayoo_order_display_sequence ayoo_rider_cod_policy ayoo_phase5_rider_cod_accounts riders system_settings');
}

function tcDeleteDirect(PDO $pdo, string $table, string $operation): int
{
    if (!tcTableExists($pdo,$table)) return 0;
    $column=tcModeColumn($pdo,$table);
    if ($operation==='test' && $column===null) return 0;
    $sql='DELETE FROM `'.str_replace('`','``',$table).'`'.($operation==='test'?' WHERE `'.$column.'`=0':'');
    return $pdo->exec($sql);
}

function tcBackup(PDO $pdo, string $table, string $operation, string $prefix, ?string $selectSql = null): int
{
    if (!tcTableExists($pdo,$table)) return 0;
    $backup=substr($prefix.preg_replace('/[^a-zA-Z0-9_]/','_',$table),0,64);
    if ($selectSql===null) {
        $column=tcModeColumn($pdo,$table);
        if ($operation==='test' && $column===null) return 0;
        $selectSql='SELECT * FROM `'.$table.'`'.($operation==='test'?' WHERE `'.$column.'`=0':'');
    }
    if(tcTableExists($pdo,$backup))return 0; // Do not overwrite an existing snapshot.
    $pdo->exec('CREATE TABLE `'.$backup.'` LIKE `'.$table.'`');
    return $pdo->exec('INSERT INTO `'.$backup.'` '.$selectSql);
}

/**
 * Delete every TEST order's dependent rows before deleting parent orders.
 * Tables from newer Smart Pabili V2/V3 flows may have no livemode column,
 * so deleting them solely through tcDeleteDirect() silently skips them.
 *
 * Query the actual FK graph and delete leaf children first. Never turn off
 * foreign_key_checks or delete rows belonging to LIVE orders.
 */
function tcDeleteOrderChildren(PDO $pdo, string $operation): int
{
    $test=$operation==='test';$n=0;
    $orderChildren=[
      'ayoo_sp_v3_proof_challenges','ayoo_sp_v3_proofs',
      'ayoo_sp_v3_webhooks','ayoo_sp_v3_risk_events','ayoo_sp_v3_incidents',
      'ayoo_sp_v3_attempts','ayoo_sp_v3_authorizations','ayoo_sp_v3_reservations',
      'ayoo_sp_purchase_float_transactions','ayoo_sp_v2_cashier_totals',
      'ayoo_sp_fund_transfers','ayoo_sp_purchase_funding',
      'ayoo_sp_stock_reports','ayoo_sp_events','ayoo_sp_requests',
      'ayoo_sp_items','ayoo_sp_orders','ayoo_sp_checkout_requests',
      'ayoo_pabili_catalog_order_snapshots','ayoo_pabili_order_flow',
      'ayoo_phase4_pickup_events','ayoo_phase4_pickup_state',
      'ayoo_phase3_checkout_requests','ayoo_phase3_order_financials',
      'ayoo_phase2_operating_expenses','ayoo_phase2_order_financials',
      'ayoo_phase2_dispatch','ayoo_order_receipts','ayoo_so_order_branches',
      'ayoo_dispatch_assignments','ayoo_dispatch_offers','ayoo_dispatch_logs',
      'promotion_redemptions','order_messages','order_reviews','order_issues',
      'order_status_history','rider_job_events'
    ];
    $eligible=[];
    foreach($orderChildren as $table){
      if(tcTableExists($pdo,$table)&&tcColumnExists($pdo,$table,'order_id'))$eligible[$table]=true;
    }
    // The preflight requires ZERO LIVE/unclassified orders, but still filter
    // every deletion through its original TEST order ID.
    $q=$pdo->query("SELECT TABLE_NAME,REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
      WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL");
    $refs=$q->fetchAll(PDO::FETCH_ASSOC);
    while($eligible){
      $next=null;
      foreach(array_keys($eligible) as $table){
        $blocked=false;
        foreach($refs as $ref){
          if($ref['REFERENCED_TABLE_NAME']===$table
            &&$ref['TABLE_NAME']!==$table
            &&isset($eligible[$ref['TABLE_NAME']])){$blocked=true;break;}
        }
        if(!$blocked){$next=$table;break;}
      }
      if($next===null)throw new RuntimeException(
        'TEST order cleanup has a foreign-key cycle. No constraints were disabled; Admin review required.');
      $sql=$test
        ?"DELETE c FROM `$next` c JOIN orders o ON o.id=c.order_id WHERE o.financial_livemode=0"
        :"DELETE FROM `$next`";
      $n+=(int)$pdo->exec($sql);
      unset($eligible[$next]);
    }
    // Selection snapshots reference order_items without cascade-delete.
    // They have no livemode marker: scope through their owning TEST order.
    if(tcTableExists($pdo,'ayoo_order_item_selection_snapshots')
       &&tcTableExists($pdo,'order_items')){
        $n+=(int)$pdo->exec($test
          ?'DELETE v FROM ayoo_order_item_selection_snapshots v
              JOIN order_items i ON i.id=v.order_item_id
              JOIN orders o ON o.id=i.order_id WHERE o.financial_livemode=0'
          :'DELETE FROM ayoo_order_item_selection_snapshots');
    }
    // Item configurations must be deleted before the order_items parent.
    if(tcTableExists($pdo,'order_item_configuration_rows')&&tcTableExists($pdo,'order_items')){
      $n+=(int)$pdo->exec($test
       ?'DELETE c FROM order_item_configuration_rows c JOIN order_items i ON i.id=c.order_item_id JOIN orders o ON o.id=i.order_id WHERE o.financial_livemode=0'
       :'DELETE FROM order_item_configuration_rows');
    }
    if(tcTableExists($pdo,'order_items')){
      $n+=(int)$pdo->exec($test
       ?'DELETE i FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.financial_livemode=0'
       :'DELETE FROM order_items');
    }
    foreach([
      ['pabili_status_history','pabili_requests','pabili_id'],
      ['rider_pabili_job_events','pabili_requests','pabili_id'],
      ['pharmacy_request_history','pharmacy_requests','pharmacy_request_id'],
      ['rider_pharmacy_job_events','pharmacy_requests','pharmacy_request_id']
    ] as [$child,$parent,$field]){
      if(!tcTableExists($pdo,$child)||!tcTableExists($pdo,$parent))continue;
      $sql=$test
       ?"DELETE h FROM `$child` h JOIN `$parent` p ON p.id=h.`$field` WHERE p.financial_livemode=0"
       :"DELETE FROM `$child`";
      $n+=(int)$pdo->exec($sql);
    }
    return $n;
}

function tcDeleteTestMoneyChildren(PDO $pdo): int
{
    $n=0;
    if(tcTableExists($pdo,'ayoo_phase6_ledger_lines')&&tcTableExists($pdo,'ayoo_phase6_events'))$n+=$pdo->exec('DELETE l FROM ayoo_phase6_ledger_lines l JOIN ayoo_phase6_events e ON e.id=l.event_id WHERE e.livemode=0');
    if(tcTableExists($pdo,'ayoo_wallet_entries')&&tcTableExists($pdo,'ayoo_wallet_events'))$n+=$pdo->exec('DELETE e FROM ayoo_wallet_entries e JOIN ayoo_wallet_events v ON v.id=e.event_id WHERE v.livemode=0');
    return $n;
}

function tcDeleteTestCod(PDO $pdo): int
{
    if(!tcTableExists($pdo,'ayoo_phase5_cod_obligations'))return 0;
    $n=0;$scope="((o.service='order' AND EXISTS(SELECT 1 FROM orders x WHERE x.id=o.service_id AND x.financial_livemode=0)) OR (o.service='pabili' AND EXISTS(SELECT 1 FROM pabili_requests x WHERE x.id=o.service_id AND x.financial_livemode=0)) OR (o.service='pharmacy' AND EXISTS(SELECT 1 FROM pharmacy_requests x WHERE x.id=o.service_id AND x.financial_livemode=0)))";
    if(tcTableExists($pdo,'ayoo_phase5_cod_allocations'))$n+=$pdo->exec("DELETE a FROM ayoo_phase5_cod_allocations a JOIN ayoo_phase5_cod_obligations o ON o.id=a.obligation_id WHERE $scope");
    foreach(['ayoo_phase5_cod_alerts','ayoo_phase5_cod_incidents','ayoo_phase5_cod_audit'] as $table){if(tcTableExists($pdo,$table)&&tcColumnExists($pdo,$table,'obligation_id'))$n+=$pdo->exec("DELETE a FROM `$table` a JOIN ayoo_phase5_cod_obligations o ON o.id=a.obligation_id WHERE $scope");}
    $n+=$pdo->exec("DELETE o FROM ayoo_phase5_cod_obligations o WHERE $scope");
    return $n;
}

function tcRestoreCodAllocation(PDO $pdo): int
{
    $n=0;
    if(tcTableExists($pdo,'ayoo_rider_cod_policy'))$n+=$pdo->exec("UPDATE ayoo_rider_cod_policy SET allocation_mode='credit_limit',default_limit=2000.00 WHERE id=1");
    if(tcTableExists($pdo,'ayoo_phase5_rider_cod_accounts'))$n+=$pdo->exec('UPDATE ayoo_phase5_rider_cod_accounts SET limit_override=NULL,manual_restricted=0,restriction_reason=NULL,restricted_by=NULL,restricted_at_utc=NULL');
    return $n;
}

function tcRecalculateWalletAccounts(PDO $pdo): int
{
    if(!tcTableExists($pdo,'ayoo_wallet_accounts')||!tcTableExists($pdo,'ayoo_wallet_entries'))return 0;
    return $pdo->exec('UPDATE ayoo_wallet_accounts a LEFT JOIN (SELECT account_id,COALESCE(SUM(amount_cents),0) balance FROM ayoo_wallet_entries GROUP BY account_id) x ON x.account_id=a.id SET a.balance_cents=COALESCE(x.balance,0)');
}

/**
 * A zero-balance TEST reset also resets the *virtual* purchase budget.
 * It is not a wallet debit, COD settlement or PayMongo transfer.
 * system_settings was backed up in reset step 3.
 */
/** Restore Sandbox rider purchase float to zero without altering LIVE float. */
function tcResetSandboxPurchaseFloat(PDO $pdo): int
{
    if(ayooFinancialLivemode()!==0 || ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')
        throw new RuntimeException('TEST purchase float reset is disabled in LIVE mode.');
    if(!tcTableExists($pdo,'ayoo_sp_purchase_float_accounts'))return 0;
    foreach(['livemode','balance_cents','authorized_limit_cents','revision'] as $col){
        if(!tcColumnExists($pdo,'ayoo_sp_purchase_float_accounts',$col))
            throw new RuntimeException('Unexpected purchase float schema; manual review required.');
    }
    $n=$pdo->exec("UPDATE ayoo_sp_purchase_float_accounts
                   SET balance_cents=0,authorized_limit_cents=0,revision=revision+1
                   WHERE livemode=0");
    return (int)$n;
}

function tcResetSandboxPurchaseBudget(PDO $pdo): int
{
    if (ayooFinancialLivemode()!==0 || ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')
        throw new RuntimeException('Sandbox-only virtual balance reset blocked by LIVE mode.');
    if (!tcTableExists($pdo,'system_settings'))
        throw new RuntimeException('System settings table is missing.');
    $q=$pdo->prepare("UPDATE system_settings SET setting_value='0'
                      WHERE setting_key='ayoo_sandbox_purchase_fund_cents'");
    $q->execute();
    return $q->rowCount();
}

/** Fail visibly rather than claim success while TEST financial rows remain. */
function tcVerifyZeroTestMoney(PDO $pdo): void
{
    foreach([
       'orders','pabili_requests','pharmacy_requests','financial_adjustments',
       'vendor_payout_requests','rider_payout_requests','ayoo_wallet_events',
       'ayoo_wallet_topups','ayoo_wallet_withdrawals','browser_payment_sessions',
       'ayoo_phase6_events','ayoo_phase6_settlements','ayoo_sp_v3_attempts',
       'ayoo_sp_v3_reservations','ayoo_sp_purchase_float_transactions',
       'ayoo_sp_fund_transfers','ayoo_sp_purchase_funding'
    ] as $table){
        if(!tcTableExists($pdo,$table))continue;
        $mode=tcModeColumn($pdo,$table);
        if($mode===null)continue;
        $remaining=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`
                            WHERE `'.$mode.'`=0')->fetchColumn();
        if($remaining!==0)
            throw new RuntimeException("TEST reset incomplete: {$remaining} record(s) remain in {$table}. Contact Admin; do not enable LIVE.");
    }
    if(tcTableExists($pdo,'ayoo_sp_purchase_float_accounts')){
        if(!tcColumnExists($pdo,'ayoo_sp_purchase_float_accounts','livemode'))
            throw new RuntimeException('Cannot verify purchase float: financial mode column is missing.');
        $n=(int)$pdo->query("SELECT COUNT(*) FROM ayoo_sp_purchase_float_accounts
                            WHERE livemode=0 AND (balance_cents<>0 OR authorized_limit_cents<>0)")->fetchColumn();
        if($n>0)throw new RuntimeException("TEST reset incomplete: {$n} rider purchase float balance(s) remain.");
    }
    if(tcTableExists($pdo,'ayoo_wallet_accounts') && tcColumnExists($pdo,'ayoo_wallet_accounts','balance_cents')){
        $nonzero=(int)$pdo->query('SELECT COUNT(*) FROM ayoo_wallet_accounts WHERE balance_cents<>0')->fetchColumn();
        if($nonzero>0)
            throw new RuntimeException("TEST reset incomplete: {$nonzero} wallet account balance(s) remain. Do not enable LIVE.");
    }
    if(tcTableExists($pdo,'system_settings')){
        $q=$pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='ayoo_sandbox_purchase_fund_cents' LIMIT 1");
        $budget=$q->fetchColumn();
        if($budget!==false && (int)$budget!==0)
            throw new RuntimeException('TEST virtual purchase budget did not reset to zero.');
    }
}

function tcSetMaintenance(PDO $pdo, string $value): void
{
    $q=$pdo->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='maintenance_mode'");$q->execute([$value]);
}

function tcRunStep(PDO $pdo, array $job): array
{
    $operation=(string)$job['operation'];$step=(int)$job['current_step']+1;$prefix=(string)$job['backup_prefix'];$affected=0;$message='';
    if($step===1){
      tcSetMaintenance($pdo,'1');$message='Verifying TEST PayMongo payments before reset';
      if($operation==='test'){
       $affected+=tcBackup($pdo,'ayoo_wallet_topups','all',$prefix);
       $actor=['id'=>(int)$job['actor_user_id'],'email'=>(string)$job['actor_email']];
       $affected+=tcResolveTestTopups($pdo,$actor,(string)$job['public_id']);
       tcSandboxPreflight($pdo);
      }
    }elseif($step===2){$message='Backing up orders and service requests';$affected+=tcBackup($pdo,'orders',$operation,$prefix);$affected+=tcBackup($pdo,'pabili_requests',$operation,$prefix);$affected+=tcBackup($pdo,'pharmacy_requests',$operation,$prefix);if(tcTableExists($pdo,'order_items'))$affected+=tcBackup($pdo,'order_items',$operation,$prefix,$operation==='test'?'SELECT i.* FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.financial_livemode=0':null);
    }elseif($step===3){$message='Backing up wallets, COD and settlements';if($operation==='test'){if(tcTableExists($pdo,'ayoo_wallet_accounts'))$affected+=tcBackup($pdo,'ayoo_wallet_accounts',$operation,$prefix,'SELECT * FROM ayoo_wallet_accounts');if(tcTableExists($pdo,'ayoo_wallet_entries')&&tcTableExists($pdo,'ayoo_wallet_events'))$affected+=tcBackup($pdo,'ayoo_wallet_entries',$operation,$prefix,'SELECT e.* FROM ayoo_wallet_entries e JOIN ayoo_wallet_events v ON v.id=e.event_id WHERE v.livemode=0');if(tcTableExists($pdo,'ayoo_phase6_ledger_lines')&&tcTableExists($pdo,'ayoo_phase6_events'))$affected+=tcBackup($pdo,'ayoo_phase6_ledger_lines',$operation,$prefix,'SELECT l.* FROM ayoo_phase6_ledger_lines l JOIN ayoo_phase6_events e ON e.id=l.event_id WHERE e.livemode=0');}foreach(['ayoo_wallet_accounts','ayoo_wallet_events','ayoo_wallet_entries','ayoo_wallet_topups','ayoo_wallet_withdrawals','ayoo_phase5_cod_allocations','ayoo_phase5_cod_remittances','ayoo_phase5_cod_obligations','ayoo_phase6_settlements','ayoo_phase6_events','ayoo_phase6_ledger_lines','financial_adjustments','vendor_payout_requests','rider_payout_requests','browser_payment_sessions','paymongo_webhook_events'] as $t){if($operation==='test'&&in_array($t,['ayoo_wallet_accounts','ayoo_wallet_entries','ayoo_phase6_ledger_lines'],true))continue;$affected+=tcBackup($pdo,$t,$operation,$prefix);}
        // Every destructive target is snapshotted before step 4 starts.
        foreach(tcSandboxBackupTables() as $table){
            if(!tcTableExists($pdo,$table))continue;
            $affected+=tcBackup($pdo,$table,'all',$prefix);
        }
    }elseif($step===4){tcSandboxPreflight($pdo);$message='Clearing settlement, payout and COD records';if($operation==='test'){$affected+=tcDeleteTestMoneyChildren($pdo);$affected+=tcDeleteTestCod($pdo);}foreach(['ayoo_phase6_ledger_lines','ayoo_phase6_events','ayoo_phase6_settlements','ayoo_phase6_payout_batches','ayoo_phase6_vendor_pending','ayoo_phase6_vendor_protection','financial_adjustments','vendor_payout_requests','rider_payout_requests','ayoo_phase5_cod_allocations','ayoo_phase5_cod_audit','ayoo_phase5_cod_alerts','ayoo_phase5_cod_incidents','ayoo_phase5_cod_remittances','ayoo_phase5_cod_obligations','rider_cod_remittances'] as $t)$affected+=tcDeleteDirect($pdo,$t,$operation);
        if($operation==='test'){
            // Legacy COD remittances/audit have no livemode marker. The
            // preflight required zero LIVE financial records before deletion.
            foreach(['ayoo_phase5_cod_allocations','ayoo_phase5_cod_audit',
                     'ayoo_phase5_cod_alerts','ayoo_phase5_cod_incidents',
                     'ayoo_phase5_cod_remittances','rider_cod_remittances'] as $table){
                if(tcTableExists($pdo,$table))$affected+=$pdo->exec('DELETE FROM '.chr(96).$table.chr(96));
            }
        }
    }elseif($step===5){$message='Clearing AYOO Pay and payment-provider records';if($operation==='test')$affected+=tcDeleteTestMoneyChildren($pdo);foreach(['ayoo_wallet_entries','ayoo_wallet_events','ayoo_wallet_handoffs','ayoo_wallet_legacy_deliveries','ayoo_wallet_topups','ayoo_wallet_withdrawals','ayoo_wallet_accounts','browser_payment_sessions','paymongo_webhook_events'] as $t)$affected+=tcDeleteDirect($pdo,$t,$operation);if($operation==='test')$affected+=tcRecalculateWalletAccounts($pdo);
    }elseif($step===6){$message='Clearing shopping funds, proofs and operational history';
      if($operation==='test'&&tcTableExists($pdo,'ayoo_sp_v3_webhooks')
          &&tcTableExists($pdo,'ayoo_sp_v3_attempts')){
        // Webhook receipts have only attempt_id (no livemode or order_id).
        // Delete through their TEST payment attempt before deleting attempts.
        $affected+=(int)$pdo->exec('DELETE w FROM ayoo_sp_v3_webhooks w
          JOIN ayoo_sp_v3_attempts a ON a.id=w.attempt_id WHERE a.livemode=0');
      }foreach(['ayoo_sp_purchase_float_transactions','ayoo_sp_v2_cashier_totals','ayoo_sp_v3_webhooks','ayoo_sp_v3_fund_snapshots','ayoo_sp_v3_proof_challenges','ayoo_sp_v3_proofs','ayoo_sp_v3_incidents','ayoo_sp_v3_risk_events','ayoo_sp_v3_attempts','ayoo_sp_v3_authorizations','ayoo_sp_v3_reservations','ayoo_sp_fund_transfers','ayoo_sp_purchase_funding','ayoo_sp_stock_reports','ayoo_sp_events','ayoo_sp_items','ayoo_sp_requests','ayoo_sp_checkout_requests','ayoo_sp_orders','ayoo_pabili_catalog_order_snapshots','ayoo_pabili_order_flow','promotion_redemptions','ayoo_dispatch_assignments','ayoo_dispatch_offers','ayoo_dispatch_logs','rider_job_events','rider_pabili_job_events','rider_pharmacy_job_events','ayoo_call_signals','ayoo_call_locks','ayoo_call_qa_bookings','ayoo_calls'] as $t){
        // Per-order TEST tables require a JOIN to orders and child-first FK
        // deletion. Their livemode marker alone must not bypass dependencies.
        if($operation==='test'&&tcTableExists($pdo,$t)&&tcColumnExists($pdo,$t,'order_id'))continue;
        $affected+=tcDeleteDirect($pdo,$t,$operation);
      }
      $affected+=tcDeleteOrderChildren($pdo,$operation);
    }elseif($step===7){$message='Deleting transaction parents';foreach(['orders','pabili_requests','pharmacy_requests'] as $t)$affected+=tcDeleteDirect($pdo,$t,$operation);
    }elseif($step===8){$message='Restoring rider COD limit and zeroing virtual TEST purchase fund';$affected+=tcRestoreCodAllocation($pdo);if($operation==='test'){$affected+=tcResetSandboxPurchaseBudget($pdo);$affected+=tcResetSandboxPurchaseFloat($pdo);}if($operation==='all'){if(tcTableExists($pdo,'ayoo_sp_purchase_float_accounts'))$affected+=$pdo->exec('UPDATE ayoo_sp_purchase_float_accounts SET balance_cents=0,revision=revision+1');if(tcTableExists($pdo,'ayoo_order_display_sequence'))$affected+=$pdo->exec('DELETE FROM ayoo_order_display_sequence');}if(tcTableExists($pdo,'riders'))$affected+=$pdo->exec("UPDATE riders SET online_status='offline',auto_accept_enabled=0,dispatch_available_since=NULL");
    }elseif($step===9){$message='Verifying that targeted transactions are zero';$where=$operation==='test'?' WHERE financial_livemode=0':'';$left=(int)$pdo->query('SELECT COUNT(*) FROM orders'.$where)->fetchColumn();if($left!==0)throw new RuntimeException("Verification failed: $left targeted order(s) remain.");if($operation==='test')tcVerifyZeroTestMoney($pdo);
    }elseif($step===10){$message='Reset completed; restoring normal access';tcSetMaintenance($pdo,(string)$job['previous_maintenance']);}
    else throw new RuntimeException('Invalid reset step.');
    $progress=min(100,$step*10);return ['step'=>$step,'progress'=>$progress,'message'=>$message,'affected'=>$affected,'done'=>$step>=10];
}

$admin=tcMaster();$pdo=adminDb();tcTables($pdo);
try{
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new RuntimeException('POST required.');
    $input=json_decode((string)file_get_contents('php://input'),true);if(!is_array($input))$input=$_POST;$_POST['csrf']=(string)($input['csrf']??'');verifyCsrf();$action=(string)($input['action']??'status');
    if($action==='sandbox_fund_set'){
        if(ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')
            throw new RuntimeException('Production is LIVE-only. Sandbox fund changes are disabled on this server.');
        // Master Admin, CSRF, Admin password and TEST-only mode are mandatory.
        if(ayooFinancialLivemode()!==0 || !ayooPaymentIsTest())
            throw new RuntimeException('Switch to Sandbox Mode before setting virtual funds.');
        tcPassword($pdo,$admin,(string)($input['password']??''));
        $newCents=ayooSpTestFundParse(trim((string)($input['amount']??'')));
        $busy=(int)$pdo->query("SELECT COUNT(*) FROM ayoo_transaction_reset_jobs WHERE status IN ('queued','running')")->fetchColumn();
        if($busy>0)throw new RuntimeException('Finish the Sandbox Data reset before changing virtual funds.');
        $pdo->beginTransaction();
        try {
            // Lock the same row read FOR UPDATE by purchase reservations.
            $old=ayooSpTestFundStatus($pdo,true);
            if($newCents<$old['spent_cents']+$old['reserved_cents'])
                throw new RuntimeException('Virtual fund cannot be lower than money already spent or reserved.');
            $q=$pdo->prepare("INSERT INTO system_settings
              (setting_key,setting_value,setting_group,description,updated_by)
              VALUES('ayoo_sandbox_purchase_fund_cents',?,'sandbox',
                     'TEST-only virtual AYOO Purchase Fund budget; never real PayMongo cash',?)
              ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),
                  setting_group=VALUES(setting_group),description=VALUES(description),
                  updated_by=VALUES(updated_by)");
            $q->execute([(string)$newCents,(int)$admin['id']]);
            $next=ayooSpTestFundStatus($pdo,true);
            tcAudit($pdo,$admin,str_repeat('0',32),'mode','sandbox_purchase_fund_set',[
                'previous_cents'=>$old['total_cents'],'new_cents'=>$newCents,
                'spent_cents'=>$old['spent_cents'],'reserved_cents'=>$old['reserved_cents'],
                'test_only'=>true,'real_money_moved'=>false]);
            adminAudit($pdo,(int)$admin['id'],'sandbox.purchase_fund_set','system_settings',0,[
                'previous_cents'=>$old['total_cents'],'new_cents'=>$newCents,
                'test_only'=>true]);
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        tcJson(['success'=>true,'message'=>'Sandbox Purchase Fund saved. No real PayMongo balance changed.',
            'fund'=>$next]);
    }
    if($action==='mode'){
        tcPassword($pdo,$admin,(string)($input['password']??''));$mode=(string)($input['mode']??'');$phrase=(string)($input['confirmation']??'');
        if(!in_array($mode,['test','live'],true))throw new RuntimeException('Invalid payment mode.');
        if($mode==='test' && ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')
            throw new RuntimeException('Production LIVE-only lock is enabled. Open the future separate TEST website instead.');
        if($phrase!==($mode==='live'?'ENABLE LIVE':'ENABLE TEST'))throw new RuntimeException('Type the exact confirmation phrase.');
        if($mode==='live'){foreach(['PAYMONGO_LIVE_PUBLIC_KEY'=>'pk_live_','PAYMONGO_LIVE_SECRET_KEY'=>'sk_live_','PAYMONGO_LIVE_WEBHOOK_SECRET'=>''] as $key=>$prefix){$value=ayooEnv($key);if($value===''||($prefix!==''&&!str_starts_with($value,$prefix)))throw new RuntimeException('Complete and verify all LIVE PayMongo credentials first.');}}
        $busy=(int)$pdo->query("SELECT COUNT(*) FROM ayoo_transaction_reset_jobs WHERE status IN ('queued','running')")->fetchColumn();
        if($busy>0)throw new RuntimeException('Finish or cancel the sandbox reset before switching payment mode.');
        $current=ayooFinancialLivemode();$active=0;foreach(['orders','pabili_requests','pharmacy_requests'] as $t){if(!tcTableExists($pdo,$t))continue;$c=tcModeColumn($pdo,$t);if($c)$active+=(int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE `$c`=$current AND status NOT IN ('delivered','cancelled','rejected')")->fetchColumn();}if($active>0)throw new RuntimeException("Finish or cancel $active active transaction(s) before switching mode.");
        ayooPaymentWriteMode($mode,(string)$admin['email']);tcAudit($pdo,$admin,str_repeat('0',32),'mode','payment_mode_changed',['from'=>$current?'live':'test','to'=>$mode]);adminAudit($pdo,(int)$admin['id'],'transactions.payment_mode','system',0,['mode'=>$mode]);tcJson(['success'=>true,'mode'=>$mode,'message'=>'Payment mode changed to '.strtoupper($mode).'.']);
    }
    if($action==='start'){
        if(ayooEnv('AYOO_PRODUCTION_LOCK','0')==='1')
            throw new RuntimeException('Production LIVE-only lock prevents financial sandbox resets.');
        tcPassword($pdo,$admin,(string)($input['password']??''));$operation=(string)($input['operation']??'');$expected='DELETE TEST TRANSACTIONS';
        if($operation!=='test'||!hash_equals($expected,(string)($input['confirmation']??'')))throw new RuntimeException('TEST transaction reset confirmation is invalid.');
        $busy=(int)$pdo->query("SELECT COUNT(*) FROM ayoo_transaction_reset_jobs WHERE status IN ('queued','running')")->fetchColumn();if($busy)throw new RuntimeException('Another transaction reset is already running.');
        tcSandboxPreflight($pdo,true);
        $id=bin2hex(random_bytes(16));$prefix='ayoo_bak_'.gmdate('ymd_His').'_'.substr($id,0,8).'_';$previous=adminSetting($pdo,'maintenance_mode','0');
        $q=$pdo->prepare('INSERT INTO ayoo_transaction_reset_jobs(public_id,operation,actor_user_id,actor_email,previous_maintenance,backup_prefix) VALUES(?,?,?,?,?,?)');$q->execute([$id,$operation,(int)$admin['id'],(string)$admin['email'],$previous,$prefix]);tcAudit($pdo,$admin,$id,$operation,'reset_queued',['backup_prefix'=>$prefix]);adminAudit($pdo,(int)$admin['id'],'transactions.reset_queued','system',0,['job'=>$id,'operation'=>$operation]);tcJson(['success'=>true,'job_id'=>$id]);
    }
    $jobId=(string)($input['job_id']??'');if(!preg_match('/^[a-f0-9]{32}$/',$jobId))throw new RuntimeException('Invalid reset job.');
    $q=$pdo->prepare('SELECT * FROM ayoo_transaction_reset_jobs WHERE public_id=? AND actor_user_id=?');$q->execute([$jobId,(int)$admin['id']]);$job=$q->fetch(PDO::FETCH_ASSOC);if(!$job)throw new RuntimeException('Reset job not found.');
    if($action==='step'&&in_array($job['status'],['queued','running'],true)){
        if($job['status']==='queued')$pdo->prepare("UPDATE ayoo_transaction_reset_jobs SET status='running',started_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([(int)$job['id']]);
        try{$result=tcRunStep($pdo,$job);$counters=json_decode((string)($job['counters_json']??'{}'),true)?:[];$counters['step_'.$result['step'].'_affected']=$result['affected'];$status=$result['done']?'completed':'running';$q=$pdo->prepare('UPDATE ayoo_transaction_reset_jobs SET status=?,current_step=?,progress=?,status_message=?,counters_json=?,completed_at_utc=IF(?=\'completed\',UTC_TIMESTAMP(6),completed_at_utc) WHERE id=?');$q->execute([$status,$result['step'],$result['progress'],$result['message'],json_encode($counters),$status,(int)$job['id']]);if($result['done']){tcAudit($pdo,$admin,$jobId,(string)$job['operation'],'reset_completed',$counters);adminAudit($pdo,(int)$admin['id'],'transactions.reset_completed','system',0,['job'=>$jobId,'operation'=>$job['operation']]);}}
        catch(Throwable $e){tcSetMaintenance($pdo,(string)$job['previous_maintenance']);$pdo->prepare("UPDATE ayoo_transaction_reset_jobs SET status='failed',error_message=?,status_message='Reset stopped safely' WHERE id=?")->execute([substr($e->getMessage(),0,1000),(int)$job['id']]);tcAudit($pdo,$admin,$jobId,(string)$job['operation'],'reset_failed',['message'=>$e->getMessage()]);throw $e;}
        $q=$pdo->prepare('SELECT * FROM ayoo_transaction_reset_jobs WHERE public_id=? AND actor_user_id=?');$q->execute([$jobId,(int)$admin['id']]);$job=$q->fetch(PDO::FETCH_ASSOC);
    }
    tcJson(['success'=>true,'job'=>['id'=>$job['public_id'],'operation'=>$job['operation'],'status'=>$job['status'],'step'=>(int)$job['current_step'],'progress'=>(int)$job['progress'],'message'=>$job['status_message'],'error'=>$job['error_message'],'backup_prefix'=>$job['backup_prefix']]]);
}catch(Throwable $e){tcJson(['success'=>false,'message'=>$e instanceof PDOException?'Database reset stopped: '.$e->getMessage():$e->getMessage()],400);}
