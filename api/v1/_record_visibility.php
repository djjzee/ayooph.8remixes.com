<?php
declare(strict_types=1);
/** Shared read-only record visibility; safe for domain/CLI callers. */
function ayooTrashTableReady(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $ready = (bool)$pdo->query("SHOW TABLES LIKE 'deleted_data'")->fetchColumn();
    } catch (Throwable $e) {
        $ready = false;
    }
    return $ready;
}

function ayooTrashPredicate(PDO $pdo, string $type, string $alias): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias))
        throw new RuntimeException('Invalid SQL alias.');
    $safeType = str_replace("'", '', $type);
    $visible=ayooTrashTableReady($pdo)
        ?"NOT EXISTS (SELECT 1 FROM deleted_data ayoo_dd WHERE ayoo_dd.entity_type='{$safeType}' AND ayoo_dd.entity_id={$alias}.id)"
        :'1=1';
    // A shared TEST+LIVE schema uses financial_livemode on every transaction.
    // This always applies, even when deleted_data has not been installed.
    if(in_array($safeType,['order','pabili','pharmacy'],true)){
        require_once __DIR__.'/_financial_mode.php';
        return '('.$alias.'.financial_livemode='.ayooFinancialLivemode().' AND '.$visible.')';
    }
    return $visible;
}

function ayooRecordIsDeleted(PDO $pdo, string $type, int $id): bool
{
    if (!ayooTrashTableReady($pdo)) return false;
    $stmt=$pdo->prepare('SELECT 1 FROM deleted_data WHERE entity_type=? AND entity_id=? LIMIT 1');
    $stmt->execute([$type,$id]);
    return (bool)$stmt->fetchColumn();
}

