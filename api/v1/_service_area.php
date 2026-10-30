<?php
declare(strict_types=1);

/**
 * AYOO dynamic service-city helpers.
 *
 * GeoJSON follows RFC 7946 / OpenStreetMap coordinate order: [longitude, latitude].
 * This file intentionally has no bootstrap require so it can be shared by API and Admin.
 */

function ayooServiceCitiesTableReady(PDO $pdo): bool
{
    static $cache = [];
    $key = spl_object_id($pdo);
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $st = $pdo->query("SHOW TABLES LIKE 'service_cities'");
        return $cache[$key] = (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return $cache[$key] = false;
    }
}

function ayooServiceCityKey(string $city, string $province = '', string $countryCode = 'PH'): string
{
    $norm = static function (string $value): string {
        $value = trim(mb_strtolower($value));
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($ascii) && $ascii !== '') $value = $ascii;
        }
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?: '';
        return trim($value, '-');
    };
    return $norm($city) . '|' . $norm($province) . '|' . strtolower(trim($countryCode ?: 'PH'));
}

function ayooServiceRoleColumn(?string $role): ?string
{
    return match (strtolower(trim((string)$role))) {
        'customer' => 'allow_customers',
        'vendor' => 'allow_vendors',
        'rider' => 'allow_riders',
        default => null,
    };
}

function ayooPointOnSegment(float $x, float $y, float $x1, float $y1, float $x2, float $y2, float $epsilon = 1.0e-10): bool
{
    $cross = ($y - $y1) * ($x2 - $x1) - ($x - $x1) * ($y2 - $y1);
    if (abs($cross) > $epsilon) return false;
    $lenSq = ($x2 - $x1) ** 2 + ($y2 - $y1) ** 2;
    if ($lenSq <= $epsilon) {
        return (($x - $x1) ** 2 + ($y - $y1) ** 2) <= $epsilon;
    }
    $dot = ($x - $x1) * ($x2 - $x1) + ($y - $y1) * ($y2 - $y1);
    if ($dot < -$epsilon) return false;
    return $dot <= $lenSq + $epsilon;
}

function ayooPointInRing(float $lat, float $lng, array $ring): bool
{
    $n = count($ring);
    if ($n < 3) return false;
    $inside = false;
    $x = $lng;
    $y = $lat;
    for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
        if (!is_array($ring[$i]) || !is_array($ring[$j]) || count($ring[$i]) < 2 || count($ring[$j]) < 2) continue;
        $xi = (float)$ring[$i][0]; $yi = (float)$ring[$i][1];
        $xj = (float)$ring[$j][0]; $yj = (float)$ring[$j][1];
        if (ayooPointOnSegment($x, $y, $xi, $yi, $xj, $yj)) return true;
        $intersects = (($yi > $y) !== ($yj > $y)) &&
            ($x < (($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1.0e-30) + $xi));
        if ($intersects) $inside = !$inside;
    }
    return $inside;
}

function ayooPointInPolygonCoordinates(float $lat, float $lng, array $rings): bool
{
    if (!$rings || !is_array($rings[0] ?? null)) return false;
    if (!ayooPointInRing($lat, $lng, $rings[0])) return false;
    // Interior rings are holes.
    for ($i = 1, $n = count($rings); $i < $n; $i++) {
        if (is_array($rings[$i]) && ayooPointInRing($lat, $lng, $rings[$i])) return false;
    }
    return true;
}

function ayooPointInGeoJson(float $lat, float $lng, string|array|null $geojson): bool
{
    if (is_string($geojson)) {
        $geojson = json_decode($geojson, true);
    }
    if (!is_array($geojson)) return false;
    $type = (string)($geojson['type'] ?? '');
    $coords = $geojson['coordinates'] ?? null;
    if (!is_array($coords)) return false;
    if ($type === 'Polygon') return ayooPointInPolygonCoordinates($lat, $lng, $coords);
    if ($type === 'MultiPolygon') {
        foreach ($coords as $polygon) {
            if (is_array($polygon) && ayooPointInPolygonCoordinates($lat, $lng, $polygon)) return true;
        }
    }
    return false;
}

