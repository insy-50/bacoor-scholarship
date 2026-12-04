<?php
require __DIR__ . '/config.php';
$user = current_user();
if (!$user) { header('Location: login.php'); exit; }

$st = db()->prepare('SELECT id, full_name, email, contact, role, avatar, first_name, middle_name, last_name, created_at FROM users WHERE id = ?');
$st->execute([$user['id']]);
$me = $st->fetch();
if (trim((string)($me['first_name'] ?? '')) === '') {
    [$me['first_name'], $me['middle_name'], $me['last_name']] = split_full_name((string)$me['full_name']);
}

$msg = '';
$err = '';
$openDelete = false;
$flash = ['profile' => 'Profile updated.', 'photo' => 'Profile picture updated.', 'removed' => 'Profile picture removed.'];
if (isset($_GET['done'], $flash[$_GET['done']])) $msg = $flash[$_GET['done']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $err = 'Session expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'profile') {
        $clean = fn($k) => trim(preg_replace('/\s+/', ' ', (string)($_POST[$k] ?? '')));
        $me['first_name']  = $clean('first_name');
        $me['middle_name'] = format_middle($clean('middle_name')); // "l" or "L" becomes "L."
        $me['last_name']   = $clean('last_name');
        $name = compose_full_name($me['first_name'], $me['middle_name'], $me['last_name']);
        $contact = trim($_POST['contact'] ?? '');
        if ($me['first_name'] === '' || $me['last_name'] === '' || $contact === '') {
            $err = 'First name, last name and contact number are required.';
        } elseif (mb_strlen($name) > 150) {
            $err = 'Your name is too long. Please shorten it.';
        } else {
            db()->prepare('UPDATE users SET first_name = ?, middle_name = ?, last_name = ?, full_name = ?, contact = ? WHERE id = ?')
                ->execute([$me['first_name'], $me['middle_name'], $me['last_name'], $name, $contact, $me['id']]);
            header('Location: profile.php?done=profile'); // reload so the menu shows the new name
            exit;
        }
    } elseif (($_POST['action'] ?? '') === 'password') {
        $cur = $_POST['current'] ?? '';
        $new = $_POST['new'] ?? '';
        $conf = $_POST['confirm'] ?? '';
        $h = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $h->execute([$me['id']]);
        if (!password_verify($cur, (string)$h->fetchColumn())) {
            $err = 'Your current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $err = 'New password must be at least 8 characters.';
        } elseif ($new !== $conf) {
            $err = 'New passwords do not match.';
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            $msg = 'Password changed.';
        }
    } elseif (($_POST['action'] ?? '') === 'avatar') {
        $file = $_FILES['photo'] ?? null;
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $err = 'Please choose a photo to upload.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $err = 'Photo must be 2 MB or smaller.';
        } elseif (!isset($allowed[$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])])) {
            $err = 'Photo must be a JPG, PNG or WEBP image.';
        } elseif (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
            $err = 'The "uploads" folder is missing and could not be created.';
        } else {
            if (!is_file(UPLOAD_DIR . '.htaccess')) @file_put_contents(UPLOAD_DIR . '.htaccess', "Require all denied\n");
            $name = 'avatar_' . bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
            if (!@move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $name)) {
                $err = 'Could not save the photo.';
            } else {
                if (!empty($me['avatar'])) @unlink(UPLOAD_DIR . basename($me['avatar']));
                db()->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$name, $me['id']]);
                header('Location: profile.php?done=photo');
                exit;
            }
        }
    } elseif (($_POST['action'] ?? '') === 'delete_account') {
        $h = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $h->execute([$me['id']]);
        if ($me['id'] === MAIN_ADMIN_ID) {
            $err = 'The main administrator account cannot be deleted.';
        } elseif (!password_verify($_POST['confirm_pw'] ?? '', (string)$h->fetchColumn())) {
            $err = 'Wrong password. Your account was not deleted.';
            $openDelete = true;
        } else {
            // remove uploaded document photos and the profile picture, then the account (the application is removed with it)
            $f = db()->prepare('SELECT d.file_path FROM application_documents d JOIN applications a ON a.id = d.application_id WHERE a.user_id = ?');
            $f->execute([$me['id']]);
            foreach ($f->fetchAll(PDO::FETCH_COLUMN) as $file) @unlink(UPLOAD_DIR . basename($file));
            if (!empty($me['avatar'])) @unlink(UPLOAD_DIR . basename($me['avatar']));
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$me['id']]);
            $_SESSION = [];
            session_destroy();
            header('Location: index.php');
            exit;
        }
    } elseif (($_POST['action'] ?? '') === 'avatar_remove') {
        if (!empty($me['avatar'])) @unlink(UPLOAD_DIR . basename($me['avatar']));
        db()->prepare('UPDATE users SET avatar = NULL WHERE id = ?')->execute([$me['id']]);
        header('Location: profile.php?done=removed');
        exit;
    }
}
$isAdmin = $me['role'] === 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php favicon_tag(); ?>
    <title>My Account | <?= e(SITE_NAME) ?></title>
    <style>
