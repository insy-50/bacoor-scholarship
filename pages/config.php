<?php
declare(strict_types=1);

// Environment variables take precedence over local settings.php.
$onVercel = getenv('VERCEL') === '1' || getenv('VERCEL_ENV') !== false;
define('APP_ON_VERCEL', $onVercel);
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_PORT', 'DB_SSL_CA', 'SITE_NAME', 'OFFICE_NAME', 'GOV_NAME', 'SEAL_TEXT', 'CONTACT_ADDRESS', 'CONTACT_EMAIL', 'CONTACT_PHONE', 'HASHTAGS', 'LOGO_PATH', 'FAVICON_PATH'] as $key) {
    $value = getenv($key);
    if ($value !== false) define($key, $value);
}
// Local settings are not loaded in production, to avoid localhost overrides.
if (!$onVercel && is_file(__DIR__ . '/settings.php')) require __DIR__ . '/settings.php';
foreach ([
    'DB_HOST' => $onVercel ? '' : '127.0.0.1', 'DB_NAME' => $onVercel ? '' : 'scholarship_db',
    'DB_USER' => $onVercel ? '' : 'root', 'DB_PASS' => '', 'DB_PORT' => '3306', 'DB_SSL_CA' => '',
    'SITE_NAME' => 'Online Scholarship Program', 'OFFICE_NAME' => 'Scholarship Office', 'GOV_NAME' => 'Local Government Unit',
    'SEAL_TEXT' => 'LGU', 'CONTACT_ADDRESS' => '[Office address]', 'CONTACT_EMAIL' => '[Office email]',
    'CONTACT_PHONE' => '[Contact number]', 'HASHTAGS' => '', 'LOGO_PATH' => '', 'FAVICON_PATH' => '', 'AUTO_ADMIN_GOV' => true,
] as $k => $v) { if (!defined($k)) define($k, $v); }

define('UPLOAD_DIR', APP_ON_VERCEL ? sys_get_temp_dir() . '/uploads/' : __DIR__ . '/uploads/');

// The main administrator (Scholarship Officer) created by database.sql.
// Only this account sees "Accounts" and can accept other people as Admin.
const MAIN_ADMIN_ID = '00000000000000000000000000000001';

// What each e-mail domain stands for (shown in the Accounts list).
const EMAIL_DOMAINS = [
    'cvsu.edu.ph'    => 'Student / Instructor',
    'deped.gov.ph'   => 'Instructor / Government',
    'bacoor.gov.ph'  => 'Government',
];

function email_domain(string $email): string { return strtolower(substr(strrchr($email, '@') ?: '', 1)); }
// Any Philippine government address: bacoor.gov.ph, deped.gov.ph, op.gov.ph, ovp.gov.ph, ... (gov.ph and every *.gov.ph)
function is_gov_email(string $email): bool { $d = email_domain($email); return $d === 'gov.ph' || str_ends_with($d, '.gov.ph'); }
function email_affiliation(string $email): string {
    $d = email_domain($email);
    return EMAIL_DOMAINS[$d] ?? (is_gov_email($email) ? 'Government' : 'Other');
}
function is_main_admin(?array $u): bool { return $u && $u['role'] === 'admin' && $u['id'] === MAIN_ADMIN_ID; }
// Where a signed-in person lands: administrators go to the registry, everyone else to the student portal.
function home_for(array $u): string { return ($u['role'] ?? '') === 'admin' ? 'admin.php' : 'student-portal.php'; }

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => APP_ON_VERCEL || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
session_start();

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            if (DB_HOST === '' || DB_NAME === '' || DB_USER === '' ||
                (APP_ON_VERCEL && (DB_PASS === '' || in_array(strtolower(DB_HOST), ['localhost', '127.0.0.1', '::1'], true)))) {
                throw new RuntimeException('Missing or invalid database environment variables.');
            }
            $port = filter_var(DB_PORT, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($port === false) throw new RuntimeException('Invalid DB_PORT.');
            $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false];
            if (APP_ON_VERCEL || DB_SSL_CA !== '') {
                if (DB_SSL_CA === '' && !is_file(__DIR__ . '/ca.pem')) throw new RuntimeException('DB_SSL_CA or pages/ca.pem is required for online TLS.');
                // DB_SSL_CA accepts the provider CA certificate in PEM format.
                $ca = DB_SSL_CA !== '' ? str_replace('\\n', "\n", DB_SSL_CA) : file_get_contents(__DIR__ . '/ca.pem');
                if (!str_contains($ca, '-----BEGIN CERTIFICATE-----')) throw new RuntimeException('Invalid CA certificate.');
                $caPath = sys_get_temp_dir() . '/scholarship-ca-' . hash('sha256', $ca) . '.pem';
                if (file_put_contents($caPath, $ca, LOCK_EX) === false) throw new RuntimeException('Cannot write CA certificate.');
                $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            }
            $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . $port . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $options);
        } catch (Throwable $ex) {
            http_response_code(503);
            error_log('Scholarship database connection failed: ' . $ex->getMessage());
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Database unavailable</title><body style="font-family:Arial,sans-serif;max-width:560px;margin:60px auto;padding:16px"><h2>Database temporarily unavailable</h2><p>Please contact the system administrator or try again later.</p></body>';
            exit;
        }
    }
    return $pdo;
}

// Random, non-guessable 32-character IDs (no AUTO_INCREMENT in the database)
function new_id(): string { return bin2hex(random_bytes(16)); }
function clean_id($v): string { $v = (string)$v; return preg_match('/^[a-f0-9]{32}$/', $v) ? $v : ''; }

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Adds any missing columns to an older database (profile picture + separate name parts).
function ensure_user_columns(): void {
    $have = db()->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $want = [
        'avatar'      => 'VARCHAR(255) DEFAULT NULL',
        'first_name'  => 'VARCHAR(60) DEFAULT NULL',
        'middle_name' => 'VARCHAR(60) DEFAULT NULL',
        'last_name'   => 'VARCHAR(60) DEFAULT NULL',
    ];
    foreach ($want as $col => $def) {
        if (!in_array($col, $have, true)) {
            try { db()->exec("ALTER TABLE users ADD COLUMN $col $def"); } catch (PDOException $e) {}
        }
    }
}
