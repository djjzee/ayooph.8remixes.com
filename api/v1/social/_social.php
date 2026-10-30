<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/_bootstrap.php';

function ayooSocialOptionalUser(PDO $pdo): ?array
{
    $raw = ayooBearerToken();
    if ($raw === null || $raw === '') return null;
    $hash = hash('sha256', $raw);
    $stmt = $pdo->prepare("SELECT u.id,u.role,u.name,u.email,u.phone,u.status FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.expires_at>NOW() AND u.status='active' LIMIT 1");
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function ayooSocialActor(PDO $pdo): array
{
    $user = ayooAuthUser($pdo);
    if (!in_array((string)($user['role'] ?? ''), ['customer','vendor'], true)) ayooJson(['success'=>false,'message'=>'Customer or vendor account required.'],403);
    return $user;
}

// Backward-compatible name used by existing social endpoints. Vendors are now
// valid social actors too, so they can use For You / Following like customers.
function ayooSocialCustomer(PDO $pdo): array { return ayooSocialActor($pdo); }


function ayooSocialPostPayload(array $row): array
{
    return [
        'id'=>(int)$row['id'],
        'vendor_id'=>(int)$row['vendor_id'],
        'vendor_name'=>(string)$row['vendor_name'],
        'vendor_emoji'=>(string)($row['vendor_emoji'] ?? '🛍️'),
        'vendor_profile_photo'=>!empty($row['vendor_profile_photo']) ? ('/'.ltrim((string)$row['vendor_profile_photo'],'/')) : null,
        'product_id'=>$row['product_id'] !== null ? (int)$row['product_id'] : null,
        'product_name'=>$row['product_name'] !== null ? (string)$row['product_name'] : null,
        'media_type'=>(string)$row['media_type'],
        'media_mime'=>(string)$row['media_mime'],
        'caption'=>$row['caption'] !== null ? (string)$row['caption'] : '',
        'likes'=>(int)$row['likes_count'],
        'comments'=>(int)$row['comments_count'],
        'shares'=>(int)$row['shares'],
        'views'=>(int)$row['views'],
        'liked'=>(bool)$row['liked'],
        'following'=>(bool)$row['following'],
        'created_at'=>(string)$row['created_at'],
    ];
}
