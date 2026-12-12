<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/api/v1/_shared_trip.php';

$db = new class('sqlite::memory:') extends PDO {
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query === "SHOW TABLES LIKE 'deleted_data'") {
            return parent::query("SELECT name FROM sqlite_master WHERE name='deleted_data'");
        }
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
};
$db->sqliteCreateFunction('UTC_TIMESTAMP', static fn(int $precision): string => '2026-12-12 06:00:00', 1);
$db->exec("
    CREATE TABLE deleted_data(entity_type TEXT, entity_id INTEGER);
    CREATE TABLE orders(id INTEGER PRIMARY KEY, rider_id INTEGER, status TEXT);
    CREATE TABLE pabili_requests(id INTEGER PRIMARY KEY, rider_id INTEGER, status TEXT);
    CREATE TABLE pharmacy_requests(id INTEGER PRIMARY KEY, rider_id INTEGER, status TEXT);
    CREATE TABLE ayoo_dispatch_assignments(rider_id INTEGER, service TEXT, service_id INTEGER, state TEXT);
    CREATE TABLE ayoo_dispatch_offers(rider_id INTEGER, service TEXT, service_id INTEGER, state TEXT, expires_at_utc TEXT);
    INSERT INTO orders VALUES (213,3,'rider_assigned'),(214,3,'rider_assigned'),(215,NULL,'ready_for_pickup');
    INSERT INTO pabili_requests VALUES (213,3,'purchased');
    INSERT INTO pharmacy_requests VALUES (215,NULL,'ready_for_pickup');
    INSERT INTO deleted_data VALUES ('order',213),('pharmacy',215);
    INSERT INTO ayoo_dispatch_assignments VALUES (3,'order',213,'queued'),(3,'order',999,'queued');
    INSERT INTO ayoo_dispatch_offers VALUES
        (3,'order',215,'offered','2026-12-12 06:05:00'),
        (3,'pharmacy',215,'offered','2026-12-12 06:05:00'),
        (3,'order',999,'offered','2026-12-12 06:05:00'),
        (3,'order',214,'offered','2026-12-12 05:59:00');
");

$incoming = ['service'=>'order','id'=>215];
if (ayooSharedWorkCount($db, 3, $incoming) !== 2) {
    throw new RuntimeException('Only the two genuine active bookings should fill capacity.');
}
$db->exec("INSERT INTO deleted_data VALUES ('pabili',213)");
if (ayooSharedWorkCount($db, 3, $incoming) !== 1 || ayooSharedWorkCount($db, 3) !== 2) {
    throw new RuntimeException('Trashing one booking should free its slot and keep the valid offer.');
}
$db->exec("INSERT INTO ayoo_dispatch_assignments VALUES (3,'order',215,'queued')");
if (ayooSharedWorkCount($db, 3, $incoming) !== 2) {
    throw new RuntimeException('A valid queued booking still occupies a slot.');
}
echo "PASS: Deleted and orphaned dispatch records do not occupy rider slots.\n";
