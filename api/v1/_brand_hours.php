<?php
declare(strict_types=1);
function ayooBrandClosuresReady(PDO $pdo): bool {
    try{return (bool)$pdo->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=6')->fetchColumn();}catch(PDOException $e){return false;}
}
function ayooBrandTemporaryClosure(PDO $pdo,string $key): ?array {
    if(!ayooBrandClosuresReady($pdo))return null;
    $q=$pdo->prepare('SELECT * FROM ayoo_brand_temporary_closures WHERE branch_key=?');$q->execute([$key]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
/** Physical operating state only. Account, menu, payment and dispatch readiness stay separate. */
function ayooBrandOperatingState(array $week,?string $open,?string $close,?array $closure=null,?DateTimeImmutable $at=null): array {
    $at=($at??new DateTimeImmutable('now',new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'));
    $known=(bool)$week||($open!==null&&$close!==null&&preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D',$open)&&preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D',$close));
    $active=$closure&&trim((string)($closure['reason']??''))!==''&&!empty($closure['closed_until_utc'])
        &&new DateTimeImmutable($closure['closed_until_utc'],new DateTimeZone('UTC'))>$at;
    $isOpen=$known?($week?ayooBrandWeekOpen($week,$at):ayooBrandWithinHours($open,$close,$at->format('H:i'))):null;
    if($active)$isOpen=false;
    return ['operating_is_open'=>$isOpen,'operating_status'=>$isOpen===null?'unknown':($isOpen?'open':'closed'),
        'operating_label'=>$active?'Temporarily closed':($isOpen===null?'Hours not set':($isOpen?'Open now':'Closed by schedule')),
        'operating_reason'=>$active?'temporary_closure':($known?'branch_schedule':'missing_schedule'),
        'operating_timezone'=>'Asia/Manila','operating_checked_at'=>$at->format(DATE_ATOM)];
}
function ayooBrandOperatingStatus(PDO $pdo,string $key,?string $open=null,?string $close=null,?DateTimeImmutable $at=null): array {
    return ayooBrandOperatingState(ayooBrandWeeklyHours($pdo,$key),$open,$close,ayooBrandTemporaryClosure($pdo,$key),$at);
}
function ayooBrandHoursReady(PDO $pdo): bool {
    try{return (bool)$pdo->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=2')->fetchColumn();}catch(PDOException $e){return false;}
}
function ayooBrandWeeklyHours(PDO $pdo,string $key): array {
    if(!ayooBrandHoursReady($pdo))return [];
    $q=$pdo->prepare('SELECT * FROM ayoo_brand_branch_hours WHERE branch_key=? ORDER BY weekday');$q->execute([$key]);$out=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$out[(int)$row['weekday']]=$row;
    return $out;
}
/** ISO weekdays, PHT. Overnight intervals belong to the day they start. End is exclusive. */
function ayooBrandWeekOpen(array $week,DateTimeImmutable $at): bool {
    $at=$at->setTimezone(new DateTimeZone('Asia/Manila'));$day=(int)$at->format('N');$clock=$at->format('H:i:s');
    $today=$week[$day]??null;$previous=$week[$day===1?7:$day-1]??null;
    if($today&&!(bool)$today['is_closed']) {
        if((bool)$today['is_24_hours'])return true;
        $open=$today['opens_at'];$close=$today['closes_at'];
        if($open!==null&&$close!==null&&$open!==$close) {
            if($open<$close&&$clock>=$open&&$clock<$close)return true;
            if($open>$close&&$clock>=$open)return true;
        }
    }
    return $previous&&!(bool)$previous['is_closed']&&!(bool)$previous['is_24_hours']
        &&$previous['opens_at']!==null&&$previous['closes_at']!==null
        &&$previous['opens_at']>$previous['closes_at']&&$clock<$previous['closes_at'];
}
function ayooBrandHoursOpen(PDO $pdo,?string $key,?string $open,?string $close,?DateTimeImmutable $at=null): bool {
    $week=$key?ayooBrandWeeklyHours($pdo,$key):[];
    $at=$at??new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
    return $week?ayooBrandWeekOpen($week,$at):ayooBrandWithinHours($open,$close,$at->setTimezone(new DateTimeZone('Asia/Manila'))->format('H:i'));
}
function ayooBrandSaveWeek(PDO $pdo,string $key,array $input,int $actor): void {
    if(!ayooBrandHoursReady($pdo))throw new RuntimeException('Apply the branch opening-hours SQL patch first.');
    $rows=[];
    for($day=1;$day<=7;$day++) {
        $r=$input[$day]??null;if(!is_array($r))throw new RuntimeException('Complete all seven days of the branch schedule.');
        $closed=isset($r['closed']);$allDay=isset($r['all_day']);$open=trim((string)($r['open']??''));$close=trim((string)($r['close']??''));
        if(!$closed&&!$allDay&&(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$open)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$close)||$open===$close))throw new RuntimeException('Enter valid opening/closing times, or select Closed / 24 hours.');
        $rows[$day]=['opens_at'=>$closed||$allDay?null:$open.':00','closes_at'=>$closed||$allDay?null:$close.':00','is_closed'=>$closed?1:0,'is_24_hours'=>!$closed&&$allDay?1:0];
    }
    $before=ayooBrandWeeklyHours($pdo,$key);
    $q=$pdo->prepare("INSERT INTO ayoo_brand_branch_hours(branch_key,weekday,opens_at,closes_at,is_closed,is_24_hours,source_kind,source_url,updated_by) VALUES(?,?,?,?,?,?,'admin',NULL,?) ON DUPLICATE KEY UPDATE opens_at=VALUES(opens_at),closes_at=VALUES(closes_at),is_closed=VALUES(is_closed),is_24_hours=VALUES(is_24_hours),source_kind='admin',updated_by=VALUES(updated_by)");
    foreach($rows as $day=>$r)$q->execute([$key,$day,$r['opens_at'],$r['closes_at'],$r['is_closed'],$r['is_24_hours'],$actor]);
    ayooBrandAudit($pdo,$actor,'branch.hours_saved',$key,['before'=>$before,'after'=>$rows,'timezone'=>'Asia/Manila']);
}
