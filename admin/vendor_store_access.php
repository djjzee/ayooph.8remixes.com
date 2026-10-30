<?php
declare(strict_types=1);
// _stage2 loads the admin session helpers and the fail-safe adminAudit() helper.
// Loading only _admin.php caused a fatal "undefined function adminAudit" error.
require_once __DIR__.'/_stage2.php';
require_once dirname(__DIR__).'/api/v1/_store_organizer.php';
$admin=requireAdminPermission('vendors.manage');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit('Method not allowed.');}
verifyCsrf();$vendorId=(int)($_POST['vendor_id']??0);if($vendorId<1){flash('error','Vendor not found.');header('Location: index.php?section=vendors');exit;}
$pdo=adminDb();$s=$pdo->prepare("SELECT v.id,v.user_id,v.business_name FROM vendors v JOIN users u ON u.id=v.user_id WHERE v.id=? AND u.role='vendor' LIMIT 1");$s->execute([$vendorId]);$vendor=$s->fetch();if(!$vendor){flash('error','Vendor not found.');header('Location: index.php?section=vendors');exit;}
if(ayooSoIsCatalogVendor($pdo,$vendorId)&&!adminHasPermission('products.manage',$admin)){http_response_code(403);exit('Product management permission is required for the shared brand catalog.');}
adminAudit($pdo,(int)$admin['id'],'vendor.portal_accessed','vendor',$vendorId,['business_name'=>$vendor['business_name']]);
session_write_close();session_name('ayoo_vendor_portal_'.ayooEnvironmentMode());session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);session_regenerate_id(true);
$_SESSION['vendor_user_id']=(int)$vendor['user_id'];$_SESSION['vendor_admin_delegated']=true;$_SESSION['vendor_admin_id']=(int)$admin['id'];$_SESSION['vendor_admin_name']=(string)$admin['name'];$_SESSION['vendor_admin_expires']=time()+7200;unset($_SESSION['vendor_csrf']);session_write_close();
header('Location: ../vendor/');exit;
