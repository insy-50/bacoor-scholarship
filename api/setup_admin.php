<?php
// One-time helper: sets the admin password properly hashed.
// Usage (browser or CLI): setup_admin.php?pw=YourNewPassword   |   php setup_admin.php YourNewPassword
// DELETE THIS FILE after running it.
require __DIR__ . '/config.php';

$pw = $argv[1] ?? ($_GET['pw'] ?? '');
if (strlen($pw) < 8) { http_response_code(400); exit("Provide a password of at least 8 characters.\n"); }

$hash = password_hash($pw, PASSWORD_DEFAULT);
$st = db()->prepare("UPDATE users SET password_hash = ? WHERE email = 'admin@scholarship.local' AND role = 'admin'");
$st->execute([$hash]);
echo $st->rowCount() ? "Admin password set. Delete setup_admin.php now.\n" : "Admin row not found. Import database.sql first.\n";
