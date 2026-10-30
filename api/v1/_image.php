<?php
declare(strict_types=1);

/**
 * AYOO image optimizer.
 * Every image saved through this helper is stored as .webp only.
 * Accepts JPG/JPEG, PNG and WebP from browser and mobile uploads.
 * Converts with Imagick or GD; already encoded WebP can be stored directly
 * on hosts without either image library.
 */

function ayooImageBytesFromBase64(?string $encoded, int $maxBytes, string $label = 'Image'): ?string
{
    if ($encoded === null || trim($encoded) === '') return null;
    $encoded = trim($encoded);
    if (str_contains($encoded, ',')) {
        [, $encoded] = array_pad(explode(',', $encoded, 2), 2, '');
    }
    $binary = base64_decode($encoded, true);
    if ($binary === false || $binary === '') {
        ayooJson(['success' => false, 'message' => $label . ' data is invalid.'], 422);
    }
    if (strlen($binary) > $maxBytes) {
        ayooJson(['success' => false, 'message' => $label . ' is too large.'], 422);
    }
    return $binary;
}

function ayooUploadedImageBytes(array $file, int $maxBytes, string $label = 'Image'): string
{
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $message = match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $label . ' is larger than the server upload limit.',
            UPLOAD_ERR_PARTIAL => $label . ' upload was interrupted.',
            UPLOAD_ERR_NO_FILE => 'Choose an image first.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload folder is unavailable.',
            UPLOAD_ERR_CANT_WRITE => 'Server could not write the uploaded image.',
            UPLOAD_ERR_EXTENSION => 'Server blocked the uploaded image.',
            default => $label . ' upload failed.',
        };
        ayooJson(['success' => false, 'message' => $message], 422);
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 1 || $size > $maxBytes) {
        ayooJson(['success' => false, 'message' => $label . ' is too large.'], 422);
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        ayooJson(['success' => false, 'message' => 'Invalid uploaded image.'], 422);
    }
    $binary = @file_get_contents($tmp);
    if ($binary === false || $binary === '') {
        ayooJson(['success' => false, 'message' => 'Unable to read uploaded image.'], 500);
    }
    return $binary;
}

function ayooImageInfo(string $binary, string $label = 'Image'): array
{
    $info = @getimagesizefromstring($binary);
    if (!is_array($info) || (int)($info[0] ?? 0) < 1 || (int)($info[1] ?? 0) < 1) {
        ayooJson(['success' => false, 'message' => $label . ' is not a supported image.'], 422);
    }
    if (!in_array(strtolower((string)($info['mime'] ?? '')), ['image/jpeg', 'image/png', 'image/webp'], true)) {
        ayooJson(['success' => false, 'message' => $label . ' must be JPG, JPEG, PNG or WebP.'], 422);
    }
    return [
        'width' => (int)$info[0],
        'height' => (int)$info[1],
        'mime' => strtolower((string)($info['mime'] ?? '')),
    ];
}

