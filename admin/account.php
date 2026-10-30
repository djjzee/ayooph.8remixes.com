<?php
declare(strict_types=1);
require_once __DIR__ . '/_stage2.php';
$admin = requireAdmin();
$csrf = csrfToken();
$flash = takeFlash();
$permissions = adminPermissionKeys((int)$admin['id']);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>My Account · AYOO Administration</title>
<link rel="stylesheet" href="assets/admin.css?v=7">
</head>
<body>
<main class="account-page-shell">
<a class="account-back" href="index.php">← Back to Administration</a>
<div class="account-page-grid">
<section class="panel account-profile-card">
<span class="eyebrow">MY ACCOUNT</span>
<div class="account-avatar"><?=e(strtoupper(substr((string)$admin['name'],0,1)))?></div>
<h1><?=e((string)$admin['name'])?></h1>
<p><?=e((string)$admin['email'])?></p>
<div class="account-meta"><div><small>Access level</small><b><?=e(adminLevelLabel((string)$admin['admin_level']))?></b></div><div><small>Role</small><b><?=e((string)($admin['role_name']?:'Master Admin'))?></b></div><div><small>Title</small><b><?=e((string)($admin['title']?:'Administrator'))?></b></div><div><small>Department</small><b><?=e((string)($admin['department']?:'Administration'))?></b></div></div>
</section>
<section class="panel account-password-card">
<div class="panel-head"><div><h2>Change password</h2><p>Update your own AYOO Administration password.</p></div></div>
<?php if($flash):?><div class="alert <?=e((string)$flash['type'])?>"><?=e((string)$flash['message'])?></div><?php endif;?>
<form method="post" action="actions.php" class="form-grid one">
<input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="admin_password"><input type="hidden" name="return_to" value="account.php">
<label>Current password<input class="input" type="password" name="current_password" required autocomplete="current-password"></label>
<label>New password<input class="input" type="password" name="new_password" minlength="8" required autocomplete="new-password"><small>Use at least 8 characters.</small></label>
<button class="btn primary" type="submit">Change my password</button>
</form>
<div class="account-security-note"><b>Security</b><span>Your login attempts and administration actions may be recorded in AYOO audit logs.</span></div>
</section>
</div>
</main>
</body></html>
