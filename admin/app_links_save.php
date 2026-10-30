<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
require_once dirname(__DIR__) . '/config/app_downloads.php';
$admin = requireAdminPermission('apps.manage');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { header('Location: index.php?section=apps'); exit; }
verifyCsrf();

$appKey = (string)($_POST['app_key'] ?? '');
$catalog = ayooAppDownloadCatalog();
if (!isset($catalog[$appKey])) { flash('danger','Invalid AYOO app selection.'); header('Location: index.php?section=apps'); exit; }

$links = ['google'=>trim((string)($_POST['google_url'] ?? '')), 'safari'=>trim((string)($_POST['safari_url'] ?? ''))];
foreach ($links as $platform=>$url) {
    if ($url !== '' && !filter_var($url,FILTER_VALIDATE_URL)) {
        flash('danger',ucfirst($platform).' URL must be a complete http:// or https:// link.');
        header('Location: index.php?section=apps'); exit;
    }
}

$pdo = adminDb();
$stmt = $pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,description,updated_by) VALUES(?,?,'app_downloads',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_group='app_downloads',description=VALUES(description),updated_by=VALUES(updated_by)");
foreach ($links as $platform=>$url) {
    $stmt->execute(["app_{$appKey}_{$platform}_url",$url,ucfirst($platform).' download URL for '.$catalog[$appKey]['name'],(int)$admin['id']]);
}
adminAudit($pdo,(int)$admin['id'],'app.links.updated','mobile_app',null,['app'=>$appKey,'google_url'=>$links['google'],'safari_url'=>$links['safari']]);
flash('success',$catalog[$appKey]['name'].' download links saved. Login buttons and QR codes are now updated.');
header('Location: index.php?section=apps');exit;
