<?php
/**
 * Sert une image de certification uniquement aux sessions autorisées.
 * Invisible / inaccessible via /upload/certifications/…
 */
require_once __DIR__ . '/../includes/session_user.php';
session_start_persistent();
require_once __DIR__ . '/../includes/certification_media.php';
require_once __DIR__ . '/../includes/certification_crypto.php';

$raw = isset($_GET['p']) ? (string) $_GET['p'] : '';
$path = certification_media_normalize_path($raw);
if ($path === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Introuvable');
}

if (!certification_media_can_access($path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('Accès refusé');
}

$file = certification_media_absolute_file($path);
if ($file === false) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Introuvable');
}

$plain = certification_crypto_read_file($file);
if ($plain === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('Document illisible');
}

$mime = 'application/octet-stream';
if (function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $detected = finfo_buffer($finfo, $plain);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
    }
}
$allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
if (!in_array($mime, $allowed, true)) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $fallback = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];
    if (isset($fallback[$ext])) {
        $mime = $fallback[$ext];
    }
}
if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Type non autorisé');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) strlen($plain));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Content-Disposition: inline; filename="' . basename($file) . '"');

echo $plain;
exit;
