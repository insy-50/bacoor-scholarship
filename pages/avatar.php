<?php
// Serves the logged-in user's own profile picture.
require __DIR__ . '/config.php';

$user = current_user();
if (!$user) { http_response_code(403); exit; }
// An administrator may view an applicant's picture with ?u=<user id>
if (!empty($_GET['u']) && $user['role'] === 'admin') {
    $st = db()->prepare('SELECT avatar FROM users WHERE id = ?');
    $st->execute([clean_id($_GET['u'])]);
    $user = ['avatar' => $st->fetchColumn()];
}
if (empty($user['avatar'])) { http_response_code(404); exit; }

send_stored(basename($user['avatar']), 86400);
