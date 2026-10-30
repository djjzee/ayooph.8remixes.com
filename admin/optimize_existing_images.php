<?php
declare(strict_types=1);

require_once __DIR__ . '/_admin.php';
require_once dirname(__DIR__) . '/api/v1/_image.php';

$admin = requireAdminPermission('homecontent.manage');
$root = dirname(__DIR__);
$result = null;
$error = null;

function optimizerTargets(string $root): array
{
    $targets = [];
    $groups = [
        ['dir' => $root . '/uploads/vendor_branding', 'pattern' => '/_banner_.*\.webp$/i', 'mode' => 'crop', 'width' => 1080, 'height' => 360, 'label' => 'Store banner'],
        ['dir' => $root . '/uploads/vendor_branding', 'pattern' => '/_poster_.*\.webp$/i', 'mode' => 'crop', 'width' => 960, 'height' => 540, 'label' => 'Store poster'],
        ['dir' => $root . '/uploads/vendor_branding', 'pattern' => '/_logo_.*\.webp$/i', 'mode' => 'square', 'width' => 512, 'height' => 512, 'label' => 'Store logo'],
        ['dir' => $root . '/uploads/vendor-products', 'pattern' => '/\.webp$/i', 'mode' => 'square', 'width' => 720, 'height' => 720, 'label' => 'Product image'],
        ['dir' => $root . '/uploads/home-slider', 'pattern' => '/\.webp$/i', 'mode' => 'crop', 'width' => 1080, 'height' => 360, 'label' => 'Home slider'],
        ['dir' => $root . '/uploads/home', 'pattern' => '/banner.*\.webp$/i', 'mode' => 'crop', 'width' => 1080, 'height' => 360, 'label' => 'Home banner'],
        ['dir' => $root . '/uploads/home', 'pattern' => '/icon.*\.webp$/i', 'mode' => 'square', 'width' => 256, 'height' => 256, 'label' => 'Home icon'],
        ['dir' => $root . '/uploads/profiles', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 720, 'label' => 'Profile photo'],
        ['dir' => $root . '/uploads/social', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 1080, 'label' => 'Social image'],
        ['dir' => $root . '/uploads/order-messages', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 1080, 'label' => 'Order message', 'recursive' => true],
        ['dir' => $root . '/uploads/pabili', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 1800, 'label' => 'Pabili image'],
        ['dir' => $root . '/uploads/private_customer_ids', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 1800, 'label' => 'Customer verification'],
        ['dir' => $root . '/uploads/private_rider_verification', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 1800, 'label' => 'Rider verification'],
        ['dir' => $root . '/storage/private/pharmacy', 'pattern' => '/\.webp$/i', 'mode' => 'fit', 'max_side' => 2200, 'label' => 'Prescription'],
    ];
    foreach ($groups as $group) {
        $dir = $group['dir'];
        if (!is_dir($dir)) continue;
        if (!empty($group['recursive'])) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            $paths = [];
            foreach ($iterator as $file) if ($file->isFile()) $paths[] = $file->getPathname();
        } else {
            $paths = glob($dir . '/*.webp') ?: [];
        }
        foreach ($paths as $path) {
            if (!preg_match($group['pattern'], basename($path))) continue;
            $size = @getimagesize($path);
            if (!$size) continue;
            $mode = $group['mode'];
            $width = (int)($group['width'] ?? 0);
            $height = (int)($group['height'] ?? 0);
            $maxSide = (int)($group['max_side'] ?? max($width, $height));
            $needsOptimization = $mode === 'fit'
                ? max((int)$size[0], (int)$size[1]) > $maxSide
                : ((int)$size[0] !== $width || (int)$size[1] !== $height);
            $targets[] = [
                'path' => $path,
                'relative' => ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/'),
                'mode' => $mode,
                'label' => $group['label'],
                'width' => $width,
                'height' => $height,
                'max_side' => $maxSide,
                'current_width' => (int)$size[0],
                'current_height' => (int)$size[1],
                'bytes' => (int)(filesize($path) ?: 0),
                'pending' => $needsOptimization,
            ];
        }
    }
    return $targets;
}

