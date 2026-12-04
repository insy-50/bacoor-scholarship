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


<?php
}
