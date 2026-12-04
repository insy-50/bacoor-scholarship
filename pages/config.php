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

const UPLOAD_DIR = __DIR__ . '/uploads/';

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
                if (DB_SSL_CA === '') throw new RuntimeException('DB_SSL_CA is required for online TLS.');
                // DB_SSL_CA accepts the provider CA certificate in PEM format.
                $ca = str_replace('\\n', "\n", DB_SSL_CA);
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

// "L" or "l." -> "L."  (a full middle name is kept as typed)
function format_middle(string $m): string {
    $m = trim(preg_replace('/\s+/', ' ', $m));
    if ($m !== '' && mb_strlen(rtrim($m, '.')) === 1) return mb_strtoupper(rtrim($m, '.')) . '.';
    return $m;
}

// First Middle Last, skipping empty parts
function compose_full_name(string $first, string $middle, string $last): string {
    return implode(' ', array_filter([$first, $middle, $last], fn($v) => $v !== ''));
}

// Best-effort split of an old single "full name" into [first, middle, last]
function split_full_name(string $full): array {
    $p = preg_split('/\s+/', trim($full), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($p) <= 1) return [$p[0] ?? '', '', ''];
    if (count($p) === 2) return [$p[0], '', $p[1]];
    $last = array_pop($p); $first = array_shift($p);
    return [$first, format_middle(implode(' ', $p)), $last];
}

function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    static $user = false;
    if ($user === false) {
        $sql = 'SELECT id, full_name, email, role, avatar, first_name, middle_name, last_name FROM users WHERE id = ?';
        try {
            $st = db()->prepare($sql);
            $st->execute([$_SESSION['uid']]);
        } catch (PDOException $e) {
            // Older database: add the new columns, or fall back to the basic query.
            try { ensure_user_columns(); } catch (PDOException $e2) {}
            try {
                $st = db()->prepare($sql);
                $st->execute([$_SESSION['uid']]);
            } catch (PDOException $e3) {
                $st = db()->prepare('SELECT id, full_name, email, role FROM users WHERE id = ?');
                $st->execute([$_SESSION['uid']]);
            }
        }
        $user = $st->fetch() ?: null;
        // First login after the update: fill the name parts from the old full name
        if ($user && array_key_exists('first_name', $user) && trim((string)$user['first_name']) === '') {
            [$f, $m, $l] = split_full_name((string)$user['full_name']);
            try {
                db()->prepare('UPDATE users SET first_name = ?, middle_name = ?, last_name = ? WHERE id = ?')->execute([$f, $m, $l, $user['id']]);
                $user['first_name'] = $f; $user['middle_name'] = $m; $user['last_name'] = $l;
            } catch (PDOException $e) {}
        }
    }
    return $user;
}

// Pages a visitor may be sent to right after logging in (prevents open redirects).
function safe_next(): ?string {
    $n = $_GET['next'] ?? '';
    return in_array($n, ['scholarshipapply.php', 'student-portal.php', 'review.php'], true) ? $n : null;
}

function require_role(string $role): array {
    $u = current_user();
    if (!$u || $u['role'] !== $role) {
        $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $next = (!$u && in_array($page, ['scholarshipapply.php', 'student-portal.php', 'review.php'], true)) ? '?next=' . urlencode($page) : '';
        header('Location: login.php' . $next);
        exit;
    }
    return $u;
}

