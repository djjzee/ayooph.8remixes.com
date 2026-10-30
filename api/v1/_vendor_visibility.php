<?php
/**
 * AYOO Vendor Public Visibility V1.
 * One DB state governs public storefronts, Customer Android home API, public feeds,
 * Command Center store pins, and new checkout gates.
 * Never reuse `is_open` (operational) as visibility (publishing).
 */
declare(strict_types=1);
function ayooVendorVisibilityReady(PDO $pdo): bool {
    static $ready = [];
    $db = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if (array_key_exists($db,$ready)) return $ready[$db];
    try { $st=$pdo->query("SHOW COLUMNS FROM vendors LIKE 'is_publicly_visible'");return $ready[$db]=(bool)$st->fetch(); }
    catch (Throwable $e) { return $ready[$db]=false; }
}
function ayooVendorFulfillmentModeReady(PDO $pdo): bool {
    static $ready = [];
    $db = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if (array_key_exists($db,$ready)) return $ready[$db];
    try { $st=$pdo->query("SHOW COLUMNS FROM vendors LIKE 'fulfillment_mode'");return $ready[$db]=(bool)$st->fetch(); }
    catch (Throwable $e) { return $ready[$db]=false; }
}
function ayooVendorOrganizerBranchesReady(PDO $pdo): bool {
    static $ready = [];
    $db = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if (array_key_exists($db,$ready)) return $ready[$db];
    try {
        $st=$pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ayoo_so_branches' LIMIT 1");
        return $ready[$db]=(bool)$st->fetchColumn();
    } catch (Throwable $e) { return $ready[$db]=false; }
}
/** Alias is deliberately restricted to prevent SQL injection in dynamic fragments. */
function ayooVendorPublicSql(PDO $pdo,string $alias='v'): string {
    if (!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new InvalidArgumentException('Invalid vendor SQL alias');
    if (!ayooVendorVisibilityReady($pdo)) return '1=1';
    // Smart Pabili branches use internal vendor rows only for orders, pricing and
    // reconciliation. Their public visibility is governed by the Pabili branch
    // catalog, schedule, coverage and availability—not the partner-vendor toggle.
    $allowed=["$alias.is_publicly_visible=1"];
    if(ayooVendorFulfillmentModeReady($pdo))$allowed[]="$alias.fulfillment_mode='smart_pabili'";
    if(ayooVendorOrganizerBranchesReady($pdo))$allowed[]="EXISTS(SELECT 1 FROM ayoo_so_branches ayoo_visibility_branch WHERE ayoo_visibility_branch.vendor_id=$alias.id AND ayoo_visibility_branch.model='smart_pabili' AND ayoo_visibility_branch.status='active')";
    return '('.implode(' OR ',$allowed).')';
}
function ayooVendorPubliclyVisible(PDO $pdo,int $vendorId):bool {
    if ($vendorId<1) return false;
    if (!ayooVendorVisibilityReady($pdo))return true; // rollout compatibility until migration
    $modeSelect=ayooVendorFulfillmentModeReady($pdo)?',fulfillment_mode':'';
    $st=$pdo->prepare('SELECT is_publicly_visible'.$modeSelect.' FROM vendors WHERE id=? LIMIT 1');
    $st->execute([$vendorId]);
    $row=$st->fetch(PDO::FETCH_ASSOC);
    if(!$row)return false;
    if(($row['fulfillment_mode']??'')==='smart_pabili')return true;
    if(ayooVendorOrganizerBranchesReady($pdo)){
        $branch=$pdo->prepare("SELECT 1 FROM ayoo_so_branches WHERE vendor_id=? AND model='smart_pabili' AND status='active' LIMIT 1");
        $branch->execute([$vendorId]);
        if($branch->fetchColumn())return true;
    }
    return (int)$row['is_publicly_visible']===1;
}
function ayooRequirePublicVendor(PDO $pdo,int $vendorId):void {
    if(!ayooVendorPubliclyVisible($pdo,$vendorId))
       throw new RuntimeException('This store is temporarily hidden on AYOO. Please choose another store.');
}
