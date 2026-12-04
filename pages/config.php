<?php
declare(strict_types=1);

// Load Vercel Environment Variables first before settings.php or local defaults
foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $envKey) {
    $envVal = getenv($envKey);
    if ($envVal === false || $envVal === '') {
        $envVal = $_ENV[$envKey] ?? $_SERVER[$envKey] ?? '';
    }
    if ($envVal !== '' && !defined($envKey)) {
        define($envKey, (string)$envVal);
    }
}

// Your own settings live in settings.php (suppress duplicate DB_* warnings if already defined above)
if (is_file(__DIR__ . '/settings.php')) {
    @include __DIR__ . '/settings.php';
}

foreach ([
    'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_NAME' => 'defaultdb', 'DB_USER' => 'root', 'DB_PASS' => '',
    'SITE_NAME' => 'Online Scholarship Program', 'OFFICE_NAME' => 'Scholarship Office', 'GOV_NAME' => 'Local Government Unit',
    'SEAL_TEXT' => 'LGU', 'CONTACT_ADDRESS' => '[Office address]', 'CONTACT_EMAIL' => '[Office email]',
    'CONTACT_PHONE' => '[Contact number]', 'HASHTAGS' => '', 'LOGO_PATH' => '', 'FAVICON_PATH' => '', 'AUTO_ADMIN_GOV' => true,
] as $k => $v) { if (!defined($k)) define($k, $v); }

// Vercel's filesystem is read-only except /tmp
define('UPLOAD_DIR', is_dir('/tmp') ? '/tmp/uploads/' : (__DIR__ . '/uploads/'));

const MAIN_ADMIN_ID = '00000000000000000000000000000001';

const EMAIL_DOMAINS = [
    'cvsu.edu.ph'    => 'Student / Instructor',
    'deped.gov.ph'   => 'Instructor / Government',
    'bacoor.gov.ph'  => 'Government',
];

function email_domain(string $email): string { return strtolower(substr(strrchr($email, '@') ?: '', 1)); }
function is_gov_email(string $email): bool { $d = email_domain($email); return $d === 'gov.ph' || str_ends_with($d, '.gov.ph'); }
function email_affiliation(string $email): string {
    $d = email_domain($email);
    return EMAIL_DOMAINS[$d] ?? (is_gov_email($email) ? 'Government' : 'Other');
}
function is_main_admin(?array $u): bool { return $u && $u['role'] === 'admin' && $u['id'] === MAIN_ADMIN_ID; }
function home_for(array $u): string { return ($u['role'] ?? '') === 'admin' ? 'admin.php' : 'student-portal.php'; }

