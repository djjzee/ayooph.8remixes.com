<?php
declare(strict_types=1);

require_once __DIR__ . '/_service_area.php';

const AYOO_RIDER_GPS_MAX_AGE_SECONDS = 120;

function ayooRiderGpsAgeSeconds(PDO $pdo, int $riderId): ?int
{
    if ($riderId <= 0) return null;
    $st = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,last_location_at,NOW()) FROM riders WHERE id=?');
    $st->execute([$riderId]);
    $value = $st->fetchColumn();
    return ($value === false || $value === null) ? null : max(0, (int)$value);
}

/**
 * Return one authoritative rider/jobs eligibility result.
 *
 * GPS age is calculated entirely by MySQL because last_location_at is written
 * with MySQL NOW(). Comparing that value with PHP time() is unsafe when the
 * PHP and MySQL processes use different time zones.
 */
function ayooRiderEligibility(PDO $pdo, array $rider, bool $requireAvailableStatus = true): array
{
    $riderId = (int)($rider['rider_id'] ?? $rider['id'] ?? 0);
    $lat = isset($rider['current_latitude']) && is_numeric($rider['current_latitude'])
        ? (float)$rider['current_latitude'] : null;
    $lng = isset($rider['current_longitude']) && is_numeric($rider['current_longitude'])
        ? (float)$rider['current_longitude'] : null;
    $status = strtolower((string)($rider['online_status'] ?? 'offline'));

    $gpsAge = null;
    if (array_key_exists('gps_age_seconds', $rider) && $rider['gps_age_seconds'] !== null) {
        $gpsAge = max(0, (int)$rider['gps_age_seconds']);
    } elseif ($riderId > 0) {
        $gpsAge = ayooRiderGpsAgeSeconds($pdo, $riderId);
    }

    $coordinatesValid = $lat !== null && $lng !== null
        && is_finite($lat) && is_finite($lng)
        && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
    $matchedAny = $coordinatesValid ? ayooFindServiceCityByPoint($pdo, $lat, $lng, null, false) : null;
    $matchedRider = $coordinatesValid ? ayooFindServiceCityByPoint($pdo, $lat, $lng, 'rider', true) : null;

    $reason = 'eligible';
    $message = 'Rider is eligible to receive bookings.';
    if ($requireAvailableStatus && $status === 'busy') {
        $reason = 'rider_busy';
        $message = 'Rider has an active delivery.';
    } elseif ($requireAvailableStatus && $status !== 'online') {
        $reason = 'rider_offline';
        $message = 'Rider is Offline.';
    } elseif (!$coordinatesValid) {
        $reason = 'coordinates_invalid';
        $message = 'Rider GPS coordinates are invalid or missing.';
    } elseif ($gpsAge === null) {
        $reason = 'gps_unavailable';
        $message = 'Rider GPS is unavailable.';
    } elseif ($gpsAge > AYOO_RIDER_GPS_MAX_AGE_SECONDS) {
        $reason = 'gps_expired';
        $message = 'Rider GPS is expired.';
    } elseif ($matchedRider === null) {
        if ($matchedAny !== null && !(bool)($matchedAny['is_active'] ?? false)) {
            $reason = 'service_area_inactive';
            $message = 'Matched service area is inactive.';
        } elseif ($matchedAny !== null && !(bool)($matchedAny['allow_riders'] ?? false)) {
            $reason = 'riders_disabled';
            $message = 'Service area is disabled for riders.';
        } else {
            $reason = 'outside_service_area';
            $message = 'Rider is outside an active Rider service area.';
        }
    }

    return [
        'eligible' => $reason === 'eligible',
        'reason' => $reason,
        'message' => $message,
        'online_status' => $status,
        'latitude' => $lat,
        'longitude' => $lng,
        'gps_age_seconds' => $gpsAge,
        'gps_max_age_seconds' => AYOO_RIDER_GPS_MAX_AGE_SECONDS,
        'matched_service_area' => $matchedRider ? ayooServiceCityPublicRow($matchedRider, false)
            : ($matchedAny ? ayooServiceCityPublicRow($matchedAny, false) : null),
    ];
}
