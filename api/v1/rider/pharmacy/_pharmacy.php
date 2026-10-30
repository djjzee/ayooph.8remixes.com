<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/pharmacy/_pharmacy.php';

function ayooRiderPharmacyPayload(array $row): array
{
    return ayooPharmacyPayload($row);
}