// Vercel runs every request on a different, short-lived server, so PHP's normal session files
// would be lost between clicks (you'd be sent back to login). Sessions are kept in the database instead.
class DbSessionHandler implements SessionHandlerInterface {
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false {
        $st = db()->prepare('SELECT data FROM sessions WHERE id = ? AND updated_at > (NOW() - INTERVAL 7 DAY)');
        $st->execute([$id]);
        $d = $st->fetchColumn();
        return $d === false ? '' : (string)$d;
    }
    public function write(string $id, string $data): bool {
        db()->prepare('REPLACE INTO sessions (id, data, updated_at) VALUES (?, ?, NOW())')->execute([$id, $data]);
        return true;
    }
    public function destroy(string $id): bool { db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]); return true; }
    public function gc(int $max): int|false {
        return db()->exec('DELETE FROM sessions WHERE updated_at < (NOW() - INTERVAL 7 DAY)');
    }
}

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_set_save_handler(new DbSessionHandler(), true);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function ensure_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id CHAR(32) NOT NULL PRIMARY KEY,
            full_name VARCHAR(150) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            contact VARCHAR(30) NOT NULL DEFAULT '',
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('student','admin') NOT NULL DEFAULT 'student',
            avatar VARCHAR(255) DEFAULT NULL,
            first_name VARCHAR(60) DEFAULT NULL,
            middle_name VARCHAR(60) DEFAULT NULL,
            last_name VARCHAR(60) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS applications (
            id CHAR(32) NOT NULL PRIMARY KEY,
            user_id CHAR(32) NOT NULL UNIQUE,
            birthdate DATE NOT NULL,
            gender VARCHAR(10) NOT NULL,
            contact VARCHAR(30) NOT NULL,
            address VARCHAR(255) NOT NULL,
            father_name VARCHAR(150) DEFAULT '',
            father_occupation VARCHAR(150) DEFAULT '',
            mother_name VARCHAR(150) DEFAULT '',
            mother_occupation VARCHAR(150) DEFAULT '',
            monthly_income VARCHAR(80) NOT NULL,
            is_4ps ENUM('Yes','No') NOT NULL,
            program VARCHAR(60) NOT NULL,
            year_level VARCHAR(20) NOT NULL,
            semester VARCHAR(20) NOT NULL,
            scholarship_type VARCHAR(80) NOT NULL,
            gwa VARCHAR(20) NOT NULL,
            status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
            is_new TINYINT(1) NOT NULL DEFAULT 1,
            submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS application_documents (
            id CHAR(32) NOT NULL PRIMARY KEY,
            application_id CHAR(32) NOT NULL,
            doc_key VARCHAR(30) NOT NULL,
            doc_name VARCHAR(100) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            status ENUM('Submitted','Pending','Approved','Rejected','Missing') NOT NULL DEFAULT 'Submitted',
            UNIQUE KEY app_doc (application_id, doc_key),
            FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sessions (
            id VARCHAR(128) NOT NULL PRIMARY KEY,
            data MEDIUMBLOB NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Uploaded photos live in the database (Vercel's own disk is temporary and not shared between requests)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS stored_files (
            name VARCHAR(80) NOT NULL PRIMARY KEY,
            mime VARCHAR(50) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Ensure the Main Admin (Scholarship Officer) account exists with an active password hash
    $defaultHash = password_hash('Admin@12345', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("
        INSERT INTO users (id, full_name, first_name, last_name, email, contact, password_hash, role)
        VALUES (?, 'Scholarship Officer', 'Scholarship', 'Officer', 'admin@scholarship.local', '', ?, 'admin')
        ON DUPLICATE KEY UPDATE
            role = 'admin',
            password_hash = IF(password_hash = '\$2y\$10\$PLACEHOLDER_RUN_setup_admin.php' OR password_hash = '', VALUES(password_hash), password_hash)
    ");
    $stmt->execute([MAIN_ADMIN_ID, $defaultHash]);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ];
            if (file_exists(__DIR__ . '/ca.pem')) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = __DIR__ . '/ca.pem';
            }

            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                $options
            );
            // Only build/repair the tables the first time (checking on every click made the site slow)
            try { $pdo->query('SELECT 1 FROM stored_files LIMIT 1'); $pdo->query('SELECT 1 FROM sessions LIMIT 1'); }
            catch (PDOException $schemaMissing) { ensure_schema($pdo); }
        } catch (PDOException $ex) {
            http_response_code(500);
            $code = (int)$ex->getCode();
            $hint = match (true) {
                $code === 1130 => 'MySQL does not allow this user to connect from this computer. Open DB_FIX.txt (in the project folder) and follow the steps.',
                $code === 1045 => 'The database username or password in Vercel Environment Variables is wrong.',
                $code === 1049 => 'The database "' . DB_NAME . '" does not exist yet.',
                $code === 2002 => 'Cannot reach MySQL host "' . DB_HOST . '". Check DB_HOST and DB_PORT in Vercel Environment Variables.',
                default        => 'Check the database settings in Vercel Environment Variables: ' . $ex->getMessage(),
            };
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Database error</title><body style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:60px auto;padding:0 16px;color:#1c2b3a">'
               . '<h2 style="color:#0b2e59">We could not connect to the database</h2><p>' . htmlspecialchars($hint) . '</p>'
               . '<p style="color:#5d6b7a;font-size:.85rem">Error code: ' . $code . '</p></body>';
            exit;
        }
    }
    return $pdo;
}

