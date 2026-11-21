<?php
declare(strict_types=1);
// CLI read-only assessment. No write SQL, no network calls or credentials output.
if(PHP_SAPI!=='cli'){
    http_response_code(404);
    exit('Not found.');
}
try{
    $pdo=require dirname(__DIR__).'/config/database.php';
    if(!$pdo instanceof PDO)throw new RuntimeException('Database connection unavailable.');
    $tableReady=static function(PDO $db,string $table):bool{
        $q=$db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
        $q->execute([$table]);return (int)$q->fetchColumn()>0;
    };
    $modeColumn=static function(PDO $db,string $table):?string{
        $q=$db->prepare("SELECT COLUMN_NAME FROM information_schema.columns
              WHERE table_schema=DATABASE() AND table_name=?
                AND column_name IN('financial_livemode','livemode')
              ORDER BY CASE column_name WHEN 'financial_livemode' THEN 0 ELSE 1 END LIMIT 1");
        $q->execute([$table]);return ($q->fetchColumn()?:null);
    };
    $report=['safe_to_auto_enable'=>false,
        'transactions'=>['test'=>0,'live'=>0,'unclassified'=>0],
        'tables'=>[],'cod'=>[],'blockers'=>[]];
    foreach(['orders','pabili_requests','pharmacy_requests'] as $table){
        if(!$tableReady($pdo,$table)){$report['blockers'][]="Missing transaction table: {$table}";continue;}
        $column=$modeColumn($pdo,$table);
        if(!$column){$report['blockers'][]="Unclassified financial table: {$table}";continue;}
        $q=$pdo->query("SELECT `{$column}` financial_mode,COUNT(*) records FROM `{$table}` GROUP BY `{$column}`");
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as $row){
            $key=$row['financial_mode']===null?'unclassified':((int)$row['financial_mode']===1?'live':'test');
            $report['transactions'][$key]+=(int)$row['records'];
        }
        $report['tables'][$table]=$rows;
    }
    if($report['transactions']['unclassified']>0)
        $report['blockers'][]='Unclassified TEST/LIVE order history requires Finance review.';
    foreach(['ayoo_phase5_cod_obligations','ayoo_phase5_cod_remittances',
             'ayoo_phase5_rider_cod_accounts','rider_cod_remittances',
             'ayoo_phase5_cod_incidents'] as $table){
        if(!$tableReady($pdo,$table))continue;
        $count=(int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        $field=$modeColumn($pdo,$table);
        $report['cod'][$table]=['rows'=>$count,'mode_column'=>$field];
        if($count>0 && $field===null)
            $report['blockers'][]="Shared COD data in {$table} ({$count} rows) lacks a TEST/LIVE mode marker or verified parent relationship.";
        if($field!==null){
            $n=(int)$pdo->query("SELECT COUNT(*) FROM `{$table}` WHERE `{$field}` IS NULL")->fetchColumn();
            if($n>0)$report['blockers'][]="Ambiguous COD mode in {$table}: {$n} unclassified rows.";
        }
    }
    foreach(['browser_payment_sessions','ayoo_wallet_topups',
             'ayoo_wallet_withdrawals','ayoo_wallet_events',
             'ayoo_phase6_events'] as $table){
        if(!$tableReady($pdo,$table))continue;
        $field=$modeColumn($pdo,$table);
        if($field===null){
            if((int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn()>0)
                $report['blockers'][]="Payment table {$table} has no mode column.";
            continue;
        }
        $n=(int)$pdo->query("SELECT COUNT(*) FROM `{$table}` WHERE `{$field}` IS NULL")->fetchColumn();
        if($n>0)$report['blockers'][]="Payment table {$table} has {$n} unclassified rows.";
    }
    // A report with no known blocker is NOT proof that every application query,
    // webhook or COD allocation path is mode-aware. Never automatically enable
    // live transfer or clear the merchant QR kill switch from these results.
    $report['read_only']=true;$report['checks_complete']=true;
    echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $error){
    fwrite(STDERR,"Read-only isolation assessment failed: ".get_class($error).PHP_EOL);
    exit(1);
}
