<?php
require __DIR__ . '/config.php';

$next = safe_next();
$u = current_user();
if ($u) { header('Location: ' . ($u['role'] === 'student' ? ($next ?? 'student-portal.php') : home_for($u))); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $error = 'Session expired. Please try again.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass  = $_POST['password'] ?? '';
        $st = db()->prepare('SELECT id, password_hash, role FROM users WHERE email = ?');
        $st->execute([$email]);
        $row = $st->fetch();
        if ($row && password_verify($pass, $row['password_hash'])) {
            login_user($row['id']);
            header('Location: ' . ($row['role'] === 'student' ? ($next ?? 'student-portal.php') : home_for($row)));
            exit;
        }
        $error = 'Incorrect email or password.';
    }
}
$registered = isset($_GET['registered']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php favicon_tag(); ?>
    <title>Login | <?= e(SITE_NAME) ?></title>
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
.auth-body { position: relative; display: grid; place-items: center; padding: 20px; background: #0b2e59; }
/* Background photo, lightly blurred (raise/lower the blur() value to taste) */
.auth-body::before { content: ""; position: fixed; inset: -12px; z-index: -1; background: linear-gradient(rgba(11,46,89,.40), rgba(11,46,89,.40)), url("images/loginregister.jpg") center/cover no-repeat; filter: blur(5px); }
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


/* Show / hide password */
.pw { position: relative; }
.pw input { padding-right: 46px; }
.pw-toggle { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--muted); padding: 6px; display: flex; align-items: center; border-radius: 4px; }
.pw-toggle:hover { color: var(--navy); background: var(--blue-soft); }
.pw-toggle .eye-off { display: none; }
.pw-toggle.on .eye { display: none; }
.pw-toggle.on .eye-off { display: block; }
    </style>
</head>
<body class="auth-body">
    <div class="auth-box">
        <?php brand_logo('auth-logo'); ?>
        <h1><?= e(SITE_NAME) ?></h1>
        <p class="sub">Sign in to apply or check your scholarship status</p>
        <?php if ($next === 'scholarshipapply.php' && !$registered && !$error): ?><div class="alert ok">Please log in first to apply for a scholarship.</div><?php endif; ?>
        <?php if ($registered): ?><div class="alert ok"><?= ($_GET['registered'] ?? '') === 'staff' ? 'Account created. You can log in now, but the Scholarship Officer must accept your account before you get administrator access.' : 'Account created. You can now log in.' ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
        <form method="post" autocomplete="on">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="email" name="email" placeholder="Email" required autofocus>
            <div class="pw"><input type="password" name="password" placeholder="Password" required><button type="button" class="pw-toggle" onclick="togglePw(this)" aria-label="Show password" title="Show / hide password"><svg class="eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></div>
            <button class="btn full" type="submit">Login</button>
        </form>
        <p class="alt">No account yet? <a href="register.php<?= $next ? '?next=' . urlencode($next) : '' ?>">Register</a></p>
    </div>
<script>
function togglePw(btn) {
    var input = btn.parentNode.querySelector('input');
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.classList.toggle('on', show);
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}
</script>
</body>
</html>
