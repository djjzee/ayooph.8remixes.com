<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/_bootstrap.php';

function ayooPaymongoSettings(?bool $livemode = null): array
{
    $all = require dirname(__DIR__, 4) . '/config/paymongo.php';
    $mode = $livemode === null ? (string)$all['mode'] : ($livemode ? 'live' : 'test');
    $cfg = $all[$mode] ?? [];
    return [
        'mode' => $mode,
        'livemode' => $mode === 'live',
        'public_key' => trim((string)($cfg['public_key'] ?? '')),
        'secret_key' => trim((string)($cfg['secret_key'] ?? '')),
        'webhook_secret' => trim((string)($cfg['webhook_secret'] ?? '')),
    ];
}

/** Dedicated webhook secrets fall back to the existing shared secret. No provider calls. */
function ayooPaymongoWebhookSettings(string $channel,?bool $livemode=null):array {
    if(!in_array($channel,['checkout','wallet','outgoing'],true))throw new InvalidArgumentException('Unknown webhook channel.');
    $cfg=ayooPaymongoSettings($livemode);$specific=ayooEnv('PAYMONGO_'.strtoupper($cfg['mode']).'_'.strtoupper($channel).'_WEBHOOK_SECRET');
    if($specific!=='')$cfg['webhook_secret']=$specific;return $cfg;
}

function ayooPaymongoAssertConfigured(array $cfg): void
{
    $expectedPublic = $cfg['livemode'] ? 'pk_live_' : 'pk_test_';
    $expectedSecret = $cfg['livemode'] ? 'sk_live_' : 'sk_test_';
    if (!str_starts_with((string)$cfg['public_key'], $expectedPublic) || !str_starts_with((string)$cfg['secret_key'], $expectedSecret)) {
        throw new RuntimeException('payment provider API keys are not configured for '.strtoupper((string)$cfg['mode']).' mode.');
    }
}

function ayooPaymongoApi(string $method, string $path, ?array $body = null, ?array $cfg = null, ?string $idempotencyKey = null): array
{
    $cfg = $cfg ?? ayooPaymongoSettings();
    ayooPaymongoAssertConfigured($cfg);
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL extension is required for payment provider.');

    $url = 'https://api.paymongo.com' . $path;
    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Basic ' . base64_encode((string)$cfg['secret_key'] . ':'),
    ];
    if ($idempotencyKey !== null && $idempotencyKey !== '') $headers[] = 'Idempotency-Key: ' . substr($idempotencyKey, 0, 255);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_TIMEOUT => 30,
    ]);
    // WAMP CLI may not load curl.cainfo; keep certificate verification enabled.
    $caBundle = ayooEnv('PAYMONGO_CA_BUNDLE');
    if ($caBundle === '' && PHP_OS_FAMILY === 'Windows') {
        $candidate = dirname(PHP_BINARY) . '/extras/ssl/cacert.pem';
        if (is_file($candidate)) $caBundle = $candidate;
        if ($caBundle === '') {
            $candidate = dirname(rtrim((string)ini_get('extension_dir'), '/\\')) . '/extras/ssl/cacert.pem';
            if (is_file($candidate)) $caBundle = $candidate;
        }
    }
    if ($caBundle !== '' && is_file($caBundle)) curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    // WAMP CLI may not load curl.cainfo; retain TLS certificate verification.
    $caBundle = ayooEnv('PAYMONGO_CA_BUNDLE');
    if ($caBundle === '' && PHP_OS_FAMILY === 'Windows') {
        $candidate = dirname(PHP_BINARY) . '/extras/ssl/cacert.pem';
        if (is_file($candidate)) $caBundle = $candidate;
    }
    if ($caBundle !== '' && is_file($caBundle)) curl_setopt($ch, CURLOPT_CAINFO, $caBundle);

    $raw = curl_exec($ch);
    $curlError = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($raw === false || $raw === '') throw new RuntimeException($curlError !== '' ? 'payment provider connection failed: '.$curlError : 'payment provider returned an empty response.');
    $json = json_decode($raw, true);
    if (!is_array($json)) throw new RuntimeException('payment provider returned an unreadable response.');
    if ($status < 200 || $status >= 300) {
        $message = 'payment provider request failed.';
        $errors = $json['errors'] ?? null;
        if (is_array($errors) && isset($errors[0]) && is_array($errors[0])) {
            $detail = trim((string)($errors[0]['detail'] ?? $errors[0]['code'] ?? ''));
            if ($detail !== '') $message = $detail;
        }
        throw new RuntimeException($message, $status);
    }
    return $json;
}

function ayooPaymongoMethod(string $method): array
{
    return match ($method) {
        'card' => ['intent_type'=>'card','pm_type'=>'card','label'=>'Visa / Mastercard','bank_code'=>null],
        'gcash' => ['intent_type'=>'gcash','pm_type'=>'gcash','label'=>'GCash','bank_code'=>null],
        'maya' => ['intent_type'=>'paymaya','pm_type'=>'paymaya','label'=>'Maya','bank_code'=>null],
        'shopeepay' => ['intent_type'=>'shopeepay','pm_type'=>'shopeepay','label'=>'ShopeePay','bank_code'=>null],
        'qrph' => ['intent_type'=>'qrph','pm_type'=>'qrph','label'=>'QR Ph','bank_code'=>null],
        'bpi' => ['intent_type'=>'dob','pm_type'=>'dob','label'=>'BPI Online','bank_code'=>'bpi'],
        'ubp' => ['intent_type'=>'dob','pm_type'=>'dob','label'=>'UnionBank Online','bank_code'=>'ubp'],
        default => throw new RuntimeException('Unsupported payment provider payment method.'),
    };
}

function ayooPaymongoAppUrl(): string
{
    $app = require dirname(__DIR__, 4) . '/config/config.php';
    $url = rtrim((string)($app['app_url'] ?? ''), '/');
    if ($url !== '') return $url;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https://' : 'http://') . $host;
}

function ayooPaymongoVerifySignature(string $raw, string $header, array $cfg): bool
{
    if ($raw === '' || $header === '' || $cfg['webhook_secret'] === '') return false;
    $parts = [];
    foreach (explode(',', $header) as $piece) {
        $pair = explode('=', trim($piece), 2);
        if (count($pair) === 2) $parts[trim($pair[0])] = trim($pair[1]);
    }
    $timestamp = (string)($parts['t'] ?? '');
    $provided = (string)($parts[$cfg['livemode'] ? 'li' : 'te'] ?? '');
    if ($timestamp === '' || $provided === '') return false;
    if (!ctype_digit($timestamp) || strlen($timestamp) > 12 || abs(time() - (int)$timestamp) > 600) return false;
    $expected = hash_hmac('sha256', $timestamp . '.' . $raw, (string)$cfg['webhook_secret']);
    return hash_equals($expected, $provided);
}