function ayooWebpBytes(string $binary, int $maxSide = 1600, int $quality = 80, string $label = 'Image'): string
{
    $info = ayooImageInfo($binary, $label);
    $mime = $info['mime'];
    $width = $info['width'];
    $height = $info['height'];
    $quality = max(45, min(92, $quality));
    $maxSide = max(256, min(3000, $maxSide));

    // New apps send an already optimized WebP. If the host does not provide
    // an image library, keep those WebP bytes directly (still WebP-only).
    if ($mime === 'image/webp' && !class_exists('Imagick') && !function_exists('imagewebp')) {
        return $binary;
    }

    if (class_exists('Imagick')) {
        try {
            $image = new Imagick();
            $image->readImageBlob($binary);
            if (method_exists($image, 'setIteratorIndex')) @ $image->setIteratorIndex(0);
            if (method_exists($image, 'autoOrientImage')) @ $image->autoOrientImage();
            $iw = (int)$image->getImageWidth();
            $ih = (int)$image->getImageHeight();
            if ($iw > $maxSide || $ih > $maxSide) {
                $ratio = min($maxSide / max(1, $iw), $maxSide / max(1, $ih));
                $nw = max(1, (int)round($iw * $ratio));
                $nh = max(1, (int)round($ih * $ratio));
                $image->thumbnailImage($nw, $nh, true, true);
            }
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:method', '6');
            if (method_exists($image, 'stripImage')) $image->stripImage();
            $out = $image->getImageBlob();
            $image->clear();
            $image->destroy();
            if (is_string($out) && $out !== '') return $out;
        } catch (Throwable $e) {
            // Try GD below.
        }
    }

    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $src = @imagecreatefromstring($binary);
        if ($src !== false) {
            $sw = imagesx($src); $sh = imagesy($src);
            $ratio = min(1.0, $maxSide / max(1, $sw), $maxSide / max(1, $sh));
            $dw = max(1, (int)round($sw * $ratio));
            $dh = max(1, (int)round($sh * $ratio));
            $dst = imagecreatetruecolor($dw, $dh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $dw, $dh, $transparent);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
            ob_start();
            $ok = @imagewebp($dst, null, $quality);
            $out = ob_get_clean();
            imagedestroy($dst); imagedestroy($src);
            if ($ok && is_string($out) && $out !== '') return $out;
        }
    }

    ayooJson([
        'success' => false,
        'message' => $label . ' could not be converted to WebP on this server. Please enable PHP GD/WebP or Imagick.'
    ], 500);
}

function ayooFrameWebpBytes(
    string $binary,
    int $width,
    int $height,
    int $quality = 80,
    string $label = 'Image'
): string {
    $info = ayooImageInfo($binary, $label);
    $width = max(256, min(3000, $width));
    $height = max(128, min(3000, $height));
    $quality = max(55, min(92, $quality));

    if (class_exists('Imagick')) {
        try {
            $image = new Imagick();
            $image->readImageBlob($binary);
            if (method_exists($image, 'setIteratorIndex')) @$image->setIteratorIndex(0);
            if (method_exists($image, 'autoOrientImage')) @$image->autoOrientImage();
            $image->cropThumbnailImage($width, $height);
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:method', '6');
            if (method_exists($image, 'stripImage')) $image->stripImage();
            $out = $image->getImageBlob();
            $image->clear();
            $image->destroy();
            if (is_string($out) && $out !== '') return $out;
        } catch (Throwable $e) {
            // Try GD below.
        }
    }

    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $src = @imagecreatefromstring($binary);
        if ($src !== false) {
            $sw = imagesx($src); $sh = imagesy($src);
            $ratio = $width / $height;
            $cropWidth = min($sw, $sh * $ratio);
            $cropHeight = $cropWidth / $ratio;
            $dst = imagecreatetruecolor($width, $height);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $width, $height, $transparent);
            imagecopyresampled($dst, $src, 0, 0, (int)(($sw - $cropWidth) / 2), (int)(($sh - $cropHeight) / 2), $width, $height, (int)$cropWidth, (int)$cropHeight);
            ob_start();
            $ok = @imagewebp($dst, null, $quality);
            $out = ob_get_clean();
            imagedestroy($dst); imagedestroy($src);
            if ($ok && is_string($out) && $out !== '') return $out;
        }
    }

    if (($info['mime'] ?? '') === 'image/webp') {
        $size = @getimagesizefromstring($binary);
        if ($size && (int)$size[0] === $width && (int)$size[1] === $height) return $binary;
    }
    ayooJson(['success' => false, 'message' => $label . ' could not be cropped and converted to WebP on this server.'], 500);
}

function ayooEnsureImageDirectory(string $dir): void
{
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        ayooJson(['success' => false, 'message' => 'Unable to create image storage folder.'], 500);
    }
    if (!is_writable($dir)) {
        ayooJson(['success' => false, 'message' => 'Image storage folder is not writable.'], 500);
    }
}

