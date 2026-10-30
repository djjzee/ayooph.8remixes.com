<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_vendor.php';
require_once dirname(__DIR__, 2) . '/pharmacy/_pharmacy.php';

function ayooVendorPharmacyContext(PDO $pdo): array
{
    $ctx = ayooVendorContext($pdo);
    if (($ctx['vendor']['business_type'] ?? '') !== 'pharmacy') {
        ayooJson(['success'=>false,'message'=>'This section is available only to pharmacy vendors.'],403);
    }
    return $ctx;
}
