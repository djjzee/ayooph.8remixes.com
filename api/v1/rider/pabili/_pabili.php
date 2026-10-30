<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_rider.php';
require_once dirname(__DIR__, 2) . '/pabili/_pabili.php';

function ayooRiderPabiliPayload(array $row): array
{
    $payload = ayooPabiliPayload($row);
    $payload['customer_name'] = (string)$row['customer_name'];
    $payload['customer_phone'] = $row['customer_phone'] !== null ? (string)$row['customer_phone'] : null;
    return $payload;
}

function ayooRiderPabiliBaseQuery(): string
{
    return "SELECT p.*, c.name AS customer_name, c.phone AS customer_phone,
                   ru.name AS rider_name, ru.phone AS rider_phone,
                   r.current_latitude AS rider_latitude, r.current_longitude AS rider_longitude,
                   r.last_location_at AS rider_last_location_at
            FROM pabili_requests p
            JOIN users c ON c.id=p.customer_id
            LEFT JOIN riders r ON r.id=p.rider_id
            LEFT JOIN users ru ON ru.id=r.user_id";
}
