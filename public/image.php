<?php
declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = ($services['database'])();

$imageId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$imageId || $imageId < 1) {
    http_response_code(404);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT pi.image_data, pi.mime_type, pi.image_path, p.status
     FROM product_images pi
     JOIN products p ON p.id = pi.product_id
     WHERE pi.id = :id
     LIMIT 1'
);
$stmt->execute(['id' => $imageId]);
$image = $stmt->fetch();

if (!$image) {
    http_response_code(404);
    exit;
}

// Draft and archived product images are visible only to an authenticated admin.
if ($image['status'] !== 'active') {
    \App\Core\Security::startSession();
    $admin = $_SESSION['admin_user'] ?? null;
    if (!is_array($admin) || !in_array($admin['role'] ?? '', ['admin', 'manager'], true)) {
        http_response_code(404);
        exit;
    }
}

if (!empty($image['image_data'])) {
    $mime = (string) ($image['mime_type'] ?? '');
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header($image['status'] === 'active' ? 'Cache-Control: public, max-age=86400, stale-while-revalidate=604800' : 'Cache-Control: private, no-store');
    header('Content-Length: ' . strlen($image['image_data']));
    echo $image['image_data'];
    exit;
}

// Backward compatibility for product images uploaded before BLOB storage.
$legacyPath = (string) ($image['image_path'] ?? '');
if ($legacyPath === '' || str_contains($legacyPath, '..') || str_starts_with($legacyPath, '/')) {
    http_response_code(404);
    exit;
}
$filePath = __DIR__ . '/' . $legacyPath;
$realPublic = realpath(__DIR__);
$realFile = realpath($filePath);
if ($realFile === false || $realPublic === false || !str_starts_with($realFile, $realPublic . DIRECTORY_SEPARATOR) || !is_file($realFile)) {
    http_response_code(404);
    exit;
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($realFile);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400, stale-while-revalidate=604800');
header('Content-Length: ' . (string) filesize($realFile));
readfile($realFile);