function ayooFindServiceCityByPoint(PDO $pdo, float $lat, float $lng, ?string $role = null, bool $activeOnly = true): ?array
{
    if (!ayooServiceCitiesTableReady($pdo)) return null;
    $where = ["boundary_geojson IS NOT NULL", "boundary_geojson <> ''"];
    $params = [];
    if ($activeOnly) $where[] = 'is_active = 1';
    $roleColumn = ayooServiceRoleColumn($role);
    if ($roleColumn !== null) $where[] = $roleColumn . ' = 1';
    // Bounding-box prefilter keeps polygon checks cheap.
    $where[] = '(bbox_south IS NULL OR bbox_south <= ?)'; $params[] = $lat;
    $where[] = '(bbox_north IS NULL OR bbox_north >= ?)'; $params[] = $lat;
    $where[] = '(bbox_west IS NULL OR bbox_west <= ?)'; $params[] = $lng;
    $where[] = '(bbox_east IS NULL OR bbox_east >= ?)'; $params[] = $lng;
    $sql = 'SELECT * FROM service_cities WHERE ' . implode(' AND ', $where) . ' ORDER BY city_name ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (ayooPointInGeoJson($lat, $lng, (string)$row['boundary_geojson'])) return $row;
    }
    return null;
}

function ayooServiceCityPublicRow(array $row, bool $includeBoundary = false): array
{
    $out = [
        'id' => (int)$row['id'],
        'city_name' => (string)$row['city_name'],
        'province_name' => (string)($row['province_name'] ?? ''),
        'region_name' => (string)($row['region_name'] ?? ''),
        'display_name' => (string)($row['display_name'] ?? ''),
        'country_code' => strtoupper((string)($row['country_code'] ?? 'PH')),
        'is_active' => (bool)$row['is_active'],
        'allow_customers' => (bool)$row['allow_customers'],
        'allow_vendors' => (bool)$row['allow_vendors'],
        'allow_riders' => (bool)$row['allow_riders'],
        'boundary_ready' => trim((string)($row['boundary_geojson'] ?? '')) !== '',
        'center_latitude' => $row['center_latitude'] !== null ? (float)$row['center_latitude'] : null,
        'center_longitude' => $row['center_longitude'] !== null ? (float)$row['center_longitude'] : null,
        'updated_at' => (string)$row['updated_at'],
    ];
    if ($includeBoundary && trim((string)($row['boundary_geojson'] ?? '')) !== '') {
        $out['boundary_geojson'] = json_decode((string)$row['boundary_geojson'], true);
    }
    return $out;
}

function ayooServiceAreaHttpGetJson(string $url): array
{
    $body = false;
    $ua = 'AYOO-ServiceCities/1.0';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Accept-Language: en'],
            CURLOPT_USERAGENT => $ua,
        ]);
        // WAMP's OpenSSL build needs Windows' trusted CA store when no valid CA bundle is configured.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
            $configuredCa = (string)ini_get('curl.cainfo');
            if ($configuredCa !== '' && !is_file($configuredCa)) curl_setopt($ch, CURLOPT_CAINFO, null);
        }
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('City boundary lookup failed' . ($err !== '' ? ': ' . $err : '.'));
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 18,
            'header' => "Accept: application/json\r\nAccept-Language: en\r\nUser-Agent: {$ua}\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) throw new RuntimeException('City boundary lookup failed. Server outbound HTTP is unavailable.');
    }
    $decoded = json_decode((string)$body, true);
    if (!is_array($decoded)) throw new RuntimeException('City boundary provider returned invalid data.');
    return $decoded;
}

