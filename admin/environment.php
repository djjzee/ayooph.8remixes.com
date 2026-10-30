<?php
declare(strict_types=1);
require_once __DIR__ . '/_admin.php';

$admin = requireAdmin();
if (($admin['admin_level'] ?? '') !== 'master') {
    http_response_code(403);
    exit('Only the Master Admin can manage payment activation.');
}

// AYOO now has one production database. Keep this retired endpoint fail-closed
// so an old cached Admin page cannot switch databases or enable real money.
flash('danger', 'The database TEST/LIVE switch was retired. Use payment provider Settings to change only the payment gateway mode.');
header('Location: payment_settings.php');
exit;