function login_user(string $id): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_check(?string $token): bool {
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

// Finds a file in the images folder: an explicit path from settings.php, or base name + common extensions.
// Returns a URL with a version number so the browser shows a changed file straight away.
function find_asset(string $configured, string $base, array $exts): ?string {
    $publicDir = __DIR__ . '/../public/';

    if ($configured !== '') {
        $clean = ltrim($configured, '/');
        if (file_exists($publicDir . $clean)) {
            return '/' . $clean;
        }
    }

    foreach ($exts as $ext) {
        $rel = $base . '.' . $ext;
        if (file_exists($publicDir . $rel)) {
            return '/' . $rel;
        }
    }

    return null;
}

// Top-left logo: images/logo.(png|jpg|jpeg|webp|svg|gif) - otherwise a round text seal.
function brand_logo(string $class = 'logo-img'): void {
    $src = find_asset(LOGO_PATH, 'images/logo', ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif']);
    if ($src) {
        echo '<img class="' . e($class) . '" src="' . e($src) . '" alt="' . e(GOV_NAME) . ' logo" draggable="false" ondragstart="return false" style="-webkit-user-drag:none;user-select:none">';
    } else {
        echo '<span class="seal ' . e($class) . '">' . e(SEAL_TEXT) . '</span>';
    }
}

// Browser-tab icon: images/favicon.(ico|png|svg|jpg|webp). Falls back to the logo if no favicon file exists.
function favicon_tag(): void {
    $src = find_asset(FAVICON_PATH, 'images/favicon', ['ico', 'png', 'svg', 'jpg', 'jpeg', 'webp', 'gif'])
        ?? find_asset(LOGO_PATH, 'images/logo', ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif']);
    if (!$src) return;
    $ext = strtolower(pathinfo(parse_url($src, PHP_URL_PATH), PATHINFO_EXTENSION));
    $type = ['ico' => 'image/x-icon', 'png' => 'image/png', 'svg' => 'image/svg+xml', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'][$ext] ?? 'image/png';
    echo '<link rel="icon" type="' . $type . '" href="' . e($src) . '">' . "\n";
}

function public_nav(string $active = '', bool $compact = false, bool $portal = false): void {
    $u = current_user();
    $first = $u ? (trim((string)($u['first_name'] ?? '')) !== '' ? trim($u['first_name']) : (preg_split('/\s+/', trim((string)$u['full_name']))[0] ?? '')) : '';
    ?>
    <style>
    .topnav a.btn-logout { background: #b3261e; color: #fff; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; border: 1px solid #8f1d17; padding: 8px 16px; }
    .topnav a.btn-logout:hover { background: #8f1d17; color: #fff; }
    .topnav a.nav-user { display: flex; align-items: center; gap: 8px; padding: 5px 12px 5px 6px; }
    .nav-avatar { -webkit-user-drag: none; user-select: none; width: 30px; height: 30px; border-radius: 50%; object-fit: cover; border: 2px solid var(--gold, #f2c230); background: #fff; flex: none; }
    .nav-avatar.initial { display: grid; place-items: center; background: var(--blue-mid, #2f6db5); color: #fff; font-weight: 700; font-size: .85rem; }
    .nav-menu { position: fixed; display: none; width: 250px; background: #fff; border: 1px solid #d3dce8; border-radius: 10px; box-shadow: 0 14px 34px rgba(11,46,89,.30); padding: 0; overflow: hidden; z-index: 300; }
    .nav-menu.open { display: block; animation: navMenuPop .14s ease; }
    .nav-menu .nm-head { display: flex; align-items: center; gap: 11px; padding: 14px 14px 13px; background: linear-gradient(135deg, #0b2e59, #1f4e8c); border-bottom: 3px solid #f2c230; color: #fff; }
    .nav-menu .nm-av { width: 42px; height: 42px; border-radius: 50%; object-fit: cover; border: 2px solid #f2c230; background: #fff; flex: none; -webkit-user-drag: none; user-select: none; }
    .nav-menu .nm-av.initial { display: grid; place-items: center; background: #2f6db5; color: #fff; font-weight: 700; font-size: 1.1rem; }
    .nav-menu .nm-who { min-width: 0; }
    .nav-menu .nm-name { font-weight: 700; font-size: .95rem; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .nav-menu .nm-role { font-size: .72rem; letter-spacing: .5px; text-transform: uppercase; color: #f2c230; font-weight: 700; margin-top: 2px; }
    .nav-menu .nm-list { padding: 6px; }
    .nav-menu a { display: flex; align-items: center; gap: 11px; padding: 10px 11px; border-radius: 6px; color: #1c2b3a; font-weight: 600; font-size: .92rem; text-decoration: none; }
    .nav-menu a svg { width: 18px; height: 18px; flex: none; color: #1f4e8c; }
    .nav-menu a:hover, .nav-menu a:focus { background: #e8f0fa; color: #0b2e59; outline: none; text-decoration: none; }
    @keyframes navMenuPop { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
    .nav-name { max-width: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    </style>
    <nav class="topnav">
        <a class="brand" href="index.php" title="Home" draggable="false" ondragstart="return false" style="text-decoration:none;color:#fff;padding:0;background:none;border-radius:0"><?php brand_logo('nav-logo'); ?><div><?= e(SITE_NAME) ?> <small><?= e(GOV_NAME) ?></small></div></a>
        <ul>
            <?php if ($u && $u['role'] === 'admin'): ?>
                <li><a href="admin.php">Monitoring</a></li>
            <?php endif; ?>
            <li><a href="about.php" class="<?= $active === 'about' ? 'on' : '' ?>">About</a></li>
            <?php if (!$compact && !$portal && !$u): ?><li><a href="scholarshipapply.php" class="cta">Scholarship Application</a></li><?php endif; ?>
            <?php if ($u): ?>
                <li><a id="navUser" role="button" tabindex="0" aria-haspopup="true" aria-controls="navMenu" class="nav-user <?= $active === 'profile' ? 'on' : '' ?>" title="My account" style="cursor:default">
                    <?php if (!empty($u['avatar'])): ?><img class="nav-avatar" src="avatar.php?v=<?= e($u['avatar']) ?>" alt="" draggable="false" ondragstart="return false">
                    <?php else: ?><span class="nav-avatar initial"><?= e(strtoupper(mb_substr($first, 0, 1))) ?></span><?php endif; ?>
                    <span class="nav-name"><?= e($first) ?></span>
                </a></li>
            <?php else: ?>
                <li><a href="login.php">Login</a></li>
            <?php endif; ?>
        </ul>
    </nav>
    <?php if ($u): ?>
    <div class="nav-menu" id="navMenu" role="menu" aria-label="Account options">
        <div class="nm-head">
            <?php if (!empty($u['avatar'])): ?><img class="nm-av" src="avatar.php?v=<?= e($u['avatar']) ?>" alt="" draggable="false" ondragstart="return false">
            <?php else: ?><span class="nm-av initial"><?= e(strtoupper(mb_substr($first, 0, 1))) ?></span><?php endif; ?>
            <div class="nm-who">
                <div class="nm-name"><?= e($u['full_name']) ?></div>
                <div class="nm-role"><?= $u['role'] === 'admin' ? 'Administrator' : 'Student' ?></div>
            </div>
        </div>
        <div class="nm-list">
            <a href="profile.php" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/></svg>Edit Profile</a>
            <?php if ($u['role'] === 'student'): ?><a href="student-portal.php" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 2.5 9 2.5 12 0v-5"/></svg>Student Portal</a><?php endif; ?>
            <?php if ($u['role'] === 'admin'): ?><a href="admin.php" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 14h3"/></svg>Monitoring</a><?php endif; ?>
        </div>
    </div>
    <script>
    (function () {
        var trigger = document.getElementById('navUser'), menu = document.getElementById('navMenu');
        if (!trigger || !menu) return;
        var closeTimer = null;

        function place() {
            var nav = trigger.closest('.topnav'), r = trigger.getBoundingClientRect();
            var top = (nav ? nav.getBoundingClientRect().bottom : r.bottom) + 4;
            var w = menu.offsetWidth;
            menu.style.top = top + 'px';
            menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
        }
        function open() { clearTimeout(closeTimer); menu.classList.add('open'); place(); }
        function close() { clearTimeout(closeTimer); menu.classList.remove('open'); }
        function closeSoon() { clearTimeout(closeTimer); closeTimer = setTimeout(close, 250); }

        // Mouse: reveal when the cursor is on the picture/name, hide shortly after it leaves
        trigger.addEventListener('mouseenter', open);
        trigger.addEventListener('mouseleave', closeSoon);
        menu.addEventListener('mouseenter', function () { clearTimeout(closeTimer); });
        menu.addEventListener('mouseleave', closeSoon);
        // Keyboard: Tab onto the picture/name
        trigger.addEventListener('focus', open);
        menu.addEventListener('focusout', function (e) { if (!menu.contains(e.relatedTarget) && e.relatedTarget !== trigger) closeSoon(); });
        // Clicking/tapping the picture or name does not go anywhere: it just opens the menu (Edit Profile / Portal)
        trigger.addEventListener('click', function (e) { e.preventDefault(); open(); });
        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); var f = menu.querySelector('a'); if (f) f.focus(); }
        });
        trigger.addEventListener('contextmenu', function (e) { e.preventDefault(); open(); });

        document.addEventListener('click', function (e) { if (!menu.contains(e.target) && !trigger.contains(e.target)) close(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
        window.addEventListener('resize', close);
    })();
    </script>
    <?php endif; ?>
    <?php
}
