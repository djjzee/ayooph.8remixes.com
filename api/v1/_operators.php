<?php
declare(strict_types=1);
/** Operator enrollment only. No wallet, settlement or investment collection. */
function ayooOperatorReady(PDO $pdo): bool {
    try{foreach(['ayoo_operator_applications','ayoo_operators','ayoo_operator_riders'] as $t){$q=$pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$t]);if(!$q->fetchColumn())return false;}return true;}catch(Throwable $e){return false;}
}
function ayooOperatorInstall(PDO $pdo):void {
    if($pdo->inTransaction())throw new RuntimeException('Finish the current transaction first.');
    $pdo->exec("CREATE TABLE IF NOT EXISTS ayoo_operator_applications (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, first_name VARCHAR(80) NOT NULL, middle_name VARCHAR(80) NOT NULL DEFAULT '', last_name VARCHAR(80) NOT NULL, age SMALLINT UNSIGNED NOT NULL,
      address VARCHAR(1000) NOT NULL, phone VARCHAR(20) NOT NULL, email VARCHAR(190) NOT NULL, city VARCHAR(160) NOT NULL, recruit_range VARCHAR(30) NOT NULL, capital_range VARCHAR(30) NOT NULL, experience VARCHAR(10) NOT NULL, motivation VARCHAR(2000) NOT NULL, questions VARCHAR(2000) NOT NULL,
      equipment_agreed_at DATETIME NOT NULL, consent_at DATETIME NOT NULL, preferred_at DATETIME NULL, meeting_method VARCHAR(20) NULL, confirmed_slot DATETIME NULL UNIQUE, status VARCHAR(30) NOT NULL DEFAULT 'pending', review_note VARCHAR(1000) NOT NULL DEFAULT '',
      reviewed_by BIGINT UNSIGNED NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_op_app_status(status), KEY idx_op_app_email(email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ayoo_operators (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, application_id BIGINT UNSIGNED NOT NULL UNIQUE, display_name VARCHAR(160) NOT NULL, city VARCHAR(160) NOT NULL, referral_code VARCHAR(32) NOT NULL UNIQUE, status VARCHAR(20) NOT NULL DEFAULT 'active',
      commission_bps SMALLINT UNSIGNED NOT NULL DEFAULT 300, agreement_reference VARCHAR(190) NOT NULL, payment_reference VARCHAR(190) NOT NULL DEFAULT '', approved_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY(application_id) REFERENCES ayoo_operator_applications(id), KEY idx_op_city(city,status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ayoo_operator_riders (
      rider_id BIGINT UNSIGNED PRIMARY KEY, operator_id BIGINT UNSIGNED NOT NULL, application_id BIGINT UNSIGNED NOT NULL UNIQUE, linked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY(operator_id) REFERENCES ayoo_operators(id), FOREIGN KEY(rider_id) REFERENCES riders(id), FOREIGN KEY(application_id) REFERENCES partner_applications(id), KEY idx_op_riders(operator_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
/** Existing installations require an explicit, management-authorized schema upgrade. */
function ayooOperatorOptionalMeetingReady(PDO $pdo):bool {
    try {
        $q=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ayoo_operator_applications' AND COLUMN_NAME IN('preferred_at','meeting_method') AND IS_NULLABLE='YES'");
        return (int)$q->fetchColumn()===2;
    } catch(Throwable $e){return false;}
}
function ayooOperatorUpgradeOptionalMeeting(PDO $pdo):void {
    if($pdo->inTransaction())throw new RuntimeException('Finish the current transaction first.');
    if(!ayooOperatorReady($pdo))throw new RuntimeException('Install the operator tables first.');
    if(!ayooOperatorOptionalMeetingReady($pdo)){
        $pdo->exec("ALTER TABLE ayoo_operator_applications MODIFY preferred_at DATETIME NULL, MODIFY meeting_method VARCHAR(20) NULL");
    }
    if(!ayooOperatorOptionalMeetingReady($pdo))throw new RuntimeException('Unable to enable optional meeting requests.');
}
function ayooOperatorCode(string $code):string {
    $code=strtoupper(trim($code));
    if(!preg_match('/^AYO(?:[0-9]{3}[A-Z]{3}|-[A-F0-9]{16})$/D',$code))throw new RuntimeException('Enter a valid AYOO Operator code.');
    return $code;
}
/** Short recruitment identifier, not an authentication secret. */
function ayooOperatorGenerateCode():string {
    $letters='';
    for($i=0;$i<3;$i++)$letters.=chr(random_int(65,90));
    return 'AYO'.str_pad((string)random_int(0,999),3,'0',STR_PAD_LEFT).$letters;
}
/** The UNIQUE database index is authoritative; retry only a confirmed code collision. */
function ayooOperatorWithNewCode(PDO $pdo,callable $write):string {
    for($i=0;$i<10;$i++){
        $code=ayooOperatorGenerateCode();
        try{$write($code);return $code;}
        catch(PDOException $e){
            if((int)($e->errorInfo[1]??0)!==1062)throw $e;
            $q=$pdo->prepare('SELECT id FROM ayoo_operators WHERE referral_code=? FOR UPDATE');
            $q->execute([$code]);if(!$q->fetchColumn())throw $e;
        }
    }
    throw new RuntimeException('Unable to allocate a unique operator code. Please try again.');
}
function ayooOperatorFind(PDO $pdo,string $code,bool $lock=false):array {
    $code=ayooOperatorCode($code);
    if(!ayooOperatorReady($pdo))throw new RuntimeException('Operator enrollment is not yet available.');
    $q=$pdo->prepare("SELECT id,display_name,city FROM ayoo_operators WHERE referral_code=? AND status='active'".($lock?' FOR UPDATE':''));
    $q->execute([$code]);$op=$q->fetch(PDO::FETCH_ASSOC);
    if(!$op)throw new RuntimeException('Operator code is invalid or inactive. Check with your operator.');
    return $op;
}
function ayooOperatorDate(string $date,string $time):string {
    $raw=$date.' '.$time;$tz=new DateTimeZone('Asia/Manila');
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$raw,$tz);
    if(!$dt||$dt->format('Y-m-d H:i')!==$raw||$dt<=new DateTimeImmutable('now',$tz)||$dt>new DateTimeImmutable('+180 days',$tz)||!in_array($time,['09:00','10:00','11:00','13:00','14:00','15:00','16:00','17:00'],true))throw new RuntimeException('Choose a future available meeting date and time (Philippine time, within 180 days).');
    return $dt->format('Y-m-d H:i:s');
}
function ayooOperatorText(array $in,string $key,int $max,bool $required=true):string {
    $v=$in[$key]??'';if(!is_string($v))throw new RuntimeException('Invalid application field.');
    $v=trim($v);if(($required&&$v==='')||mb_strlen($v)>$max)throw new RuntimeException('Please complete '.str_replace('_',' ',$key).' correctly.');
    return $v;
}
function ayooOperatorApplication(array $in):array {
    $v=[];foreach(['first_name'=>80,'middle_name'=>80,'last_name'=>80,'address'=>1000,'email'=>190,'city'=>160,'motivation'=>2000,'questions'=>2000] as $k=>$max)$v[$k]=ayooOperatorText($in,$k,$max,!in_array($k,['middle_name','questions'],true));
    $v['email']=strtolower($v['email']);if(!filter_var($v['email'],FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a valid email.');
    $age=filter_var($in['age']??null,FILTER_VALIDATE_INT);if($age===false||$age<18||$age>120)throw new RuntimeException('Applicants must be at least 18 years old.');$v['age']=$age;
    $phone=preg_replace('/\D/','',ayooOperatorText($in,'phone',30));if(strlen($phone)===12&&str_starts_with($phone,'63'))$phone=substr($phone,2);if(strlen($phone)===11&&str_starts_with($phone,'0'))$phone=substr($phone,1);if(!preg_match('/^9[0-9]{9}$/D',$phone))throw new RuntimeException('Enter a valid Philippine mobile number.');$v['phone']='+63'.$phone;
    foreach(['recruit_range'=>['1-10','11-25','26-50','51-100','100+'],'capital_range'=>['below-25000','25000-49999','50000-99999','100000-249999','250000+'],'experience'=>['yes','no']] as $k=>$choices){$v[$k]=ayooOperatorText($in,$k,30);if(!in_array($v[$k],$choices,true))throw new RuntimeException('Select '.str_replace('_',' ',$k).'.');}
    if(($in['equipment']??'')!=='1'||($in['consent']??'')!=='1')throw new RuntimeException('Confirm equipment requirements and privacy consent.');
    if(($in['skip_meeting']??'')==='1'){
        $v['meeting_method']=null;
        $v['preferred_at']=null;
    }else{
        $v['meeting_method']=ayooOperatorText($in,'meeting_method',30);
        if(!in_array($v['meeting_method'],['online','face-to-face'],true))throw new RuntimeException('Select meeting method.');
        $v['preferred_at']=ayooOperatorDate(ayooOperatorText($in,'meeting_date',10),ayooOperatorText($in,'meeting_time',5));
    }
    return $v;
}
function ayooOperatorShareBps(mixed $raw):int {
    if(!is_string($raw)||!preg_match('/^(?:[0-9]|10)(?:\.[0-9]{1,2})?$/D',$raw))throw new RuntimeException('Commission must be between 0 and 10 percent.');
    $bps=(int)round((float)$raw*100);if($bps>1000)throw new RuntimeException('Commission cannot exceed the proposed 10% platform share.');return $bps;
}
