<?php
declare(strict_types=1);
require_once __DIR__ . '/_service_area.php';

function ayooCustomerIdentityStatus(PDO $pdo, ?int $userId): string {
    if (!$userId) return 'signed_out';
    try {
        $st=$pdo->prepare("SELECT CASE WHEN verification_status='approved' AND COALESCE(id_front_path,'')<>'' AND COALESCE(id_back_path,'')<>'' AND COALESCE(selfie_with_id_path,'')<>'' THEN 'approved' WHEN verification_status='approved' THEN 'pending' ELSE verification_status END FROM customer_identity_documents WHERE user_id=? LIMIT 1");
        $st->execute([$userId]);
        $status=(string)($st->fetchColumn()?:'missing');
        return in_array($status,['pending','approved','rejected'],true)?$status:($status==='auto_approved'?'pending':'missing');
    } catch (Throwable $e) {
        return 'missing';
    }
}

/** COD uses the selected delivery pin and an admin-approved customer identity. */
function ayooCustomerPaymentPolicy(PDO $pdo, array $input, ?int $userId=null): array {
    $lat=filter_var($input['delivery_latitude']??null,FILTER_VALIDATE_FLOAT);
    $lng=filter_var($input['delivery_longitude']??null,FILTER_VALIDATE_FLOAT);
    $dropValid=$lat!==false && $lng!==false && $lat>=-90 && $lat<=90 && $lng>=-180 && $lng<=180;
    $identity=ayooCustomerIdentityStatus($pdo,$userId);
    $verified=$identity==='approved';
    // Identity approval controls the payment-option lock. Delivery coordinates
    // are validated separately when the customer submits the actual order.
    $codAvailable=$verified;
    $message=match(true){
        $identity==='signed_out'=>'Log in to your verified AYOO account to use COD.',
        $identity==='rejected'=>'Your Valid ID was not approved. Update your account verification before using COD.',
        !$verified=>'COD will be enabled after AYOO Admin verifies your Valid ID.',
        !$dropValid=>'COD is unlocked. Choose the exact delivery address or map pin before placing the order.',
        default=>'COD is available for this verified account.',
    };
    return ['cod_available'=>$codAvailable,'online_available'=>true,'drop_location_valid'=>$dropValid,'identity_status'=>$identity,'account_verified'=>$verified,'message'=>$message];
}
function ayooAssertCustomerPayment(PDO $pdo, string $method, array $input, ?int $userId=null): void {
    if ($method!=='cod') return;
    $policy=ayooCustomerPaymentPolicy($pdo,$input,$userId);
    if (!$policy['cod_available']) ayooJson(['success'=>false,'message'=>$policy['message']],422);
}
