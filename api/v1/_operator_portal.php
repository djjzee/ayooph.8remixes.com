<?php
declare(strict_types=1);
require_once __DIR__.'/_operators.php';
require_once __DIR__.'/_financial_mode.php';
function opPortalReady(PDO $pdo):bool {
    try{foreach(['ayoo_operator_portal_accounts','ayoo_operator_portal_riders','ayoo_operator_portal_audit','ayoo_operator_attendance','ayoo_operator_activity_cursor','ayoo_operator_login_throttle'] as $t){$q=$pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$t]);if(!$q->fetchColumn())return false;}return ayooOperatorReady($pdo);}catch(Throwable $e){return false;}
}
function opPortalInstall(PDO $pdo):void {
    if(!ayooOperatorReady($pdo)||$pdo->inTransaction())throw new RuntimeException('Install operator enrollment tables first.');
    $sql=[
    "CREATE TABLE IF NOT EXISTS ayoo_operator_portal_accounts (operator_id BIGINT UNSIGNED PRIMARY KEY,password_hash VARCHAR(255) NOT NULL,enabled TINYINT NOT NULL DEFAULT 1,must_change TINYINT NOT NULL DEFAULT 1,auth_version BIGINT UNSIGNED NOT NULL DEFAULT 1,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY(operator_id) REFERENCES ayoo_operators(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS ayoo_operator_portal_riders (operator_id BIGINT UNSIGNED NOT NULL,rider_id BIGINT UNSIGNED NOT NULL,bag_count TINYINT UNSIGNED NOT NULL DEFAULT 0,uniform_count TINYINT UNSIGNED NOT NULL DEFAULT 0,contact_granted TINYINT NOT NULL DEFAULT 0,grant_note VARCHAR(500) NOT NULL DEFAULT '',documents_granted TINYINT NOT NULL DEFAULT 0,documents_grant_note VARCHAR(500) NOT NULL DEFAULT '',updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(operator_id,rider_id),FOREIGN KEY(operator_id) REFERENCES ayoo_operators(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS ayoo_operator_portal_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,operator_id BIGINT UNSIGNED NOT NULL,rider_id BIGINT UNSIGNED NULL,actor_type VARCHAR(20) NOT NULL,actor_id BIGINT UNSIGNED NOT NULL,action VARCHAR(50) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(operator_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS ayoo_operator_attendance (operator_id BIGINT UNSIGNED NOT NULL,rider_id BIGINT UNSIGNED NOT NULL,local_day DATE NOT NULL,online_seconds INT UNSIGNED NOT NULL DEFAULT 0,first_seen_utc DATETIME NOT NULL,last_seen_utc DATETIME NOT NULL,PRIMARY KEY(operator_id,rider_id,local_day),INDEX(operator_id,local_day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS ayoo_operator_activity_cursor (rider_id BIGINT UNSIGNED PRIMARY KEY,operator_id BIGINT UNSIGNED NOT NULL,last_seen_epoch BIGINT UNSIGNED NOT NULL,on_duty TINYINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS ayoo_operator_login_throttle (bucket CHAR(64) PRIMARY KEY,attempts SMALLINT UNSIGNED NOT NULL,window_until BIGINT UNSIGNED NOT NULL,INDEX(window_until)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"];
    foreach($sql as $s)$pdo->exec($s);
}
function opPortalAudit(PDO $pdo,int $op,?int $rid,string $actor,int $id,string $action):void {
    $pdo->prepare('INSERT INTO ayoo_operator_portal_audit(operator_id,rider_id,actor_type,actor_id,action) VALUES(?,?,?,?,?)')->execute([$op,$rid,$actor,$id,$action]);
}
function opPortalOperator(PDO $pdo,int $id):?array {
    $q=$pdo->prepare('SELECT o.id,o.display_name,o.city,o.referral_code,o.status,o.commission_bps,a.email,a.phone,p.enabled,p.must_change,p.auth_version FROM ayoo_operators o JOIN ayoo_operator_applications a ON a.id=o.application_id LEFT JOIN ayoo_operator_portal_accounts p ON p.operator_id=o.id WHERE o.id=? AND a.status=\'approved\'');
    $q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function opPortalPassword(string $p):void {
    if(strlen($p)<12||strlen($p)>72||!preg_match('/[A-Za-z]/',$p)||!preg_match('/[0-9]/',$p))throw new RuntimeException('Use 12–72 characters, including a letter and a number.');
}
function opPortalSessionStart():void {
    if(session_status()===PHP_SESSION_ACTIVE)throw new RuntimeException('Unexpected active session.');
    session_name('ayoo_operator_portal_'.ayooEnvironmentMode());
    session_set_cookie_params(['lifetime'=>0,'path'=>'/operator/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    ini_set('session.use_strict_mode','1');session_start();
}
function opPortalCsrf():string {return $_SESSION['op_csrf']??=bin2hex(random_bytes(32));}
function opPortalVerifyCsrf():void {if(!is_string($_POST['csrf']??null)||!hash_equals(opPortalCsrf(),$_POST['csrf'])){http_response_code(419);exit('Session expired. Reload and try again.');}}
function opPortalHeaders():void {
    header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header('X-Robots-Tag: noindex, nofollow');
}
function opPortalThrottle(PDO $pdo,string $bucket,int $max):bool {
    $key=hash('sha256',$bucket);$now=time();
    $pdo->prepare('INSERT INTO ayoo_operator_login_throttle(bucket,attempts,window_until) VALUES(?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(window_until<=?,1,LEAST(attempts+1,65535)),window_until=IF(window_until<=?,VALUES(window_until),window_until)')->execute([$key,$now+900,$now,$now]);
    $q=$pdo->prepare('SELECT attempts FROM ayoo_operator_login_throttle WHERE bucket=?');$q->execute([$key]);return (int)$q->fetchColumn()<=$max;
}
function opPortalAuthenticate(PDO $pdo,string $email,string $code,string $password):?array {
    if(strlen($email)>190||strlen($code)>32||strlen($password)>72)return null;
    $email=strtolower(trim($email));$code=strtoupper(trim($code));
    $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
    if(!opPortalThrottle($pdo,'ip:'.$ip,40)||!opPortalThrottle($pdo,'account:'.$email.'|'.$code,8))return null;
    $q=$pdo->prepare("SELECT o.id,p.password_hash,p.auth_version FROM ayoo_operators o JOIN ayoo_operator_applications a ON a.id=o.application_id JOIN ayoo_operator_portal_accounts p ON p.operator_id=o.id WHERE o.referral_code=? AND LOWER(a.email)=? AND a.status='approved' AND o.status='active' AND p.enabled=1");
    $q->execute([$code,$email]);$row=$q->fetch(PDO::FETCH_ASSOC);
    // Verify a fixed dummy hash on unknown accounts, without revealing account existence.
    $ok=password_verify($password,$row['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
    if(!$row||!$ok)return null;
    opPortalAudit($pdo,(int)$row['id'],null,'operator',(int)$row['id'],'login');
    return $row;
}
function opPortalCurrent(PDO $pdo):?array {
    if(empty($_SESSION['op_id'])||time()-(int)($_SESSION['op_seen']??0)>1800||time()-(int)($_SESSION['op_started']??0)>43200)return null;
    $op=opPortalOperator($pdo,(int)$_SESSION['op_id']);
    if(!$op||$op['status']!=='active'||(int)$op['enabled']!==1||(int)$op['auth_version']!==(int)($_SESSION['op_version']??0))return null;
    $_SESSION['op_seen']=time();return $op;
}
function opPortalRider(PDO $pdo,int $op,int $rid):?array {
    $trash=opPortalTrash($pdo,'rider','r');
    $q=$pdo->prepare("SELECT r.id,r.user_id,r.vehicle_type,r.vehicle_plate,r.online_status,u.name,u.status account_status,pa.status application_status,ar.linked_at,COALESCE(pr.bag_count,0) bag_count,COALESCE(pr.uniform_count,0) uniform_count,COALESCE(pr.contact_granted,0) contact_granted,COALESCE(pr.documents_granted,0) documents_granted,rvd.or_image,rvd.cr_image,rvd.license_front_image,rvd.license_back_image,rvd.license_selfie_image,rvd.motor_front_image,rvd.motor_back_image,rvd.motor_side_image FROM ayoo_operator_riders ar JOIN riders r ON r.id=ar.rider_id JOIN users u ON u.id=r.user_id JOIN partner_applications pa ON pa.id=ar.application_id LEFT JOIN ayoo_operator_portal_riders pr ON pr.operator_id=ar.operator_id AND pr.rider_id=r.id LEFT JOIN rider_verification_documents rvd ON rvd.id=(SELECT MAX(d.id) FROM rider_verification_documents d WHERE d.application_id=ar.application_id) WHERE ar.operator_id=? AND r.id=? AND $trash");
    $q->execute([$op,$rid]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function opPortalContact(PDO $pdo,int $op,int $rid,bool $admin,int $actor):?array {
    $trash=opPortalTrash($pdo,'rider','r');
    $q=$pdo->prepare("SELECT u.phone,u.email,rvd.address FROM ayoo_operator_riders ar JOIN riders r ON r.id=ar.rider_id JOIN users u ON u.id=r.user_id LEFT JOIN ayoo_operator_portal_riders pr ON pr.operator_id=ar.operator_id AND pr.rider_id=r.id LEFT JOIN rider_verification_documents rvd ON rvd.id=(SELECT MAX(d.id) FROM rider_verification_documents d WHERE d.application_id=ar.application_id) WHERE ar.operator_id=? AND r.id=? AND $trash".($admin?'':' AND pr.contact_granted=1'));
    $q->execute([$op,$rid]);$v=$q->fetch(PDO::FETCH_ASSOC);
    if($v){opPortalAudit($pdo,$op,$rid,$admin?'admin':'operator',$actor,'contact_view');return $v;}return null;
}
function opPortalDocumentPath(PDO $pdo,int $op,int $rid,string $type):?string {
    if(!in_array($type,['or','cr'],true))return null;
    $r=opPortalRider($pdo,$op,$rid);
    if(!$r||!(int)$r['documents_granted']||$r['application_status']!=='approved'||$r['account_status']!=='active'||strtolower((string)$r['vehicle_type'])!=='motorcycle')return null;
    $relative=trim((string)($r[$type.'_image']??''));
    if(!str_starts_with($relative,'uploads/private_rider_verification/'))return null;
    $root=dirname(__DIR__,2);$private=realpath($root.'/uploads/private_rider_verification');$file=realpath($root.'/'.$relative);
    if(!$private||!$file||!str_starts_with($file,$private.DIRECTORY_SEPARATOR)||!is_file($file))return null;
    return $file;
}
function opPortalTrash(PDO $pdo,string $type,string $alias):string {
    $q=$pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='deleted_data'");
    return $q->fetchColumn()?"NOT EXISTS (SELECT 1 FROM deleted_data dd WHERE dd.entity_type=".$pdo->quote($type)." AND dd.entity_id=".$alias.".id)":"1=1";
}
function opPortalRows(PDO $pdo,string $sql,array $args=[]):array {$q=$pdo->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
function opPortalFleet(PDO $pdo,int $op):array {
    $trash=opPortalTrash($pdo,'rider','r');
    return opPortalRows($pdo,"SELECT r.id,r.user_id,r.vehicle_type,r.vehicle_plate,r.online_status,r.current_latitude,r.current_longitude,r.last_location_at,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age,u.name,u.status account_status,pa.status application_status,ar.linked_at,COALESCE(pr.bag_count,0) bag_count,COALESCE(pr.uniform_count,0) uniform_count FROM ayoo_operator_riders ar JOIN riders r ON r.id=ar.rider_id JOIN users u ON u.id=r.user_id JOIN partner_applications pa ON pa.id=ar.application_id LEFT JOIN ayoo_operator_portal_riders pr ON pr.operator_id=ar.operator_id AND pr.rider_id=r.id WHERE ar.operator_id=? AND $trash ORDER BY u.name,r.id",[$op]);
}
function opPortalStatus(array $r):string {
    if($r['application_status']!=='approved'||$r['account_status']!=='active')return 'Inactive';
    if(!in_array($r['online_status'],['online','busy'],true))return 'Offline';
    if($r['gps_age']===null||(int)$r['gps_age']<0||(int)$r['gps_age']>120)return 'GPS stale';
    return $r['online_status']==='busy'?'On delivery':'Online';
}
function opPortalJobsUnion(PDO $pdo,int $op):array {
    $sql=[];$args=[];
    foreach([['orders','order','order_no','updated_at'],['pabili_requests','pabili','request_no','delivered_at'],['pharmacy_requests','pharmacy','request_no','delivered_at']] as [$table,$service,$reference,$date]){
        $trash=opPortalTrash($pdo,$service,'j');$riderTrash=opPortalTrash($pdo,'rider','r');$mode=ayooFinancialModePredicate('j');
        $sql[]="SELECT j.id,j.rider_id,r.user_id,u.name rider_name,'$service' service,j.$reference reference_no,j.status,j.payment_status,j.delivery_fee,j.rider_earning,j.$date delivered_at,j.updated_at FROM $table j JOIN ayoo_operator_riders ar ON ar.rider_id=j.rider_id JOIN riders r ON r.id=ar.rider_id JOIN users u ON u.id=r.user_id WHERE ar.operator_id=? AND j.created_at>ar.linked_at AND j.updated_at>=ar.linked_at AND (j.status<>'delivered' OR j.$date>=ar.linked_at) AND $mode AND $trash AND $riderTrash";
        $args[]=$op;
    }
    return [implode(' UNION ALL ',$sql),$args];
}
function opPortalJobSummary(PDO $pdo,int $op,string $from,string $to):array {
    [$union,$args]=opPortalJobsUnion($pdo,$op);
    return opPortalRows($pdo,"SELECT rider_id,COUNT(*) jobs,COALESCE(SUM(rider_earning),0) earnings FROM ($union) j WHERE status='delivered' AND delivered_at>=? AND delivered_at<? GROUP BY rider_id",array_merge($args,[$from,$to]));
}
function opPortalJobList(PDO $pdo,int $op,string $from,string $to,int $rid=0):array {
    [$union,$args]=opPortalJobsUnion($pdo,$op);
    $where="((status='delivered' AND delivered_at>=? AND delivered_at<?) OR (status IN('rider_assigned','picked_up','on_the_way','arrived_at_shop','purchased','arrived_at_pharmacy')))";
    $args=array_merge($args,[$from,$to]);if($rid>0){$where.=' AND rider_id=?';$args[]=$rid;}
    return opPortalRows($pdo,"SELECT * FROM ($union) j WHERE $where ORDER BY updated_at DESC,id DESC LIMIT 300",$args);
}
function opPortalPeriod(string $raw):array {
    $tz=new DateTimeZone('Asia/Manila');$today=new DateTimeImmutable('today',$tz);
    $from=match($raw){'week'=>$today->modify('monday this week'),'month'=>$today->modify('first day of this month'),'all'=>new DateTimeImmutable('2000-01-01',$tz),default=>$today};
    return [$from->format('Y-m-d H:i:s'),$today->modify('+1 day')->format('Y-m-d H:i:s')];
}
function opPortalAttendance(PDO $pdo,int $op,string $from,string $to):array {
    return opPortalRows($pdo,'SELECT a.rider_id,SUM(a.online_seconds) seconds,MIN(a.first_seen_utc) first_seen,MAX(a.last_seen_utc) last_seen FROM ayoo_operator_attendance a JOIN ayoo_operator_riders ar ON ar.rider_id=a.rider_id AND ar.operator_id=a.operator_id WHERE a.operator_id=? AND a.local_day>=? AND a.local_day<? AND TIMESTAMPDIFF(SECOND,\'1970-01-01 00:00:00\',a.first_seen_utc)>=UNIX_TIMESTAMP(ar.linked_at) GROUP BY a.rider_id',[$op,substr($from,0,10),substr($to,0,10)]);
}
function opPortalEquipment(PDO $pdo,int $op,int $rid,int $bags,int $uniforms):void {
    if($bags<0||$bags>1||$uniforms<0||$uniforms>2||!opPortalRider($pdo,$op,$rid))throw new RuntimeException('Invalid equipment update.');
    $pdo->prepare('INSERT INTO ayoo_operator_portal_riders(operator_id,rider_id,bag_count,uniform_count) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE bag_count=VALUES(bag_count),uniform_count=VALUES(uniform_count)')->execute([$op,$rid,$bags,$uniforms]);
    opPortalAudit($pdo,$op,$rid,'operator',$op,'equipment_update');
}
function opPortalActivitySegments(int $start,int $end):array {
    if($start<=0||$end<=$start||$end-$start>120)return [];
    $tz=new DateTimeZone('Asia/Manila');$out=[];
    while($start<$end){$local=(new DateTimeImmutable('@'.$start))->setTimezone($tz);$next=min($end,$local->modify('tomorrow')->setTime(0,0)->getTimestamp());$out[]=['day'=>$local->format('Y-m-d'),'seconds'=>$next-$start,'first'=>gmdate('Y-m-d H:i:s',$start),'last'=>gmdate('Y-m-d H:i:s',$next)];$start=$next;}
    return $out;
}
/** Optional observed attendance. Never changes rider dispatch, payment or GPS records. */
function opPortalObserve(PDO $pdo,int $rid,bool $explicitToggle=false):void {
    try{
        if($pdo->inTransaction())return;
        // One inexpensive indexed probe for non-affiliated riders. Missing schema is optional.
        $q=$pdo->prepare('SELECT operator_id FROM ayoo_operator_riders WHERE rider_id=?');$q->execute([$rid]);if(!$q->fetchColumn())return;
        $q=$pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ayoo_operator_activity_cursor'");if(!$q->fetchColumn())return;
        $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT ar.operator_id,r.online_status,u.status account_status,pa.status application_status,TIMESTAMPDIFF(SECOND,r.last_location_at,NOW()) gps_age FROM ayoo_operator_riders ar JOIN ayoo_operators o ON o.id=ar.operator_id AND o.status='active' JOIN riders r ON r.id=ar.rider_id JOIN users u ON u.id=r.user_id JOIN partner_applications pa ON pa.id=ar.application_id WHERE ar.rider_id=? FOR UPDATE");$q->execute([$rid]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r){$pdo->commit();return;}
        $op=(int)$r['operator_id'];$now=time();$on=in_array($r['online_status'],['online','busy'],true)&&$r['account_status']==='active'&&$r['application_status']==='approved'&&$r['gps_age']!==null&&(int)$r['gps_age']>=0&&(int)$r['gps_age']<=120;
        $q=$pdo->prepare('SELECT * FROM ayoo_operator_activity_cursor WHERE rider_id=? FOR UPDATE');$q->execute([$rid]);$old=$q->fetch(PDO::FETCH_ASSOC);
        if($old&&(int)$old['operator_id']===$op&&(int)$old['on_duty']===1&&($on||($explicitToggle&&$r['online_status']==='offline'&&$r['account_status']==='active'&&$r['application_status']==='approved'))){
            foreach(opPortalActivitySegments((int)$old['last_seen_epoch'],$now) as $s)$pdo->prepare('INSERT INTO ayoo_operator_attendance(operator_id,rider_id,local_day,online_seconds,first_seen_utc,last_seen_utc) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE online_seconds=LEAST(86400,online_seconds+VALUES(online_seconds)),first_seen_utc=LEAST(first_seen_utc,VALUES(first_seen_utc)),last_seen_utc=GREATEST(last_seen_utc,VALUES(last_seen_utc))')->execute([$op,$rid,$s['day'],$s['seconds'],$s['first'],$s['last']]);
        }
        $pdo->prepare('INSERT INTO ayoo_operator_activity_cursor(rider_id,operator_id,last_seen_epoch,on_duty) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE operator_id=VALUES(operator_id),last_seen_epoch=VALUES(last_seen_epoch),on_duty=VALUES(on_duty)')->execute([$rid,$op,$now,(int)$on]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if(!($e instanceof PDOException&&($e->errorInfo[1]??0)==1146))error_log('[AYOO operator attendance] '.get_class($e));}
}
