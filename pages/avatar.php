<?php
// Serves the logged-in user's own profile picture.
require __DIR__ . '/config.php';

$user = current_user();
if (!$user || empty($user['avatar'])) { http_response_code(404); exit; }

send_stored(basename($user['avatar']), 86400);
