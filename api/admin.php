<?php
/**
 * Bhawani Panels — Lightweight Hostinger Admin API
 * Works on any Hostinger Shared / Business hosting plan (zero database required).
 *
 * IMPORTANT BEFORE GOING LIVE:
 * Change $ADMIN_PASSWORD and $TOKEN_SECRET below to your own private values!
 */

$ADMIN_PASSWORD = getenv('BHAWANI_ADMIN_PASS') ?: 'bhawani2026';
$TOKEN_SECRET   = getenv('BHAWANI_TOKEN_SECRET') ?: 'change-this-random-secret-key-bhawani-panels';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$rootDir    = dirname(__DIR__); // public_html/
$dataDir    = $rootDir . DIRECTORY_SEPARATOR . 'data';
$uploadsDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads';

if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}
if (!is_dir($uploadsDir)) {
    @mkdir($uploadsDir, 0755, true);
}

$action = $_GET['action'] ?? '';

function json_response($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function make_token($secret) {
    $exp = time() + (60 * 60 * 12); // 12-hour session
    $payload = base64_encode(json_encode(['exp' => $exp]));
    $sig = hash_hmac('sha256', $payload, $secret);
    return $payload . '.' . $sig;
}

function verify_token($secret) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$authHeader && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (!preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $m)) {
        json_response(['ok' => false, 'error' => 'Unauthorized'], 401);
    }
    $parts = explode('.', $m[1], 2);
    if (count($parts) !== 2) {
        json_response(['ok' => false, 'error' => 'Invalid token'], 401);
    }
    [$payload, $sig] = $parts;
    $expected = hash_hmac('sha256', $payload, $secret);
    if (!hash_equals($expected, $sig)) {
        json_response(['ok' => false, 'error' => 'Invalid token signature'], 401);
    }
    $decoded = json_decode(base64_decode($payload), true);
    if (!$decoded || ($decoded['exp'] ?? 0) < time()) {
        json_response(['ok' => false, 'error' => 'Session expired. Please log in again.'], 401);
    }
}

function read_json_body() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
        json_response(['ok' => false, 'error' => 'Invalid JSON payload'], 400);
    }
    return $data;
}

if ($action === 'ping') {
    json_response(['ok' => true, 'mode' => 'hostinger-php']);
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = read_json_body();
    $pass = (string)($body['password'] ?? '');
    if (!hash_equals($ADMIN_PASSWORD, $pass)) {
        json_response(['ok' => false, 'error' => 'Incorrect admin password'], 401);
    }
    json_response(['ok' => true, 'token' => make_token($TOKEN_SECRET)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

// All actions below require valid owner token
verify_token($TOKEN_SECRET);

if ($action === 'upload') {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'error' => 'No image file uploaded'], 400);
    }

    $file = $_FILES['file'];
    if ($file['size'] > 6 * 1024 * 1024) {
        json_response(['ok' => false, 'error' => 'Image must be under 6 MB'], 400);
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'svg'];
    if (!in_array($ext, $allowedExts, true)) {
        json_response(['ok' => false, 'error' => 'Only JPG, PNG, WebP, or SVG images allowed'], 400);
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) finfo_close($finfo);

    $allowedMimes = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/svg+xml',
        'text/plain',
        'text/xml',
    ];
    if ($mime && !in_array($mime, $allowedMimes, true)) {
        json_response(['ok' => false, 'error' => 'Unsupported file type: ' . $mime], 400);
    }

    $base = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($file['name'], PATHINFO_FILENAME));
    $base = trim($base, '-') ?: 'panel';
    $filename = time() . '-' . substr($base, 0, 40) . '.' . $ext;
    $dest = $uploadsDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        json_response(['ok' => false, 'error' => 'Failed to save uploaded file'], 500);
    }

    json_response(['ok' => true, 'url' => '/uploads/' . $filename]);
}

function collect_upload_refs($filePath, $fields) {
    $refs = [];
    if (!is_file($filePath)) return $refs;
    $raw = @file_get_contents($filePath);
    $list = json_decode($raw ?: '[]', true);
    if (!is_array($list)) return $refs;
    foreach ($list as $item) {
        if (!is_array($item)) continue;
        foreach ($fields as $f) {
            $val = $item[$f] ?? '';
            if (is_string($val) && strpos($val, '/uploads/') === 0) {
                $refs[basename($val)] = true;
            }
        }
    }
    return $refs;
}

function cleanup_unused_uploads($dataDir, $uploadsDir) {
    $referencedUploads = array_merge(
        collect_upload_refs($dataDir . DIRECTORY_SEPARATOR . 'products.json', ['textureImage', 'roomImage']),
        collect_upload_refs($dataDir . DIRECTORY_SEPARATOR . 'blogs.json', ['coverImage'])
    );
    $deletedFiles = [];
    $files = @scandir($uploadsDir);
    if (is_array($files)) {
        foreach ($files as $f) {
            if ($f === '.' || $f === '..' || $f === '.htaccess') continue;
            if (!isset($referencedUploads[$f])) {
                $target = $uploadsDir . DIRECTORY_SEPARATOR . $f;
                if (is_file($target) && @unlink($target)) {
                    $deletedFiles[] = $f;
                }
            }
        }
    }
    return $deletedFiles;
}

if ($action === 'save_products') {
    $products = read_json_body();
    if (!is_array($products)) {
        json_response(['ok' => false, 'error' => 'Expected product array'], 400);
    }

    // Strip any accidental price fields if injected
    $sanitized = [];
    foreach ($products as $p) {
        if (!is_array($p)) continue;
        unset($p['price'], $p['mrp'], $p['rate']);
        $sanitized[] = $p;
    }

    $productsFile = $dataDir . DIRECTORY_SEPARATOR . 'products.json';
    $encoded = json_encode($sanitized, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (file_put_contents($productsFile, $encoded, LOCK_EX) === false) {
        json_response(['ok' => false, 'error' => 'Could not write products.json'], 500);
    }

    $deletedFiles = cleanup_unused_uploads($dataDir, $uploadsDir);
    json_response(['ok' => true, 'count' => count($sanitized), 'cleanedUploads' => $deletedFiles]);
}

if ($action === 'save_blogs') {
    $blogs = read_json_body();
    if (!is_array($blogs)) {
        json_response(['ok' => false, 'error' => 'Expected blogs array'], 400);
    }

    $blogsFile = $dataDir . DIRECTORY_SEPARATOR . 'blogs.json';
    $encoded = json_encode(array_values($blogs), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (file_put_contents($blogsFile, $encoded, LOCK_EX) === false) {
        json_response(['ok' => false, 'error' => 'Could not write blogs.json'], 500);
    }

    $deletedFiles = cleanup_unused_uploads($dataDir, $uploadsDir);
    json_response(['ok' => true, 'count' => count($blogs), 'cleanedUploads' => $deletedFiles]);
}

if ($action === 'save_config') {
    $cfg = read_json_body();
    if (!is_array($cfg)) {
        json_response(['ok' => false, 'error' => 'Expected site config object'], 400);
    }
    $configFile = $dataDir . DIRECTORY_SEPARATOR . 'site-config.json';
    $encoded = json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (file_put_contents($configFile, $encoded, LOCK_EX) === false) {
        json_response(['ok' => false, 'error' => 'Could not write site-config.json'], 500);
    }
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Unknown action'], 400);
