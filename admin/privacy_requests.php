<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';
require_once __DIR__.'/_private_contacts.php';adminContactAccess(adminDb(),requireAdmin(),'privacy_requests.php');

require_once __DIR__ . '/_sidebar.php';
$admin = requireAdminPermission('privacy.view');
$pdo = adminDb();
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS privacy_requests (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        request_type ENUM('privacy','deletion') NOT NULL,
        name VARCHAR(120) NOT NULL,
        email VARCHAR(190) NULL,
        phone VARCHAR(30) NULL,
        message TEXT NULL,
        status ENUM('new','processing','completed','rejected') NOT NULL DEFAULT 'new',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_privacy_requests_type_status_created (request_type,status,created_at),
        KEY idx_privacy_requests_email (email),
        KEY idx_privacy_requests_phone (phone)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!adminHasPermission('privacy.manage',$admin)) { http_response_code(403); exit('Access denied.'); }
    verifyCsrf();
    $id = (int)($_POST['id'] ?? 0);
    $status = (string)($_POST['status'] ?? '');
    if ($id > 0 && in_array($status, ['new','processing','completed','rejected'], true)) {
        $stmt = $pdo->prepare('UPDATE privacy_requests SET status=? WHERE id=?');
        $stmt->execute([$status, $id]);
        flash('success', 'Privacy request status updated.');
    }
    header('Location: privacy_requests.php');
    exit;
}

$rows = $pdo->query("SELECT * FROM privacy_requests ORDER BY CASE status WHEN 'new' THEN 0 WHEN 'processing' THEN 1 ELSE 2 END, created_at DESC LIMIT 500")->fetchAll();
$flash = takeFlash();
$csrf = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Privacy Requests · AYOO Admin</title>
  <link rel="stylesheet" href="assets/admin.css?v=24">
  <style>
    body{background:#f6f7fb}.legal-wrap{max-width:1250px;margin:0 auto;padding:28px}.legal-head{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;margin-bottom:20px}.legal-head h1{margin:0}.legal-card{background:#fff;border:1px solid #e6e8ef;border-radius:18px;padding:18px;box-shadow:0 12px 34px rgba(16,24,40,.06);overflow:auto}.legal-table{width:100%;border-collapse:collapse;min-width:980px}.legal-table th,.legal-table td{padding:12px;border-bottom:1px solid #eceef3;text-align:left;vertical-align:top}.legal-table th{font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#667085}.legal-table small{display:block;color:#667085;margin-top:3px}.legal-message{max-width:360px;white-space:pre-wrap}.tag{display:inline-block;padding:5px 8px;border-radius:999px;background:#f2f4f7;font-size:12px;font-weight:800}.tag.deletion{background:#fff3e0;color:#9a5200}.tag.privacy{background:#eef4ff;color:#3538cd}.legal-actions form{display:flex;gap:8px}.legal-actions select{min-width:110px;padding:8px;border-radius:9px;border:1px solid #d0d5dd}.top-links{display:flex;gap:10px;flex-wrap:wrap}.top-links a{display:inline-flex;padding:10px 13px;border-radius:10px;background:#fff;border:1px solid #dfe3eb;text-decoration:none;color:#172033;font-weight:700}.flash{background:#ecfdf3;color:#067647;border:1px solid #abefc6;border-radius:12px;padding:12px 14px;margin-bottom:16px}
  </style>
</head>
<body>
  <div class="app-shell">
    <?=adminSidebar($admin,'privacy',[],adminRbacReady($pdo))?>
    <div class="sidebar-scrim" data-menu-close></div>
    <main class="main ayoo-main privacy-admin-page">
      <header class="topbar ayoo-topbar"><button class="menu-btn" type="button" data-menu aria-label="Buksan ang admin menu" aria-controls="sidebar" aria-expanded="false">☰</button><div class="topbar-title"><span class="top-kicker">APP &amp; SETTINGS</span></div></header>
      <div class="legal-wrap">
    <div class="legal-head">
      <div><small>AYOO ADMIN</small><h1>Privacy & deletion requests</h1><p>Requests submitted from the public Privacy Policy and Delete Account pages.</p></div>
      <div class="top-links"><a href="index.php">← Admin dashboard</a><a href="../privacy/" target="_blank">Privacy Policy ↗</a><a href="../delete-account/" target="_blank">Delete Account ↗</a></div>
    </div>
    <?php if ($flash): ?><div class="flash"><?=e((string)$flash['message'])?></div><?php endif; ?>
    <div class="legal-card">
      <?php if (!$rows): ?><p>No privacy requests yet.</p><?php else: ?>
      <table class="legal-table">
        <thead><tr><th>ID / Type</th><th>User</th><th>Contact</th><th>Message</th><th>Submitted</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
          <tr>
            <td><b>#<?= (int)$r['id'] ?></b><small><span class="tag <?=e((string)$r['request_type'])?>"><?=e(ucfirst((string)$r['request_type']))?></span></small></td>
            <td><b><?=e((string)$r['name'])?></b></td>
            <td><?=e((string)($r['email'] ?: '—'))?><small><?=e((string)($r['phone'] ?: ''))?></small></td>
            <td class="legal-message"><?=e((string)($r['message'] ?: '—'))?></td>
            <td><?=e(date('M d, Y h:i A', strtotime((string)$r['created_at'])))?></td>
            <td class="legal-actions"><?php if(adminHasPermission('privacy.manage',$admin)):?><form method="post"><input type="hidden" name="csrf" value="<?=e($csrf)?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="status"><?php foreach(['new','processing','completed','rejected'] as $s): ?><option value="<?=$s?>" <?=$s===$r['status']?'selected':''?>><?=e(ucfirst($s))?></option><?php endforeach; ?></select><button class="btn primary" type="submit">Save</button></form><?php else:?><span class="tag">View only</span><?php endif;?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
      </div>
    </main>
  </div>
  <script src="assets/admin.js?v=24"></script>
</body>
</html>
