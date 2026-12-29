<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$key = trim((string)($_GET['key'] ?? ''));
if ($key === '' || !preg_match('/^[A-Za-z0-9_-]{3,100}$/', $key)) {
    http_response_code(404);
    exit;
}

try {
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT mime_type, file_size, file_data, updated_at FROM uploaded_assets WHERE asset_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();

    if (!$row || empty($row['file_data'])) {
        http_response_code(404);
        exit;
    }

    $mimeType = (string)($row['mime_type'] ?? 'application/octet-stream');
    $allowedMimes = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];
    if (!in_array($mimeType, $allowedMimes, true)) {
        http_response_code(403);
        exit;
    }

    $etag = '"' . sha1($key . '|' . (string)($row['updated_at'] ?? '') . '|' . (string)($row['file_size'] ?? '')) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    if ($mimeType === 'image/svg+xml') {
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
    }

    $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    if ($ifNoneMatch === $etag) {
        http_response_code(304);
        exit;
    }

    $data = $row['file_data'];
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . strlen((string)$data));
    echo $data;
} catch (Throwable $e) {
    http_response_code(500);
    exit;
}
