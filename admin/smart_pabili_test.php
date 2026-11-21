<?php
declare(strict_types=1);
// Legacy online QR and simulated-fund testing is not available on production.
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
http_response_code(404);
exit('Not available on AYOO LIVE PRODUCTION.');