$targets = optimizerTargets($root);
$pending = array_values(array_filter($targets, fn(array $item): bool => $item['pending']));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verifyCsrf();
    @set_time_limit(240);
    $stamp = date('Ymd_His');
    $backupRoot = $root . '/storage/image-backups/online-mobile-' . $stamp;
    $optimized = 0;
    $before = 0;
    $after = 0;
    try {
        foreach ($pending as $item) {
            $binary = @file_get_contents($item['path']);
            if (!is_string($binary) || $binary === '') throw new RuntimeException('Could not read ' . $item['relative']);
            $output = match ($item['mode']) {
                'square' => ayooSquareWebpBytes($binary, $item['width'], 80, $item['label']),
                'fit' => ayooWebpBytes($binary, $item['max_side'], 80, $item['label']),
                default => ayooFrameWebpBytes($binary, $item['width'], $item['height'], 80, $item['label']),
            };
            $backup = $backupRoot . '/' . $item['relative'];
            if (!is_dir(dirname($backup)) && !@mkdir(dirname($backup), 0775, true) && !is_dir(dirname($backup))) {
                throw new RuntimeException('Could not create the image backup folder.');
            }
            if (!@copy($item['path'], $backup)) throw new RuntimeException('Could not back up ' . $item['relative']);
            $temp = $item['path'] . '.optimize.tmp';
            if (@file_put_contents($temp, $output, LOCK_EX) === false || !@rename($temp, $item['path'])) {
                @unlink($temp);
                throw new RuntimeException('Could not replace ' . $item['relative']);
            }
            $before += $item['bytes'];
            $after += (int)(filesize($item['path']) ?: 0);
            $optimized++;
        }
        $result = [
            'count' => $optimized,
            'before' => $before,
            'after' => $after,
            'backup' => str_replace('\\', '/', substr($backupRoot, strlen($root) + 1)),
        ];
        $targets = optimizerTargets($root);
        $pending = array_values(array_filter($targets, fn(array $item): bool => $item['pending']));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

function optimizerBytes(int $bytes): string
{
    return number_format($bytes / 1024, 1) . ' KB';
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Optimize existing images · AYOO Admin</title>
  <link rel="stylesheet" href="assets/admin.css?v=7">
  <style>
    .optimizer{max-width:900px;margin:40px auto;padding:20px}.optimizer .panel{padding:25px}.summary{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:18px 0}.summary div{padding:15px;border:1px solid #eadff0;border-radius:12px}.summary b{display:block;font-size:24px}.notice{padding:13px;border-radius:10px;margin:15px 0;background:#ecfaef;color:#176324}.notice.error{background:#fff0f0;color:#a12323}.files{max-height:360px;overflow:auto;border:1px solid #eee;border-radius:12px}.files div{display:flex;justify-content:space-between;gap:15px;padding:10px 12px;border-bottom:1px solid #eee;font-size:13px}.files div:last-child{border:0}@media(max-width:650px){.summary{grid-template-columns:1fr}.files div{display:block}}
  </style>
</head>
<body>
<main class="optimizer">
  <a href="index.php?section=homecontent">← Back to Home Content</a>
  <section class="panel" style="margin-top:16px">
    <span class="eyebrow">ONE-TIME LIVE MAINTENANCE</span>
    <h1>Optimize existing online images</h1>
    <p class="muted">This scans all AYOO WebP uploads already stored on this server: products, store branding, Home images, profiles, social posts, messages and private verification documents. It creates recoverable backups before applying the correct safe size for each image type.</p>
    <?php if ($result): ?>
      <div class="notice"><b>Finished.</b> Optimized <?= (int)$result['count'] ?> image(s): <?= htmlspecialchars(optimizerBytes((int)$result['before'])) ?> → <?= htmlspecialchars(optimizerBytes((int)$result['after'])) ?>. Backup: <?= htmlspecialchars((string)$result['backup']) ?></div>
    <?php endif; ?>
    <?php if ($error): ?><div class="notice error"><b>Stopped safely:</b> <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="summary">
      <div><small>Images found</small><b><?= count($targets) ?></b></div>
      <div><small>Need optimization</small><b><?= count($pending) ?></b></div>
      <div><small>Already optimized</small><b><?= count($targets) - count($pending) ?></b></div>
    </div>
    <?php if ($pending): ?>
      <div class="files">
        <?php foreach ($pending as $item): ?><div><span><?= htmlspecialchars($item['label'] . ' · ' . $item['relative']) ?></span><span><?= (int)$item['current_width'] ?>×<?= (int)$item['current_height'] ?> → <?= $item['mode'] === 'fit' ? 'max ' . (int)$item['max_side'] . 'px' : (int)$item['width'] . '×' . (int)$item['height'] ?></span></div><?php endforeach; ?>
      </div>
      <form method="post" style="margin-top:18px" onsubmit="return confirm('Create backups and optimize these live images now?')">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
        <button class="btn primary" type="submit">Back up and optimize <?= count($pending) ?> image(s)</button>
      </form>
    <?php else: ?>
      <div class="notice">All detected live website images are already optimized for their purpose.</div>
    <?php endif; ?>
  </section>
</main>
</body>
</html>
