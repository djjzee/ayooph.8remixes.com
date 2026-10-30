<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/environment.php';
$base = require dirname(__DIR__) . '/config/config.php';

if (ayooEnvironmentMode() !== 'test') {
    throw new RuntimeException('Refusing schema comparison unless the local runtime remains in TEST mode.');
}

$local = ayooEnvironmentPdo($base['db']);
$live = ayooEnvironmentPdo(ayooEnvironmentDatabaseConfig('live', $base['db']));

function schemaMap(PDO $pdo): array
{
    $normalize = static fn(array $rows): array => array_map(static fn(array $row): array => array_change_key_case($row, CASE_LOWER), $rows);
    $tables = $normalize($pdo->query("SELECT table_name,engine,table_collation FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name")->fetchAll());
    $columns = $normalize($pdo->query("SELECT table_name,column_name,column_type,is_nullable,column_default,extra FROM information_schema.columns WHERE table_schema=DATABASE() ORDER BY table_name,ordinal_position")->fetchAll());
    $indexes = $normalize($pdo->query("SELECT table_name,index_name,non_unique,seq_in_index,column_name FROM information_schema.statistics WHERE table_schema=DATABASE() ORDER BY table_name,index_name,seq_in_index")->fetchAll());
    return ['tables'=>$tables,'columns'=>$columns,'indexes'=>$indexes];
}

function keyed(array $rows, callable $key): array
{
    $out=[];
    foreach ($rows as $row) $out[$key($row)]=$row;
    return $out;
}

$localMap=schemaMap($local);
$liveMap=schemaMap($live);
$localTables=keyed($localMap['tables'],fn($r)=>$r['table_name']);
$liveTables=keyed($liveMap['tables'],fn($r)=>$r['table_name']);
$localColumns=keyed($localMap['columns'],fn($r)=>$r['table_name'].'.'.$r['column_name']);
$liveColumns=keyed($liveMap['columns'],fn($r)=>$r['table_name'].'.'.$r['column_name']);
$localIndexes=keyed($localMap['indexes'],fn($r)=>$r['table_name'].'.'.$r['index_name'].'.'.$r['seq_in_index']);
$liveIndexes=keyed($liveMap['indexes'],fn($r)=>$r['table_name'].'.'.$r['index_name'].'.'.$r['seq_in_index']);

$changedColumns=[];
foreach (array_intersect_key($localColumns,$liveColumns) as $key=>$row) {
    if ($row !== $liveColumns[$key]) $changedColumns[$key]=['local'=>$row,'live'=>$liveColumns[$key]];
}
$changedIndexes=[];
foreach (array_intersect_key($localIndexes,$liveIndexes) as $key=>$row) {
    if ($row !== $liveIndexes[$key]) $changedIndexes[$key]=['local'=>$row,'live'=>$liveIndexes[$key]];
}

echo json_encode([
    'local_table_count'=>count($localTables),
    'live_table_count'=>count($liveTables),
    'local_only_tables'=>array_values(array_keys(array_diff_key($localTables,$liveTables))),
    'live_only_tables'=>array_values(array_keys(array_diff_key($liveTables,$localTables))),
    'local_only_columns'=>array_values(array_keys(array_diff_key($localColumns,$liveColumns))),
    'live_only_columns'=>array_values(array_keys(array_diff_key($liveColumns,$localColumns))),
    'changed_columns'=>$changedColumns,
    'local_only_indexes'=>array_values(array_keys(array_diff_key($localIndexes,$liveIndexes))),
    'live_only_indexes'=>array_values(array_keys(array_diff_key($liveIndexes,$localIndexes))),
    'changed_indexes'=>$changedIndexes,
], JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