// ---- Uploaded files are kept in the database ----
function store_file(string $tmpPath, string $name, string $mime): void {
    $data = file_get_contents($tmpPath);
    if ($data === false) throw new RuntimeException('Could not read an uploaded file.');
    $st = db()->prepare('REPLACE INTO stored_files (name, mime, data) VALUES (?, ?, ?)');
    $st->bindValue(1, $name); $st->bindValue(2, $mime); $st->bindValue(3, $data, PDO::PARAM_LOB);
    try { $st->execute(); } catch (PDOException $e) { throw new RuntimeException('Could not save an uploaded file. It may be too large.'); }
}
function delete_stored(string $name): void {
    try { db()->prepare('DELETE FROM stored_files WHERE name = ?')->execute([$name]); } catch (PDOException $e) {}
    @unlink(UPLOAD_DIR . $name); // old files saved on disk before this change
}
function send_stored(string $name, int $cacheSeconds): void {
    $st = db()->prepare('SELECT mime, data FROM stored_files WHERE name = ?');
    $st->execute([$name]);
    $row = $st->fetch();
    if ($row) { $mime = $row['mime']; $data = $row['data']; }
    else {
        $path = UPLOAD_DIR . $name;
        if (!is_file($path)) { http_response_code(404); exit; }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path); $data = file_get_contents($path);
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($data));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=' . $cacheSeconds);
    echo $data;
    exit;
}

function new_id(): string { return bin2hex(random_bytes(16)); }
function clean_id($v): string { $v = (string)$v; return preg_match('/^[a-f0-9]{32}$/', $v) ? $v : ''; }

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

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

function format_middle(string $m): string {
    $m = trim(preg_replace('/\s+/', ' ', $m));
    if ($m !== '' && mb_strlen(rtrim($m, '.')) === 1) return mb_strtoupper(rtrim($m, '.')) . '.';
    return $m;
}

function compose_full_name(string $first, string $middle, string $last): string {
    return implode(' ', array_filter([$first, $middle, $last], fn($v) => $v !== ''));
}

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

function find_asset(string $configured, string $base, array $exts): ?string {
    $publicDir = __DIR__ . '/../public/';
    if ($configured !== '') {
        $clean = ltrim($configured, '/');
        if (file_exists($publicDir . $clean)) return '/' . $clean;
    }
    foreach ($exts as $ext) {
        $rel = $base . '.' . $ext;
        if (file_exists($publicDir . $rel)) return '/' . $rel;
    }
    return null;
}

function brand_logo(string $class = 'logo-img'): void {
    $src = find_asset(LOGO_PATH, 'images/logo', ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif']);
    if ($src) {
        echo '<img class="' . e($class) . '" src="' . e($src) . '" alt="' . e(GOV_NAME) . ' logo" draggable="false" ondragstart="return false" style="-webkit-user-drag:none;user-select:none">';
    } else {
        echo '<span class="seal ' . e($class) . '">' . e(SEAL_TEXT) . '</span>';
    }
}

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
    .nav-menu a.nm-out { margin-top: 4px; border-top: 1px solid #e3e9f2; border-radius: 0 0 6px 6px; padding-top: 12px; color: #b3261e; }
    .nav-menu a.nm-out svg { color: #b3261e; }
    .nav-menu a.nm-out:hover, .nav-menu a.nm-out:focus { background: #fdecea; color: #8f1d17; }
    .nav-menu a:hover, .nav-menu a:focus { background: #e8f0fa; color: #0b2e59; outline: none; text-decoration: none; }
    @keyframes navMenuPop { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
    .nav-name { max-width: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    </style>
    <nav class="topnav">
        <a class="brand" href="index.php" title="Home" draggable="false" ondragstart="return false" style="text-decoration:none;color:#fff;padding:0;background:none;border-radius:0"><?php brand_logo('nav-logo'); ?><div><?= e(SITE_NAME) ?> <small><?= e(GOV_NAME) ?></small></div></a>
        <ul>
            <?php if ($u && $u['role'] === 'admin'): ?>
                <li><a href="admin.php" id="monLink" class="<?= $active === 'admin' ? 'on' : '' ?>">Monitoring</a></li>
                <?php if (is_main_admin($u)): ?><li><a href="admin.php#accounts" id="accLink">Accounts</a></li><?php endif; ?>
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
            <a href="logout.php" role="menuitem" class="nm-out"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>Log Out</a>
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
        trigger.addEventListener('mouseenter', open);
        trigger.addEventListener('mouseleave', closeSoon);
        menu.addEventListener('mouseenter', function () { clearTimeout(closeTimer); });
        menu.addEventListener('mouseleave', closeSoon);
        trigger.addEventListener('focus', open);
        menu.addEventListener('focusout', function (e) { if (!menu.contains(e.relatedTarget) && e.relatedTarget !== trigger) closeSoon(); });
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
