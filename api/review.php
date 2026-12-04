<?php
require __DIR__ . '/config.php';
$user = require_role('student');

$st = db()->prepare('SELECT * FROM applications WHERE user_id = ?');
$st->execute([$user['id']]);
$app = $st->fetch();
if (!$app) { header('Location: scholarshipapply.php'); exit; }

$d = db()->prepare('SELECT id, doc_name, status FROM application_documents WHERE application_id = ? ORDER BY id');
$d->execute([$app['id']]);
$docs = $d->fetchAll();

$programs = ['BS Crim' => 'Bachelor of Science in Criminology', 'BS IT' => 'BS in Information Technology', 'BS CS' => 'BS in Computer Science', 'BS HM' => 'BS in Hospitality Management', 'BS Psych' => 'BS in Psychology', 'BS BM' => 'BS in Business Management'];
$programName = $programs[$app['program']] ?? $app['program'];
$val = fn($v) => ($v === null || trim((string)$v) === '') ? '—' : $v;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php favicon_tag(); ?>
    <title>Review Application | <?= e(SITE_NAME) ?></title>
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

    
.rv-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 12px; margin-top: 6px; }
.thumb { width: 90px; height: 66px; object-fit: cover; border: 1px solid var(--line); border-radius: 4px; background: #fff; padding: 2px; cursor: zoom-in; }
.lightbox { position: fixed; inset: 0; background: rgba(11,46,89,.85); display: none; align-items: center; justify-content: center; z-index: 99; cursor: zoom-out; }
.lightbox.open { display: flex; }
.lightbox img { max-width: 92vw; max-height: 90vh; border: 6px solid #fff; border-radius: 4px; }
.topline { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
    </style>
</head>
<body>
<?php public_nav(); ?>
<div class="wrap">
    <div class="panel">
        <div class="topline">
            <h2>Review Application</h2>
            <span class="status-badge <?= strtolower($app['status']) ?>"><?= e(strtoupper($app['status'])) ?></span>
        </div>
        <p class="sub">This is what you submitted on <?= e(date('F j, Y, g:i A', strtotime($app['submitted_at']))) ?>.</p>

        <h3>1. Student Information</h3>
        <div class="rv-grid">
            <div class="cell"><span>Full Name</span><div><?= e($user['full_name']) ?></div></div>
            <div class="cell"><span>Email</span><div><?= e($user['email']) ?></div></div>
            <div class="cell"><span>Date of Birth</span><div><?= e(date('F j, Y', strtotime($app['birthdate']))) ?></div></div>
            <div class="cell"><span>Gender</span><div><?= e(ucfirst($app['gender'])) ?></div></div>
            <div class="cell"><span>Contact Number</span><div><?= e($app['contact']) ?></div></div>
            <div class="cell"><span>Residential Address</span><div><?= e($app['address']) ?></div></div>
        </div>

        <h3>2. Parent / Guardian &amp; Financial Background</h3>
        <div class="rv-grid">
            <div class="cell"><span>Father's Name</span><div><?= e($val($app['father_name'])) ?></div></div>
            <div class="cell"><span>Father's Occupation</span><div><?= e($val($app['father_occupation'])) ?></div></div>
            <div class="cell"><span>Mother's Maiden Name</span><div><?= e($val($app['mother_name'])) ?></div></div>
            <div class="cell"><span>Mother's Occupation</span><div><?= e($val($app['mother_occupation'])) ?></div></div>
            <div class="cell"><span>Household Income</span><div><?= e($app['monthly_income']) ?></div></div>
            <div class="cell"><span>4Ps Beneficiary</span><div><?= e($app['is_4ps']) ?></div></div>
        </div>

        <h3>3. Academic &amp; Grant Details</h3>
        <div class="rv-grid">
            <div class="cell"><span>Degree Program</span><div><?= e($programName) ?></div></div>
            <div class="cell"><span>Year Level</span><div><?= e($app['year_level']) ?></div></div>
            <div class="cell"><span>Semester</span><div><?= e($app['semester']) ?></div></div>
            <div class="cell"><span>Scholarship Applied For</span><div><?= e($app['scholarship_type']) ?></div></div>
            <div class="cell"><span>GWA</span><div><?= e($app['gwa']) ?></div></div>
        </div>

        <h3>4. Submitted Documents</h3>
        <p class="sub">Click a picture to enlarge it.</p>
        <table class="tbl">
            <thead><tr><th>Document</th><th>File</th><th>Verification Status</th></tr></thead>
            <tbody>
            <?php foreach ($docs as $doc): ?>
                <tr>
                    <td><?= e($doc['doc_name']) ?></td>
                    <td><img class="thumb" src="file.php?id=<?= e($doc['id']) ?>" alt="<?= e($doc['doc_name']) ?>" onclick="openBox(this.src)"></td>
                    <td class="st-<?= e($doc['status']) ?>"><?= e($doc['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--line);display:flex;gap:10px;flex-wrap:wrap">
            <a class="btn" href="student-portal.php">&larr; Back to My Status</a>
            <?php if ($app['status'] !== 'Approved'): ?>
                <a class="btn gold" href="scholarshipapply.php">Edit &amp; Re-submit</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="lightbox" id="lightbox" onclick="this.classList.remove('open')"><img id="lightImg" alt="Document"></div>
<script>
function openBox(src) {
    document.getElementById('lightImg').src = src;
    document.getElementById('lightbox').classList.add('open');
}
</script>
</body>
</html>