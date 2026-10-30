<?php
declare(strict_types=1);
require_once __DIR__ . '/_pharmacy.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ayooJson(['success'=>false,'message'=>'Method not allowed.'],405);
$pdo=ayooDb();$ctx=ayooVendorPharmacyContext($pdo);$vid=(int)$ctx['vendor']['vendor_id'];$id=(int)($_GET['id']??0);
$st=$pdo->prepare('SELECT prescription_image_url FROM pharmacy_requests WHERE id=? AND vendor_id=? LIMIT 1');$st->execute([$id,$vid]);$row=$st->fetch();
if(!$row)ayooJson(['success'=>false,'message'=>'Prescription request not found.'],404);
ayooPharmacyStreamImage((string)$row['prescription_image_url']);
