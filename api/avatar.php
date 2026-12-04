<?php
// Serves the logged-in user's own profile picture.
require __DIR__ . '/config.php';

$user = current_user();
if (!$user || empty($user['avatar'])) { http_response_code(404); exit; }

$path = UPLOAD_DIR . basename($user['avatar']);
if (!is_file($path)) { http_response_code(404); exit; }

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);