<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/environment.php';
$base = require dirname(__DIR__) . '/config/config.php';
if (ayooEnvironmentMode() !== 'test') throw new RuntimeException('TEST mode required.');

$scratchName = 'ayoo_phase10_rehearsal';
$local = ayooEnvironmentPdo($base['db']);
$exists = $local->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=?');
$exists->execute([$scratchName]);
if ((int)$exists->fetchColumn() !== 0) throw new RuntimeException('Scratch database already exists; refusing to overwrite it.');

$live = ayooEnvironmentPdo(ayooEnvironmentDatabaseConfig('live', $base['db']));
$local->exec("CREATE DATABASE `{$scratchName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$scratchConfig=$base['db'];
$scratchConfig['database']=$scratchName;
$scratch=ayooEnvironmentPdo($scratchConfig);
$scratch->exec('SET FOREIGN_KEY_CHECKS=0');

$tables=$live->query('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name')->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $quoted=str_replace('`','``',(string)$table);
    $row=$live->query("SHOW CREATE TABLE `{$quoted}`")->fetch(PDO::FETCH_NUM);
    if (!is_array($row) || !isset($row[1])) throw new RuntimeException("Cannot read DDL for {$table}");
    $scratch->exec((string)$row[1]);
}
$scratch->exec('SET FOREIGN_KEY_CHECKS=1');

$migrations=[
    '027_ayoo_wallet.sql',
    '035_phase1_admin_financial_settings.sql',
    '036_phase2_road_delivery_test.sql',
    '037_phase3_commissions_test.sql',
    '038_phase4_handover_test.sql',
    '039_phase5_cod_accountability_test.sql',
    '040_phase6_settlements_test.sql',
    '042_phase9_security_readiness.sql',
];
foreach ($migrations as $file) {
    $sql=file_get_contents(dirname(__DIR__).'/database/'.$file);
    if (!is_string($sql)) throw new RuntimeException("Cannot read {$file}");
    $scratch->exec($sql);
}

$required=['ayoo_wallet_accounts','ayoo_phase1_financial_settings','ayoo_phase2_order_financials','ayoo_phase3_order_financials','ayoo_phase4_pickup_state','ayoo_phase5_cod_obligations','ayoo_phase6_settlements','ayoo_phase6_events','ayoo_phase6_ledger_lines','api_rate_limits','operational_events'];
$missing=[];
foreach ($required as $table) {
    $check=$scratch->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $check->execute([$table]);
    if ((int)$check->fetchColumn()!==1) $missing[]=$table;
}
echo json_encode(['scratch_database'=>$scratchName,'production_schema_tables_cloned'=>count($tables),'required_tables_missing'=>$missing,'result'=>$missing?'FAILED':'STRUCTURE_REHEARSAL_PASSED'],JSON_PRETTY_PRINT),"\n";
