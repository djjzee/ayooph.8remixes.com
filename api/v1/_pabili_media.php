<?php
declare(strict_types=1);
/** Optional, additive presentation data. Never changes ordering readiness. */
function ayooPcMediaReady(PDO $pdo):bool {
    try{return (bool)$pdo->query('SELECT 1 FROM ayoo_brand_directory_versions WHERE version=8')->fetchColumn();}
    catch(PDOException $e){return false;}
}
function ayooPcMediaUrl(?string $path):?string {
    return $path && preg_match('~^uploads/[a-zA-Z0-9_/-]+\.webp$~D',$path)?'/'.$path:null;
}