/* Government blue theme (public + student pages) */
:root {
    --navy: #0b2e59;
    --blue: #1f4e8c;
    --blue-mid: #2f6db5;
    --blue-soft: #e8f0fa;
    --gold: #f2c230;
    --ink: #1c2b3a;
    --muted: #5d6b7a;
    --line: #d3dce8;
    --bg: #f2f5f9;
    --ok: #1e7a46;
    --bad: #b3261e;
    --warn: #b9770e;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: var(--bg); color: var(--ink); min-height: 100vh; }
a { color: var(--blue); }

/* Top navigation */
.topnav { background: var(--navy); border-bottom: 4px solid var(--gold); padding: 12px 28px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; position: sticky; top: 0; z-index: 50; }
.brand { display: flex; align-items: center; gap: 12px; color: #fff; font-weight: 700; font-size: 1.1rem; }
.brand small { display: block; font-weight: 400; font-size: .75rem; color: #b9cbe6; }
.nav-logo.seal, .auth-logo.seal { margin: 0; }
.auth-box .auth-logo.seal { margin: 0 auto 10px; width: 78px; height: 78px; font-size: 1.1rem; }
img.nav-logo { height: 46px; width: auto; max-width: 120px; object-fit: contain; }
img.auth-logo { max-width: 110px; max-height: 110px; object-fit: contain; margin-bottom: 10px; }
.seal { width: 42px; height: 42px; border-radius: 50%; background: #fff; color: var(--navy); display: grid; place-items: center; font-size: .7rem; font-weight: 800; border: 3px solid var(--gold); }
.topnav ul { list-style: none; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.topnav a { color: #dbe7f7; text-decoration: none; font-size: .9rem; padding: 8px 12px; border-radius: 4px; }
.topnav a:hover, .topnav a.on { background: rgba(255,255,255,.12); color: #fff; }
.topnav a.cta { background: var(--gold); color: var(--navy); font-weight: 700; }

/* Hero */
.hero { background: linear-gradient(rgba(11,46,89,.88), rgba(31,78,140,.88)), url("images/indexbackground.jpg") center/cover; color: #fff; text-align: center; padding: 90px 20px; }
.hero h1 { font-size: clamp(1.9rem, 5vw, 3rem); letter-spacing: 1px; }
.hero h1 span { display: block; color: var(--gold); font-size: .6em; margin-top: 6px; }
.hero p { max-width: 620px; margin: 18px auto; line-height: 1.7; color: #e3ecf8; }
.hero .tags { color: var(--gold); font-weight: 700; font-size: .85rem; letter-spacing: 1px; }
.hero .btn { display: inline-block; margin-top: 10px; }

/* Cards / forms */
.wrap { max-width: 820px; margin: 28px auto; padding: 0 16px 60px; }
.panel { background: #fff; border: 1px solid var(--line); border-top: 4px solid var(--blue); border-radius: 6px; padding: 26px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(11,46,89,.06); }
.panel h2 { color: var(--navy); margin-bottom: 4px; }
.panel h3 { color: var(--navy); margin: 22px 0 10px; padding-bottom: 6px; border-bottom: 2px solid var(--blue-soft); }
.sub { color: var(--muted); font-size: .9rem; margin-bottom: 16px; }
label { display: block; font-size: .85rem; font-weight: 600; color: var(--navy); margin-top: 10px; }
input[type=text], input[type=email], input[type=password], input[type=tel], input[type=date], input[type=number], select, input[type=file] {
    width: 100%; padding: 10px 12px; margin: 5px 0 6px; border: 1.5px solid var(--line); border-radius: 4px; font-size: .95rem; background: #fff; font-family: inherit;
}
input:focus, select:focus { outline: none; border-color: var(--blue-mid); box-shadow: 0 0 0 3px rgba(47,109,181,.15); }
input[readonly] { background: var(--blue-soft); color: var(--muted); cursor: not-allowed; }
.docbox { background: var(--blue-soft); border-left: 4px solid var(--blue-mid); padding: 10px 14px; border-radius: 4px; margin-bottom: 10px; }
.img-preview { display: none; max-width: 100%; max-height: 160px; margin-top: 8px; border: 1px dashed #9db4d0; background: #fff; padding: 4px; }
.btn, button.btn { background: var(--blue); color: #fff; border: none; padding: 12px 22px; border-radius: 4px; font-weight: 700; font-size: .95rem; cursor: pointer; text-decoration: none; display: inline-block; font-family: inherit; }
.btn:hover { background: var(--navy); }
.btn.gold { background: var(--gold); color: var(--navy); }
.btn.full { width: 100%; margin-top: 18px; }
.alert { padding: 12px 14px; border-radius: 4px; margin-bottom: 14px; font-size: .92rem; }
.alert.err { background: #fdecea; color: var(--bad); border: 1px solid #f3c1bd; }
.alert.ok { background: #e6f4ec; color: var(--ok); border: 1px solid #b7dfc7; }

/* Auth pages */
.auth-body { display: grid; place-items: center; padding: 20px; background: linear-gradient(rgba(11,46,89,.82), rgba(11,46,89,.82)), url("images/logregenroll.png") center/cover fixed; }
.auth-box { background: #fff; width: 100%; max-width: 420px; border-radius: 6px; border-top: 5px solid var(--gold); padding: 30px 26px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,.3); }
.auth-box img { max-width: 110px; margin-bottom: 10px; }
.auth-box h1 { color: var(--navy); font-size: 1.4rem; margin-bottom: 4px; }
.auth-box p.sub { margin-bottom: 14px; }
.auth-box form { text-align: left; }
.auth-box .alt { margin-top: 16px; font-size: .9rem; text-align: center; color: var(--muted); }

/* Portal */
.status-badge { display: inline-block; padding: 5px 14px; border-radius: 20px; font-weight: 700; font-size: .8rem; color: #fff; background: var(--warn); }
.status-badge.approved { background: var(--ok); }
.status-badge.rejected { background: var(--bad); }
.grid3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-top: 18px; }
.cell { background: var(--blue-soft); border: 1px solid var(--line); border-radius: 4px; padding: 12px; }
.cell span { display: block; font-size: .7rem; font-weight: 700; color: var(--muted); text-transform: uppercase; }
.cell div { margin-top: 3px; font-weight: 600; color: var(--navy); }
table.tbl { width: 100%; border-collapse: collapse; margin-top: 10px; }
table.tbl th, table.tbl td { border: 1px solid var(--line); padding: 10px; text-align: left; font-size: .92rem; }
table.tbl th { background: var(--blue-soft); color: var(--navy); }
.st-Approved { color: var(--ok); font-weight: 700; }
.st-Rejected, .st-Missing { color: var(--bad); font-weight: 700; }
.st-Submitted, .st-Pending { color: var(--warn); font-weight: 700; }

/* About */
.about p { background: #fff; border: 1px solid var(--line); border-radius: 6px; padding: 18px; margin: 12px 0; line-height: 1.65; text-align: justify; }
.about p b { display: block; text-align: center; color: var(--navy); margin-bottom: 4px; }
.contact-foot { background: var(--navy); color: #fff; border-radius: 6px; padding: 18px; text-align: center; line-height: 1.7; margin: 12px 0; }
.contact-foot em { display: block; color: var(--gold); font-style: normal; font-weight: 700; }
.reflist { text-align: left; padding-left: 20px; }
.reflist li { margin-bottom: 8px; }

    
.avatar { width: 64px; height: 64px; border-radius: 50%; background: var(--navy); color: #fff; display: grid; place-items: center; font-size: 1.6rem; font-weight: 700; border: 3px solid var(--gold); flex: none; }
.phead { display: flex; align-items: center; gap: 16px; margin-bottom: 8px; flex-wrap: wrap; }
img { -webkit-user-drag: none; user-select: none; -webkit-user-select: none; }
.avatar, .avatar img { -webkit-user-drag: none; user-select: none; -webkit-user-select: none; pointer-events: none; }
.phead h2 { margin: 0; }
.role-tag { display: inline-block; background: var(--blue-soft); color: var(--navy); border: 1px solid var(--line); border-radius: 20px; padding: 2px 12px; font-size: .78rem; font-weight: 700; margin-top: 4px; }
.avatar { overflow: hidden; }
.avatar img { width: 100%; height: 100%; object-fit: cover; }
.btn.red { background: #b3261e; color: #fff; border: 1px solid #8f1d17; margin-left: auto; }
.btn.red:hover { background: #8f1d17; }
.btn.ghost { background: #fff; color: var(--navy); border: 1.5px solid var(--line); }
.btn.ghost:hover { background: var(--blue-soft); }
.crop-overlay { position: fixed; inset: 0; background: rgba(11,46,89,.6); display: none; align-items: center; justify-content: center; padding: 14px; z-index: 100; }
.crop-overlay.open { display: flex; }
.crop-box { background: #fff; width: 100%; max-width: 400px; max-height: 94vh; overflow-y: auto; border-radius: 6px; border-top: 5px solid var(--gold); padding: 20px 20px 18px; box-shadow: 0 12px 36px rgba(0,0,0,.35); }
.crop-box h3 { color: var(--navy); font-size: 1.2rem; margin: 0 0 4px; }
.crop-box .sub { margin-bottom: 12px; }
#cropCanvas { display: block; width: min(320px, 100%); height: auto; aspect-ratio: 1; margin: 0 auto; border-radius: 6px; background: #1c2b3a; cursor: grab; touch-action: none; }
#cropCanvas:active { cursor: grabbing; }
.crop-controls { display: flex; align-items: center; gap: 8px; margin-top: 14px; }
.crop-controls input[type=range] { flex: 1; min-width: 0; accent-color: var(--blue); }
.crop-controls .btn { padding: 8px 12px; }
.crop-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 16px; flex-wrap: wrap; }
.psec { border: 1.5px solid var(--line); border-left: 4px solid var(--blue-mid); border-radius: 8px; padding: 2px 20px 20px; margin-top: 18px; background: #fff; }
.psec h3 { margin-top: 16px; }
.row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
.row3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0 16px; }
@media (max-width: 600px) { .row2, .row3 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php public_nav('profile'); ?>
<div class="wrap">
    <div class="panel">
        <div class="phead">
            <div class="avatar"><?php if (!empty($me['avatar'])): ?><img src="avatar.php?v=<?= e($me['avatar']) ?>" alt="Profile picture" draggable="false" ondragstart="return false"><?php else: ?><?= e(strtoupper(mb_substr($me['full_name'], 0, 1))) ?><?php endif; ?></div>
            <div>
                <h2><?= e($me['full_name']) ?></h2>
                <span class="role-tag"><?= $isAdmin ? 'Administrator / Scholarship Officer' : 'Student Applicant' ?></span>
            </div>
        </div>
        <p class="sub">Member since <?= e(date('F j, Y', strtotime($me['created_at']))) ?></p>

        <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert err"><?= e($err) ?></div><?php endif; ?>

        <div class="psec">
        <h3>Profile Picture</h3>
        <form method="post" enctype="multipart/form-data" id="avatarForm">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="avatar">
            <label>Choose a photo (JPG, PNG or WEBP) &mdash; you can crop and zoom it after choosing</label>
            <input type="file" name="photo" id="photoInput" accept="image/jpeg,image/png,image/webp" required>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
                <button class="btn" type="submit" id="uploadBtn">Upload Photo</button>
                <?php if (!empty($me['avatar'])): ?><button class="btn ghost" type="button" id="editCurrent" data-src="avatar.php?v=<?= e($me['avatar']) ?>">Edit / Crop Current Photo</button><?php endif; ?>
            </div>
        </form>
        <?php if (!empty($me['avatar'])): ?>
        <form method="post" style="margin-top:10px">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="avatar_remove">
            <button class="btn ghost" type="submit">Remove Photo</button>
        </form>
        <?php endif; ?>

        </div>
        <div class="psec">
        <h3>Account Profile</h3>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="profile">
            <label>Email (used to log in)</label>
            <input type="email" value="<?= e($me['email']) ?>" readonly>
            <div class="row3">
                <div><label>First Name</label><input type="text" name="first_name" maxlength="50" value="<?= e($me['first_name']) ?>" required></div>
                <div><label>Middle Name / Initial</label><input type="text" name="middle_name" maxlength="50" placeholder="e.g. L." value="<?= e($me['middle_name']) ?>"></div>
                <div><label>Last Name</label><input type="text" name="last_name" maxlength="50" value="<?= e($me['last_name']) ?>" required></div>
            </div>
            <label>Contact Number</label>
            <input type="tel" name="contact" value="<?= e($me['contact']) ?>" required>
            <button class="btn" type="submit" style="margin-top:14px">Save Profile</button>
        </form>

        </div>
        <div class="psec">
        <h3>Change Password</h3>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="password">
            <label>Current Password</label>
            <input type="password" name="current" required autocomplete="current-password">
            <div class="row2">
                <div><label>New Password (min. 8 characters)</label><input type="password" name="new" required autocomplete="new-password"></div>
                <div><label>Confirm New Password</label><input type="password" name="confirm" required autocomplete="new-password"></div>
            </div>
            <button class="btn" type="submit" style="margin-top:14px">Change Password</button>
        </form>

        </div>
        <div style="margin-top:26px;padding-top:18px;border-top:1px solid var(--line);display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;align-items:center">
            <?php if ($isAdmin): ?>
                <a class="btn" href="admin.php">Go to Monitoring</a>
            <?php else: ?>
                <a class="btn" href="student-portal.php">My Scholarship Status</a>
            <?php endif; ?>
            <?php if ($me['id'] !== MAIN_ADMIN_ID): ?><button type="button" class="btn red" id="delOpen" style="margin-left:auto">Delete Account</button><?php endif; ?>
        </div>
    </div>
</div>
<div class="crop-overlay" id="delOverlay" role="dialog" aria-modal="true" aria-labelledby="delTitle">
    <div class="crop-box">
        <h3 id="delTitle" style="color:#b3261e">Delete your account?</h3>
        <p class="sub">This permanently deletes your account<?= $isAdmin ? '' : ', your scholarship application and your uploaded documents' ?>. It cannot be undone. Enter your password to confirm.</p>
        <form method="post" onsubmit="return confirm('Are you sure you want to permanently delete your account? This cannot be undone.');">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete_account">
            <input type="password" name="confirm_pw" id="delPw" placeholder="Your password" required autocomplete="current-password">
            <div class="crop-actions">
                <button type="button" class="btn ghost" id="delCancel">Cancel</button>
                <button type="submit" class="btn red" style="margin-left:0">Delete Forever</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var o = document.getElementById('delOverlay'), open = document.getElementById('delOpen'), pw = document.getElementById('delPw');
    function show() { o.classList.add('open'); pw.value = ''; setTimeout(function () { pw.focus(); }, 50); }
    function hide() { o.classList.remove('open'); }
    if (open) open.addEventListener('click', show);
    document.getElementById('delCancel').addEventListener('click', hide);
    o.addEventListener('click', function (e) { if (e.target === o) hide(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
    <?php if ($openDelete): ?>show();<?php endif; ?>
})();
</script>
<div class="crop-overlay" id="cropOverlay" role="dialog" aria-modal="true" aria-labelledby="cropTitle">
    <div class="crop-box">
        <h3 id="cropTitle">Adjust your photo</h3>
        <p class="sub">Drag the photo to move it. Use the slider, the + / &minus; buttons or scroll to zoom.</p>
        <canvas id="cropCanvas" width="320" height="320"></canvas>
        <div class="crop-controls">
            <button type="button" class="btn ghost" id="cropOut" aria-label="Zoom out">&minus;</button>
            <input type="range" id="cropZoom" min="0" max="100" value="0" aria-label="Zoom">
            <button type="button" class="btn ghost" id="cropIn" aria-label="Zoom in">+</button>
            <button type="button" class="btn ghost" id="cropRotate" title="Rotate 90&deg;">&#8635;</button>
        </div>
        <div class="crop-actions">
            <button type="button" class="btn ghost" id="cropCancel">Cancel</button>
            <button type="button" class="btn" id="cropSave">Save Photo</button>
        </div>
    </div>
</div>
<script>
(function () {
    var S = 320, PAD = 14, D = S - 2 * PAD, OUT = 512;
    var overlay = document.getElementById('cropOverlay'), canvas = document.getElementById('cropCanvas'),
        ctx = canvas.getContext('2d'), zoom = document.getElementById('cropZoom'),
        saveBtn = document.getElementById('cropSave'), form = document.getElementById('avatarForm'),
        fileInput = document.getElementById('photoInput'), editBtn = document.getElementById('editCurrent'),
        uploadBtn = document.getElementById('uploadBtn');
    var img = null, objUrl = null, rot = 0, scale = 1, minScale = 1, ox = 0, oy = 0, saving = false;

    uploadBtn.style.display = 'none'; // choosing a photo opens the cropper, which does the upload

    function dims() { return rot % 2 ? [img.naturalHeight, img.naturalWidth] : [img.naturalWidth, img.naturalHeight]; }
    function clamp() {
        var d = dims(), mx = Math.max(0, (d[0] * scale - D) / 2), my = Math.max(0, (d[1] * scale - D) / 2);
        ox = Math.min(mx, Math.max(-mx, ox)); oy = Math.min(my, Math.max(-my, oy));
    }
    function sync() { zoom.value = Math.round(100 * (scale - minScale) / (minScale * 3)); }
    function setScale(s) { scale = Math.min(minScale * 4, Math.max(minScale, s)); clamp(); sync(); draw(); }

    function draw() {
        ctx.fillStyle = '#1c2b3a'; ctx.fillRect(0, 0, S, S);
        ctx.save();
        ctx.translate(S / 2 + ox, S / 2 + oy); ctx.rotate(rot * Math.PI / 2); ctx.scale(scale, scale);
        ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
        ctx.restore();
        ctx.fillStyle = 'rgba(11,46,89,.62)';
        ctx.beginPath(); ctx.rect(0, 0, S, S); ctx.arc(S / 2, S / 2, D / 2, 0, Math.PI * 2, true); ctx.fill('evenodd');
        ctx.lineWidth = 2; ctx.strokeStyle = '#fff';
        ctx.beginPath(); ctx.arc(S / 2, S / 2, D / 2, 0, Math.PI * 2); ctx.stroke();
    }

    function openCropper(src, isObjUrl) {
        var im = new Image();
        im.onload = function () {
            img = im; rot = 0; ox = 0; oy = 0;
            var d = dims(); minScale = D / Math.min(d[0], d[1]); scale = minScale;
            sync(); draw(); overlay.classList.add('open');
        };
        im.onerror = function () { alert('Sorry, that image could not be opened. Please choose a JPG, PNG or WEBP photo.'); fileInput.value = ''; };
        if (objUrl) { URL.revokeObjectURL(objUrl); objUrl = null; }
        if (isObjUrl) objUrl = src;
        im.src = src;
    }
    function closeCropper() { overlay.classList.remove('open'); saving = false; saveBtn.disabled = false; saveBtn.textContent = 'Save Photo'; }

    fileInput.addEventListener('change', function () {
        var f = fileInput.files[0];
        if (f) openCropper(URL.createObjectURL(f), true);
    });
    if (editBtn) editBtn.addEventListener('click', function () { fileInput.value = ''; openCropper(editBtn.dataset.src, false); });

    // Drag to move, pinch to zoom
    var ptrs = {}, pinchD = 0, pinchS = 1;
    function count() { return Object.keys(ptrs).length; }
    function dist() { var k = Object.keys(ptrs); return Math.hypot(ptrs[k[0]].x - ptrs[k[1]].x, ptrs[k[0]].y - ptrs[k[1]].y); }
    canvas.addEventListener('pointerdown', function (e) {
        canvas.setPointerCapture(e.pointerId); ptrs[e.pointerId] = { x: e.clientX, y: e.clientY };
        if (count() === 2) { pinchD = dist(); pinchS = scale; }
    });
    canvas.addEventListener('pointermove', function (e) {
        var p = ptrs[e.pointerId]; if (!p) return;
        var k = S / canvas.getBoundingClientRect().width;
        if (count() === 1) { ox += (e.clientX - p.x) * k; oy += (e.clientY - p.y) * k; clamp(); draw(); }
        p.x = e.clientX; p.y = e.clientY;
        if (count() === 2 && pinchD > 0) setScale(pinchS * dist() / pinchD);
    });
    function endPtr(e) { delete ptrs[e.pointerId]; }
    canvas.addEventListener('pointerup', endPtr); canvas.addEventListener('pointercancel', endPtr);
    canvas.addEventListener('wheel', function (e) { e.preventDefault(); setScale(scale * (e.deltaY < 0 ? 1.08 : 1 / 1.08)); }, { passive: false });

    zoom.addEventListener('input', function () { setScale(minScale + (zoom.value / 100) * minScale * 3); });
    document.getElementById('cropIn').addEventListener('click', function () { setScale(scale * 1.15); });
    document.getElementById('cropOut').addEventListener('click', function () { setScale(scale / 1.15); });
    document.getElementById('cropRotate').addEventListener('click', function () { rot = (rot + 1) % 4; ox = 0; oy = 0; setScale(scale); });

    document.getElementById('cropCancel').addEventListener('click', function () { fileInput.value = ''; closeCropper(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && overlay.classList.contains('open')) { fileInput.value = ''; closeCropper(); } });

    saveBtn.addEventListener('click', function () {
        if (saving || !img) return;
        if (typeof DataTransfer === 'undefined') { alert('Your browser cannot crop photos. Please update it, or upload a square photo.'); return; }
        saving = true; saveBtn.disabled = true; saveBtn.textContent = 'Saving...';
        var out = document.createElement('canvas'); out.width = OUT; out.height = OUT;
        var o = out.getContext('2d'), k = OUT / D;
        o.fillStyle = '#fff'; o.fillRect(0, 0, OUT, OUT);
        o.translate(OUT / 2 + ox * k, OUT / 2 + oy * k); o.rotate(rot * Math.PI / 2); o.scale(scale * k, scale * k);
        o.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
        out.toBlob(function (blob) {
            if (!blob) { alert('Could not process the photo. Please try again.'); closeCropper(); return; }
            var dt = new DataTransfer();
            dt.items.add(new File([blob], 'avatar.jpg', { type: 'image/jpeg' }));
            fileInput.files = dt.files;
            form.submit(); // programmatic submit skips the "required" check, the cropped photo is attached
        }, 'image/jpeg', 0.9);
    });
})();
</script>
</body>
</html>
