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

send_stored(basename($row['file_path']), 300);
