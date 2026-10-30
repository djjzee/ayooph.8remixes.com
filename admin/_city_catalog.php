<?php
declare(strict_types=1);
function adminPhilippineCityCatalog(): array {
    static $catalog = null;
    if ($catalog !== null) return $catalog;
    $data = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/philippine_cities_catalog.json'), true);
    $cities = is_array($data['cities'] ?? null) ? $data['cities'] : [];
    usort($cities, static fn($a,$b) => strcasecmp($a['name'], $b['name']));
    return $catalog = $cities;
}
function adminCityNameKey(string $name): string {
    $name = mb_strtolower($name);
    $name = preg_replace('/\b(city of|city|municipality of|municipality)\b/u', '', $name);
    return preg_replace('/[^\pL\pN]/u', '', $name);
}
function adminCatalogCityMatch(array $catalogCity, array $configured): ?array {
    $nameKey = adminCityNameKey($catalogCity['name']);
    $uniqueName = count(array_filter(adminPhilippineCityCatalog(), static fn($city) => adminCityNameKey($city['name']) === $nameKey)) === 1;
    foreach ($configured as $row) {
        if (adminCityNameKey($catalogCity['name']) === adminCityNameKey($row['city_name']) &&
            ($catalogCity['province'] === '' || ($uniqueName && empty($row['province_name'])) || (!empty($row['province_name']) && adminCityNameKey($catalogCity['province']) === adminCityNameKey($row['province_name'])))) return $row;
    }
    return null;
}
