<?php
declare(strict_types=1);

function adminEnsureTrashTable(PDO $pdo): void
{
    // Existing tables need no DDL; CREATE IF NOT EXISTS still implicitly commits on MySQL.
    if($pdo->query("SHOW TABLES LIKE 'deleted_data'")->fetchColumn())return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS deleted_data (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        entity_type VARCHAR(40) NOT NULL,
        entity_id BIGINT UNSIGNED NOT NULL,
        label VARCHAR(255) NOT NULL,
        snapshot_json LONGTEXT NULL,
        root_entity_type VARCHAR(40) NOT NULL,
        root_entity_id BIGINT UNSIGNED NOT NULL,
        is_root TINYINT(1) NOT NULL DEFAULT 0,
        deleted_by BIGINT UNSIGNED NULL,
        deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_deleted_entity (entity_type, entity_id),
        KEY idx_deleted_root (root_entity_type, root_entity_id),
        KEY idx_deleted_time (deleted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function adminTrashTypeConfig(string $type): array
{
    return match ($type) {
        'order' => ['table'=>'orders','permission'=>'orders.manage'],
        'pabili' => ['table'=>'pabili_requests','permission'=>'pabili.manage'],
        'pharmacy' => ['table'=>'pharmacy_requests','permission'=>'pharmacy.manage'],
        'social_post' => ['table'=>'social_posts','permission'=>'social.manage'],
        'vendor' => ['table'=>'vendors','permission'=>'vendors.manage'],
        'rider' => ['table'=>'riders','permission'=>'riders.manage'],
        'customer' => ['table'=>'users','permission'=>'customers.manage'],
        'product' => ['table'=>'products','permission'=>'products.manage'],
        default => throw new RuntimeException('Unsupported deleted-data type.'),
    };
}

function adminTrashFetch(PDO $pdo, string $type, int $id): array
{
    $cfg=adminTrashTypeConfig($type);$table=$cfg['table'];
    $st=$pdo->prepare("SELECT * FROM `$table` WHERE id=? LIMIT 1");$st->execute([$id]);
    $row=$st->fetch(PDO::FETCH_ASSOC);
    if(!$row)throw new RuntimeException('Record was not found.');
    if($type==='customer' && ($row['role']??'')!=='customer')throw new RuntimeException('Only Customer accounts can be moved to Deleted Data here.');
    return $row;
}

function adminTrashLabel(string $type, array $row): string
{
    return match($type){
        'order'=>(string)($row['order_no']??('Order #'.$row['id'])),
        'pabili'=>(string)($row['request_no']??('Pabili #'.$row['id'])),
        'pharmacy'=>(string)($row['request_no']??('Pharmacy #'.$row['id'])),
        'social_post'=>'Social post #'.$row['id'].' · '.mb_substr(trim((string)($row['caption']??'')),0,90),
        'vendor'=>(string)($row['business_name']??('Vendor #'.$row['id'])),
        'rider'=>'Rider #'.$row['id'],
        'customer'=>(string)($row['name']??('Customer #'.$row['id'])),
        'product'=>(string)($row['name']??('Product #'.$row['id'])),
        default=>ucfirst($type).' #'.$row['id'],
    };
}

function adminTrashInsert(PDO $pdo,string $type,int $id,string $label,array $snapshot,string $rootType,int $rootId,bool $isRoot,int $adminId): void
{
    $st=$pdo->prepare("INSERT INTO deleted_data(entity_type,entity_id,label,snapshot_json,root_entity_type,root_entity_id,is_root,deleted_by)
        VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE label=VALUES(label),snapshot_json=VALUES(snapshot_json),deleted_at=NOW(),deleted_by=VALUES(deleted_by),is_root=GREATEST(is_root,VALUES(is_root))");
    $st->execute([$type,$id,mb_substr($label,0,255),json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$rootType,$rootId,$isRoot?1:0,$adminId]);
}

function adminTrashChildren(PDO $pdo,string $rootType,int $rootId,int $adminId,array $root): void
{
    $sets=[];
    if($rootType==='vendor'){
        $sets=[
            ['product','products','vendor_id',$rootId,'name'],['order','orders','vendor_id',$rootId,'order_no'],
            ['pharmacy','pharmacy_requests','vendor_id',$rootId,'request_no'],['social_post','social_posts','vendor_id',$rootId,'caption']
        ];
    }elseif($rootType==='rider'){
        $sets=[['order','orders','rider_id',$rootId,'order_no'],['pabili','pabili_requests','rider_id',$rootId,'request_no'],['pharmacy','pharmacy_requests','rider_id',$rootId,'request_no']];
    }elseif($rootType==='customer'){
        $uid=(int)$root['id'];
        $sets=[['order','orders','customer_id',$uid,'order_no'],['pabili','pabili_requests','customer_id',$uid,'request_no'],['pharmacy','pharmacy_requests','customer_id',$uid,'request_no']];
    }
    foreach($sets as [$type,$table,$column,$value,$labelColumn]){
        $st=$pdo->prepare("SELECT * FROM `$table` WHERE `$column`=?");$st->execute([$value]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC) as $row){
            $label=trim((string)($row[$labelColumn]??''));if($label==='')$label=adminTrashLabel($type,$row);
            adminTrashInsert($pdo,$type,(int)$row['id'],$label,$row,$rootType,$rootId,false,$adminId);
        }
    }
}

function adminMoveToTrash(PDO $pdo,string $type,int $id,int $adminId): string
{
    adminEnsureTrashTable($pdo);$row=adminTrashFetch($pdo,$type,$id);$label=adminTrashLabel($type,$row);
    if(in_array($type,['vendor','rider'],true)){
        $u=$pdo->prepare('SELECT status FROM users WHERE id=?');$u->execute([(int)$row['user_id']]);$row['user_status']=(string)($u->fetchColumn()?:'active');
    }
    $pdo->beginTransaction();
    try{
        adminTrashInsert($pdo,$type,$id,$label,$row,$type,$id,true,$adminId);
        adminTrashChildren($pdo,$type,$id,$adminId,$row);
        if($type==='vendor'){
            $pdo->prepare('UPDATE vendors SET is_open=0 WHERE id=?')->execute([$id]);
            $pdo->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([(int)$row['user_id']]);
        }elseif($type==='rider'){
            $pdo->prepare("UPDATE riders SET online_status='offline' WHERE id=?")->execute([$id]);
            $pdo->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([(int)$row['user_id']]);
        }elseif($type==='customer'){
            $pdo->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([$id]);
        }elseif($type==='product'){
            $pdo->prepare('UPDATE products SET is_available=0 WHERE id=?')->execute([$id]);
        }elseif($type==='social_post'){
            $pdo->prepare("UPDATE social_posts SET status='deleted' WHERE id=?")->execute([$id]);
        }elseif(in_array($type,['order','pabili','pharmacy'],true)){
            $riderId=(int)($row['rider_id']??0);
            if($riderId>0)$pdo->prepare("UPDATE riders SET online_status='online' WHERE id=? AND online_status='busy'")->execute([$riderId]);
            try{
                $pdo->prepare("UPDATE ayoo_dispatch_offers SET state='invalidated',responded_at_utc=COALESCE(responded_at_utc,UTC_TIMESTAMP(6)) WHERE service=? AND service_id=? AND state='offered'")->execute([$type,$id]);
                $pdo->prepare("UPDATE ayoo_dispatch_assignments SET state='cancelled',finished_at_utc=COALESCE(finished_at_utc,UTC_TIMESTAMP(6)) WHERE service=? AND service_id=? AND state IN('active','queued')")->execute([$type,$id]);
            }catch(Throwable $ignored){}
        }
        $pdo->commit();return $label;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function adminRestoreTrash(PDO $pdo,string $rootType,int $rootId): string
{
    adminEnsureTrashTable($pdo);
    $st=$pdo->prepare('SELECT * FROM deleted_data WHERE root_entity_type=? AND root_entity_id=? ORDER BY is_root DESC,id');$st->execute([$rootType,$rootId]);$items=$st->fetchAll(PDO::FETCH_ASSOC);
    if(!$items)throw new RuntimeException('Deleted record was not found.');
    $root=null;foreach($items as $item)if((int)$item['is_root']===1){$root=$item;break;}
    if(!$root)throw new RuntimeException('Deleted root record is missing.');
    $snapshot=json_decode((string)$root['snapshot_json'],true)?:[];
    $pdo->beginTransaction();
    try{
        if($rootType==='vendor'){
            $pdo->prepare('UPDATE vendors SET is_open=? WHERE id=?')->execute([(int)($snapshot['is_open']??0),$rootId]);
            $pdo->prepare('UPDATE users SET status=? WHERE id=?')->execute([(string)($snapshot['user_status']??'active'),(int)($snapshot['user_id']??0)]);
        }elseif($rootType==='rider'){
            $pdo->prepare('UPDATE riders SET online_status=? WHERE id=?')->execute([(string)($snapshot['online_status']??'offline'),$rootId]);
            $pdo->prepare('UPDATE users SET status=? WHERE id=?')->execute([(string)($snapshot['user_status']??'active'),(int)($snapshot['user_id']??0)]);
        }elseif($rootType==='customer'){
            $pdo->prepare('UPDATE users SET status=? WHERE id=?')->execute([(string)($snapshot['status']??'active'),$rootId]);
        }elseif($rootType==='product'){
            $pdo->prepare('UPDATE products SET is_available=? WHERE id=?')->execute([(int)($snapshot['is_available']??1),$rootId]);
        }elseif($rootType==='social_post'){
            $pdo->prepare('UPDATE social_posts SET status=? WHERE id=?')->execute([(string)($snapshot['status']??'published'),$rootId]);
        }elseif(in_array($rootType,['order','pabili','pharmacy'],true)){
            $riderId=(int)($snapshot['rider_id']??0);$status=(string)($snapshot['status']??'');
            if($riderId>0 && !in_array($status,['delivered','cancelled','rejected'],true))$pdo->prepare("UPDATE riders SET online_status='busy' WHERE id=?")->execute([$riderId]);
        }
        $pdo->prepare('DELETE FROM deleted_data WHERE root_entity_type=? AND root_entity_id=?')->execute([$rootType,$rootId]);
        $pdo->commit();return (string)$root['label'];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function adminDeleteRowGraph(PDO $pdo,string $table,array $where,array &$visited): void
{
    if(!preg_match('/^[a-zA-Z0-9_]+$/',$table))throw new RuntimeException('Unsafe table name.');
    $parts=[];$params=[];foreach($where as $column=>$value){if(!preg_match('/^[a-zA-Z0-9_]+$/',(string)$column))throw new RuntimeException('Unsafe column name.');$parts[]="`$column`=?";$params[]=$value;}
    $key=$table.'|'.json_encode($where);if(isset($visited[$key]))return;$visited[$key]=true;
    $sqlWhere=implode(' AND ',$parts);
    $refs=$pdo->prepare("SELECT kcu.TABLE_NAME,kcu.COLUMN_NAME,kcu.REFERENCED_COLUMN_NAME,rc.DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS rc JOIN information_schema.KEY_COLUMN_USAGE kcu ON kcu.CONSTRAINT_SCHEMA=rc.CONSTRAINT_SCHEMA AND kcu.CONSTRAINT_NAME=rc.CONSTRAINT_NAME AND kcu.TABLE_NAME=rc.TABLE_NAME WHERE rc.CONSTRAINT_SCHEMA=DATABASE() AND kcu.REFERENCED_TABLE_NAME=?");$refs->execute([$table]);$refRows=$refs->fetchAll(PDO::FETCH_ASSOC);
    $parent=$pdo->prepare("SELECT * FROM `$table` WHERE $sqlWhere");$parent->execute($params);$parentRows=$parent->fetchAll(PDO::FETCH_ASSOC);
    foreach($parentRows as $parentRow){
        foreach($refRows as $ref){
            $child=(string)$ref['TABLE_NAME'];$column=(string)$ref['COLUMN_NAME'];$referencedColumn='id';
            $referencedColumn=(string)($ref['REFERENCED_COLUMN_NAME']?:'id');
            $value=$parentRow[$referencedColumn]??reset($where);
            if($ref['DELETE_RULE']==='SET NULL'){$pdo->prepare("UPDATE `$child` SET `$column`=NULL WHERE `$column`=?")->execute([$value]);continue;}
            $pk=$pdo->prepare("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME='PRIMARY' ORDER BY ORDINAL_POSITION");$pk->execute([$child]);$pkCols=$pk->fetchAll(PDO::FETCH_COLUMN);
            $children=$pdo->prepare("SELECT * FROM `$child` WHERE `$column`=?");$children->execute([$value]);
            foreach($children->fetchAll(PDO::FETCH_ASSOC) as $childRow){$childWhere=[];foreach($pkCols as $pkCol)$childWhere[$pkCol]=$childRow[$pkCol];if(!$childWhere)$childWhere=[$column=>$value];adminDeleteRowGraph($pdo,$child,$childWhere,$visited);}
        }
        $pdo->prepare("DELETE FROM `$table` WHERE $sqlWhere")->execute($params);
    }
}

function adminPermanentlyDeleteTrash(PDO $pdo,string $rootType,int $rootId): string
{
    adminEnsureTrashTable($pdo);$st=$pdo->prepare('SELECT * FROM deleted_data WHERE root_entity_type=? AND root_entity_id=? AND is_root=1 LIMIT 1');$st->execute([$rootType,$rootId]);$trash=$st->fetch(PDO::FETCH_ASSOC);if(!$trash)throw new RuntimeException('Deleted record was not found.');
    $snapshot=json_decode((string)$trash['snapshot_json'],true)?:[];$cfg=adminTrashTypeConfig($rootType);$table=$cfg['table'];$targetId=$rootId;
    if(in_array($rootType,['vendor','rider'],true)){$table='users';$targetId=(int)($snapshot['user_id']??0);if($targetId<1)throw new RuntimeException('The linked account could not be identified.');}
    $pdo->beginTransaction();try{
        if(in_array($rootType,['order','pabili','pharmacy'],true)){
            $pdo->prepare('DELETE FROM financial_adjustments WHERE service_type=? AND transaction_id=?')->execute([$rootType,$rootId]);
        }elseif(in_array($rootType,['vendor','rider','customer'],true)){
            $partyId=$rootType==='customer'?$rootId:(int)($snapshot['id']??$rootId);
            $pdo->prepare('DELETE FROM financial_adjustments WHERE party_type=? AND party_id=?')->execute([$rootType,$partyId]);
        }
        $visited=[];adminDeleteRowGraph($pdo,$table,['id'=>$targetId],$visited);
        $pdo->prepare('DELETE FROM deleted_data WHERE root_entity_type=? AND root_entity_id=?')->execute([$rootType,$rootId]);
        $pdo->commit();return (string)$trash['label'];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function adminTrashNotDeleted(string $type,string $alias): string
{
    if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$alias))
        throw new InvalidArgumentException('Invalid admin record table alias.');
    $safeType=str_replace("'","",$type);
    $visible="NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type='".$safeType."' AND dd.entity_id=$alias.id)";
    // Never merge historical TEST and LIVE transaction records in Admin.
    // Shared accounts, catalog, stores and settings are intentionally not hidden.
    if(in_array($safeType,['order','pabili','pharmacy'],true)){
        if(!function_exists('ayooFinancialLivemode'))
            throw new RuntimeException('Payment mode is unavailable; financial records are hidden.');
        return '('.$alias.'.financial_livemode='.ayooFinancialLivemode().' AND '.$visible.')';
    }
    return $visible;
}

/**
 * Explicit payment-mode filter for legacy financial tables.
 * Older schemas without a mode marker are NEVER silently shown in LIVE.
 */
function adminModeScopedPredicate(PDO $pdo,string $table,string $alias):string
{
    if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$table)
        ||!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$alias))
        throw new InvalidArgumentException('Invalid financial table or alias.');
    if(!function_exists('ayooFinancialLivemode'))
        throw new RuntimeException('Financial mode not initialized.');
    static $modeFields=[];
    if(!array_key_exists($table,$modeFields)){
        $q=$pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns
            WHERE table_schema=DATABASE() AND table_name=?
              AND column_name IN ('financial_livemode','livemode')
            ORDER BY CASE column_name WHEN 'financial_livemode' THEN 0 ELSE 1 END LIMIT 1");
        $q->execute([$table]);$modeFields[$table]=(string)($q->fetchColumn()?:'');
    }
    $field=$modeFields[$table];
    return $field!==''?$alias.'.'.$field.'='.ayooFinancialLivemode():'0=1';
}