function ayooLookupPhilippineCityBoundary(string $city, string $province = '', string $region = ''): array
{
    $city = trim($city); $province = trim($province); $region = trim($region);
    if ($city === '') throw new RuntimeException('City name is required.');

    $normalize = static function (string $value): string {
        $value = mb_strtolower(trim($value));
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($ascii) && $ascii !== '') $value = $ascii;
        }
        $value = preg_replace('/\b(city of|city|municipality of|municipality)\b/', ' ', $value) ?: $value;
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?: '';
        return trim(preg_replace('/\s+/', ' ', $value) ?: '');
    };

    $targetCity = $normalize($city);
    $targetProvince = $normalize($province);

    // Nominatim can return a POI/building whose name contains the city name
    // (for example "SM City Iligan") before the actual city relation.  Never
    // accept the first polygon blindly; rank only city/administrative results.
    $queries = [];
    $queries[] = implode(', ', array_values(array_filter([$city, $province, $region, 'Philippines'], static fn($v) => trim((string)$v) !== '')));
    if ($province !== '') $queries[] = implode(', ', [$city, $province, 'Philippines']);
    $queries[] = implode(', ', [$city, 'Philippines']);
    $queries = array_values(array_unique($queries));

    $best = null;
    $bestScore = -PHP_INT_MAX;

    foreach ($queries as $query) {
        $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
            'q' => $query,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            'namedetails' => 1,
            'extratags' => 1,
            'polygon_geojson' => 1,
            'countrycodes' => 'ph',
            'limit' => 15,
        ], '', '&', PHP_QUERY_RFC3986);

        $results = ayooServiceAreaHttpGetJson($url);
        foreach ($results as $candidate) {
            if (!is_array($candidate)) continue;
            $geo = $candidate['geojson'] ?? null;
            $geoType = is_array($geo) ? (string)($geo['type'] ?? '') : '';
            if (!in_array($geoType, ['Polygon', 'MultiPolygon'], true)) continue;

            $category = strtolower((string)($candidate['category'] ?? $candidate['class'] ?? ''));
            $type = strtolower((string)($candidate['type'] ?? ''));
            $addresstype = strtolower((string)($candidate['addresstype'] ?? ''));
            $osmType = strtolower((string)($candidate['osm_type'] ?? ''));
            $display = (string)($candidate['display_name'] ?? '');
            $displayNorm = $normalize($display);
            $address = is_array($candidate['address'] ?? null) ? $candidate['address'] : [];
            $providerCity = (string)($address['city'] ?? $address['municipality'] ?? $address['town'] ?? '');
            $providerProvince = (string)($address['province'] ?? $address['state'] ?? '');
            $candidateName = (string)($candidate['name'] ?? $candidate['namedetails']['name'] ?? $providerCity);
            $nameNorm = $normalize($candidateName);
            $providerCityNorm = $normalize($providerCity);
            $providerProvinceNorm = $normalize($providerProvince);

            // Hard reject common POI/building polygons. This fixes cases such as
            // "SM City Iligan" being stored as the service-city boundary.
            $badCategories = ['amenity','building','shop','tourism','leisure','office','commercial','historic','man_made','highway'];
            if (in_array($category, $badCategories, true)) continue;

            $isAdministrative = $category === 'boundary' && $type === 'administrative';
            $isCityPlace = $category === 'place' && in_array($type, ['city','municipality','town'], true);
            $addressLooksCity = in_array($addresstype, ['city','municipality','town'], true);
            if (!$isAdministrative && !$isCityPlace && !$addressLooksCity) continue;

            $score = 0;
            if ($isAdministrative) $score += 100;
            if ($isCityPlace) $score += 75;
            if ($addressLooksCity) $score += 35;
            if ($osmType === 'relation') $score += 25;

            if ($targetCity !== '') {
                if ($nameNorm === $targetCity || $providerCityNorm === $targetCity) $score += 90;
                elseif (str_contains(' '.$displayNorm.' ', ' '.$targetCity.' ')) $score += 35;
                else $score -= 80;
            }
            if ($targetProvince !== '') {
                if ($providerProvinceNorm === $targetProvince || str_contains(' '.$displayNorm.' ', ' '.$targetProvince.' ')) $score += 30;
                else $score -= 15;
            }

            // A real city boundary has a meaningful geographic extent. This is
            // only a tie-breaker, not a hard requirement, so compact cities work.
            $bbox = $candidate['boundingbox'] ?? [];
            if (isset($bbox[0], $bbox[1], $bbox[2], $bbox[3])) {
                $height = abs((float)$bbox[1] - (float)$bbox[0]);
                $width = abs((float)$bbox[3] - (float)$bbox[2]);
                $extent = $height * $width;
                if ($extent >= 0.001) $score += 20;
                elseif ($extent >= 0.0001) $score += 8;
                else $score -= 20;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $candidate;
            }
        }

        // A strong administrative/name match is enough; avoid unnecessary calls.
        if ($best !== null && $bestScore >= 180) break;
    }

    if ($best === null || $bestScore < 90) {
        throw new RuntimeException('No reliable administrative city boundary was found for "' . $city . '". Try including the province/region and refresh again.');
    }

    $geo = $best['geojson'];
    $bbox = $best['boundingbox'] ?? [];
    $address = is_array($best['address'] ?? null) ? $best['address'] : [];
    return [
        'display_name' => (string)($best['display_name'] ?? $city),
        'osm_type' => (string)($best['osm_type'] ?? ''),
        'osm_id' => isset($best['osm_id']) ? (int)$best['osm_id'] : null,
        'center_latitude' => isset($best['lat']) ? (float)$best['lat'] : null,
        'center_longitude' => isset($best['lon']) ? (float)$best['lon'] : null,
        'bbox_south' => isset($bbox[0]) ? (float)$bbox[0] : null,
        'bbox_north' => isset($bbox[1]) ? (float)$bbox[1] : null,
        'bbox_west' => isset($bbox[2]) ? (float)$bbox[2] : null,
        'bbox_east' => isset($bbox[3]) ? (float)$bbox[3] : null,
        'boundary_geojson' => json_encode($geo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'provider_city' => (string)($address['city'] ?? $address['municipality'] ?? $address['town'] ?? ''),
        'provider_province' => (string)($address['province'] ?? $address['state'] ?? ''),
        'provider_region' => (string)($address['region'] ?? ''),
    ];
}
