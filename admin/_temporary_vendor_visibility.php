<?php
// AYOO Temporary Vendor Display Controls — admin-only, non-destructive.
// Turn the two flags to false to permanently restore normal admin visibility.
declare(strict_types=1);

const AYOO_TEMP_HIDE_VENDOR_ADMIN_LIST = true;
const AYOO_TEMP_HIDE_VENDOR_COMMAND_MAP = true;

function ayooTempShowVendorList(): bool {
    return !AYOO_TEMP_HIDE_VENDOR_ADMIN_LIST || (string)($_GET['show_vendors'] ?? '') === '1';
}

/** Keep riders, customers and Smart Pabili store pins; hide registered partner-vendor pins. */
function ayooTempCommandMapEntities(array $entities): array {
    if (!AYOO_TEMP_HIDE_VENDOR_COMMAND_MAP) return $entities;
    return array_values(array_filter($entities, static function($entity): bool {
        if (!is_array($entity) || ($entity['type'] ?? '') !== 'store') return true;
        if (($entity['organizer_model'] ?? '') === 'smart_pabili') return true;
        if (($entity['catalog_source'] ?? '') === 'pabili' && empty($entity['organizer_brand'])) return true;
        return false;
    }));
}
