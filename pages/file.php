<?php
// Serves an uploaded document only to the admin or the student who owns it.
require __DIR__ . '/config.php';

$user = current_user();
if (!$user) { http_response_code(403); exit; }

$id = clean_id($_GET['id'] ?? '');
$st = db()->prepare('SELECT d.file_path, a.user_id FROM application_documents d JOIN applications a ON a.id = d.application_id WHERE d.id = ?');
$st->execute([$id]);
$row = $st->fetch();

if (!$row || ($user['role'] !== 'admin' && $row['user_id'] !== $user['id'])) { http_response_code(404); exit; }

$path = UPLOAD_DIR . basename($row['file_path']);
if (!is_file($path)) { http_response_code(404); exit; }

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($path);