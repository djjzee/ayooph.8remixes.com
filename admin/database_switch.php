<?php
declare(strict_types=1);
// The production website has a single fixed database configuration.
// There is no web-accessible database/environment switch.
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Location: transaction_control.php',true,302);
exit;