function ayooSaveWebpImage(
    string $binary,
    string $dir,
    string $prefix,
    int $maxSide = 1600,
    int $quality = 80,
    string $label = 'Image'
): string {
    ayooEnsureImageDirectory($dir);
    $webp = ayooWebpBytes($binary, $maxSide, $quality, $label);
    try { $suffix = bin2hex(random_bytes(5)); }
    catch (Throwable $e) { $suffix = str_replace('.', '', uniqid('', true)); }
    $safePrefix = preg_replace('/[^A-Za-z0-9_-]+/', '_', $prefix) ?: 'image';
    $name = $safePrefix . '_' . date('Ymd_His') . '_' . $suffix . '.webp';
    $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
    if (@file_put_contents($path, $webp, LOCK_EX) === false || !is_file($path)) {
        ayooJson(['success' => false, 'message' => 'Unable to save optimized WebP image.'], 500);
    }
    @chmod($path, 0644);
    return $name;
}


function ayooSquareWebpBytes(string $binary, int $side = 720, int $quality = 82, string $label = 'Image'): string
{
    $info = ayooImageInfo($binary, $label);
    $side = max(256, min(1600, $side));
    $quality = max(55, min(92, $quality));

    if (class_exists('Imagick')) {
        try {
            $image = new Imagick();
            $image->readImageBlob($binary);
            if (method_exists($image, 'setIteratorIndex')) @ $image->setIteratorIndex(0);
            if (method_exists($image, 'autoOrientImage')) @ $image->autoOrientImage();
            $image->cropThumbnailImage($side, $side);
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:method', '6');
            if (method_exists($image, 'stripImage')) $image->stripImage();
            $out = $image->getImageBlob();
            $image->clear();
            $image->destroy();
            if (is_string($out) && $out !== '') return $out;
        } catch (Throwable $e) {
            // Try GD below.
        }
    }

    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $src = @imagecreatefromstring($binary);
        if ($src !== false) {
            $sw = imagesx($src); $sh = imagesy($src);
            $crop = min($sw, $sh);
            $sx = max(0, (int)floor(($sw - $crop) / 2));
            $sy = max(0, (int)floor(($sh - $crop) / 2));
            $dst = imagecreatetruecolor($side, $side);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $side, $side, $transparent);
            imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $side, $side, $crop, $crop);
            ob_start();
            $ok = @imagewebp($dst, null, $quality);
            $out = ob_get_clean();
            imagedestroy($dst); imagedestroy($src);
            if ($ok && is_string($out) && $out !== '') return $out;
        }
    }

    // New mobile builds already send a square WebP thumbnail. Shared hosts that
    // have no GD/Imagick can still store those bytes safely.
    if (($info['mime'] ?? '') === 'image/webp') return $binary;

    ayooJson([
        'success' => false,
        'message' => $label . ' could not be converted to a square WebP thumbnail on this server.'
    ], 500);
}

function ayooSaveSquareWebpImage(
    string $binary,
    string $dir,
    string $prefix,
    int $side = 720,
    int $quality = 82,
    string $label = 'Image'
): string {
    ayooEnsureImageDirectory($dir);
    $webp = ayooSquareWebpBytes($binary, $side, $quality, $label);
    try { $suffix = bin2hex(random_bytes(5)); }
    catch (Throwable $e) { $suffix = str_replace('.', '', uniqid('', true)); }
    $safePrefix = preg_replace('/[^A-Za-z0-9_-]+/', '_', $prefix) ?: 'image';
    $name = $safePrefix . '_' . date('Ymd_His') . '_' . $suffix . '.webp';
    $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
    if (@file_put_contents($path, $webp, LOCK_EX) === false || !is_file($path)) {
        ayooJson(['success' => false, 'message' => 'Unable to save optimized WebP thumbnail.'], 500);
    }
    @chmod($path, 0644);
    return $name;
}
