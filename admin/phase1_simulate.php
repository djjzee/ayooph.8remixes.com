<?php
declare(strict_types=1);
require_once __DIR__.'/_stage2.php';
require_once __DIR__.'/_phase1_settings.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$admin=requireAdminPermission('settings.view');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {http_response_code(405);echo json_encode(['error'=>'POST required']);exit;}
verifyCsrf();
try {
    $pdo=adminDb();
    if (!ayooPhase1Ready($pdo)) throw new RuntimeException('Phase 1 database migration is required.');
    $settings=ayooPhase1Settings($pdo);
    $read=static function(string $key):float {
        $v=$_POST[$key]??null;
        if (!is_scalar($v)||!preg_match('/^\d+(?:\.\d{1,3})?$/D',trim((string)$v))) throw new InvalidArgumentException('Invalid '.$key);
        return (float)$v;
    };
    $vendorId=isset($_POST['vendor_id'])&&ctype_digit((string)$_POST['vendor_id'])?(int)$_POST['vendor_id']:0;
    if($vendorId>0 && ayooEnvironmentIsTest()){
        $rate=ayooP3VendorRate($pdo,$vendorId,$settings);
        $settings['vendor_commission_pct']=$rate['rate'];
    }
    $result=ayooPhase1Calculate($settings,$read('subtotal'),$read('delivery_km'),$read('pickup_km'),$read('tip'));
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
