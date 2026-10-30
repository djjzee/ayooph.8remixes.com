<?php
declare(strict_types=1);

// Run with a PHP CLI that has GD and WebP support enabled.
function ayooJson(array $payload, int $status = 200): never
{
    throw new RuntimeException((string)$payload['message'], $status);
}
require_once dirname(__DIR__) . '/api/v1/_image.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$source = imagecreatetruecolor(800, 400);
imagealphablending($source, false);
imagesavealpha($source, true);
imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
imagefilledrectangle($source, 200, 100, 600, 300, imagecolorallocatealpha($source, 200, 50, 20, 0));
foreach (['jpg' => 'imagejpeg', 'jpeg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp'] as $format => $encoder) {
    ob_start();
    $encoder($source);
    $input = ob_get_clean();
    $decoded = ayooImageBytesFromBase64('data:image/' . $format . ';base64,' . base64_encode($input), 1024 * 1024);
    $output = ayooWebpBytes($decoded, 400);
    $info = getimagesizefromstring($output);
    check($info['mime'] === 'image/webp' && $info[0] === 400 && $info[1] === 200, $format . ' conversion/resize failed');
    $square = getimagesizefromstring(ayooSquareWebpBytes($decoded, 256));
    check($square['mime'] === 'image/webp' && $square[0] === 256 && $square[1] === 256, $format . ' crop failed');
    if (in_array($format, ['png', 'webp'], true)) {
        $image = imagecreatefromstring($output);
        check(imagecolorsforindex($image, imagecolorat($image, 0, 0))['alpha'] === 127, 'Transparency lost');
        imagedestroy($image);
    }
}
ob_start(); imagegif($source); $gif = ob_get_clean();
foreach ([$gif, 'invalid image'] as $invalid) {
    try {
        ayooWebpBytes($invalid);
        throw new RuntimeException('Invalid format was accepted');
    } catch (RuntimeException $error) {
        check($error->getCode() === 422, 'Expected unsupported image rejection');
    }
}
$dir = sys_get_temp_dir() . '/ayoo-image-test-' . bin2hex(random_bytes(5));
try {
    $name = ayooSaveWebpImage($input, $dir, 'test');
    check(str_ends_with($name, '.webp') && getimagesize($dir . '/' . $name)['mime'] === 'image/webp', 'Saved file is not WebP');
} finally {
    if (isset($name) && is_file($dir . '/' . $name)) unlink($dir . '/' . $name);
    if (is_dir($dir)) rmdir($dir);
    imagedestroy($source);
}
echo "PASS: JPG/JPEG/PNG/WebP conversion, resizing, square crops, transparency, rejection and storage.\n";
