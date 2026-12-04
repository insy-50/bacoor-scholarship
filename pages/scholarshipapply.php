<?php
require __DIR__ . '/config.php';
$user = require_role('student');

$docs = [
    'cor'        => 'Certificate of Registration',
    'cog'        => 'Certificate of Grades',
    'goodMoral'  => 'Certificate of Good Moral',
    'studentId'  => 'Valid School ID',
    'birthCert'  => 'PSA Birth Certificate',
    'income'     => 'Indigency / Income Proof',
    'idPic'      => '2x2 ID Picture',
];
$docLabels = [
    'cor' => 'Certificate of Registration (COR)',
    'cog' => 'Certificate of Grades (COG) / Report Card',
    'goodMoral' => 'Certificate of Good Moral Character',
    'studentId' => 'Valid School ID',
    'birthCert' => 'PSA Birth Certificate',
    'income' => 'Barangay Certificate of Indigency / Proof of Income / ITR',
    'idPic' => '2x2 ID Picture',
];

$programs = ['BS Crim' => 'Bachelor of Science in Criminology', 'BS IT' => 'BS in Information Technology', 'BS CS' => 'BS in Computer Science', 'BS HM' => 'BS in Hospitality Management', 'BS Psych' => 'BS in Psychology', 'BS BM' => 'BS in Business Management'];
$years = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
$sems = ['1st Semester', '2nd Semester'];
$types = ['Academic Scholarship' => 'Academic Scholarship (Merit/GWA based)', 'Financial Assistance Scholarship' => 'Financial Assistance (Indigency/Income based)', 'Athletic Scholarship' => 'Athletic Scholarship', 'Government Scholarship' => 'Government Scholarship (CHED/DOST/UniFAST)', 'Private Organization Scholarship' => 'Private Organization Scholarship'];
$incomes = ['Below ₱10,000 / month (Indigent)', '₱10,000 - ₱20,000 / month', '₱20,001 - ₱40,000 / month', '₱40,001 - ₱60,000 / month', 'Above ₱60,000 / month'];

$st = db()->prepare('SELECT * FROM applications WHERE user_id = ?');
$st->execute([$user['id']]);
$existing = $st->fetch();
$locked = $existing && $existing['status'] === 'Approved';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {
    try {
        if (!csrf_check($_POST['csrf'] ?? null)) throw new RuntimeException('Session expired. Please try again.');

        $f = fn($k) => trim($_POST[$k] ?? '');
        $required = ['birthdate', 'gender', 'contact', 'address', 'monthly_income', 'is_4ps', 'program', 'year_level', 'semester', 'scholarship_type', 'gwa'];
        foreach ($required as $r) if ($f($r) === '') throw new RuntimeException('Please complete all required fields.');
        if (!in_array($f('gender'), ['male', 'female'], true)) throw new RuntimeException('Invalid gender.');
        if (!in_array($f('is_4ps'), ['Yes', 'No'], true)) throw new RuntimeException('Invalid 4Ps option.');
        if (!isset($programs[$f('program')]) || !in_array($f('year_level'), $years, true) || !in_array($f('semester'), $sems, true) || !isset($types[$f('scholarship_type')]) || !in_array($f('monthly_income'), $incomes, true)) {
            throw new RuntimeException('Invalid selection in the form.');
        }

        // Validate uploads first (a new upload is required per document; keep old file if re-submitting without a new one)
        $existingDocs = [];
        if ($existing) {
            $d = db()->prepare('SELECT doc_key, file_path FROM application_documents WHERE application_id = ?');
            $d->execute([$existing['id']]);
            foreach ($d->fetchAll() as $row) $existingDocs[$row['doc_key']] = $row['file_path'];
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $newFiles = [];
        foreach ($docs as $key => $name) {
            $file = $_FILES[$key] ?? null;
            $has = $file && $file['error'] === UPLOAD_ERR_OK;
            if (!$has) {
                if (isset($existingDocs[$key])) continue;
                throw new RuntimeException("Please upload: $name.");
            }
            if ($file['size'] > 4 * 1024 * 1024) throw new RuntimeException("$name must be 4 MB or smaller.");
            $mime = $finfo->file($file['tmp_name']);
            if (!isset($allowed[$mime])) throw new RuntimeException("$name must be a JPG, PNG or WEBP image.");
            $newFiles[$key] = [$file['tmp_name'], $allowed[$mime]];
        }

        $pdo = db();
        $pdo->beginTransaction();
        $vals = [$f('birthdate'), $f('gender'), $f('contact'), $f('address'), $f('father_name'), $f('father_occupation'), $f('mother_name'), $f('mother_occupation'), $f('monthly_income'), $f('is_4ps'), $f('program'), $f('year_level'), $f('semester'), $f('scholarship_type'), $f('gwa')];
        if ($existing) {
            $appId = $existing['id'];
            $pdo->prepare("UPDATE applications SET birthdate=?, gender=?, contact=?, address=?, father_name=?, father_occupation=?, mother_name=?, mother_occupation=?, monthly_income=?, is_4ps=?, program=?, year_level=?, semester=?, scholarship_type=?, gwa=?, status='Pending', is_new=1, submitted_at=NOW() WHERE id=?")
                ->execute([...$vals, $appId]);
        } else {
            $appId = new_id();
            $pdo->prepare("INSERT INTO applications (id, birthdate, gender, contact, address, father_name, father_occupation, mother_name, mother_occupation, monthly_income, is_4ps, program, year_level, semester, scholarship_type, gwa, user_id, status, is_new) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'Pending', 1)")
                ->execute([$appId, ...$vals, $user['id']]);
        }

        $up = $pdo->prepare("INSERT INTO application_documents (id, application_id, doc_key, doc_name, file_path, status) VALUES (?,?,?,?,?, 'Submitted') ON DUPLICATE KEY UPDATE file_path=VALUES(file_path), status='Submitted'");
        $reset = $pdo->prepare("UPDATE application_documents SET status='Submitted' WHERE application_id=? AND doc_key=?");
        $toDelete = [];
        foreach ($docs as $key => $name) {
            if (isset($newFiles[$key])) {
                [$tmp, $ext] = $newFiles[$key];
                $fileName = bin2hex(random_bytes(16)) . '.' . $ext;
                store_file($tmp, $fileName, array_search($ext, $allowed, true) ?: 'image/jpeg');
                if (isset($existingDocs[$key])) $toDelete[] = $existingDocs[$key];
                $up->execute([new_id(), $appId, $key, $name, $fileName]);
            } else {
                $reset->execute([$appId, $key]);
            }
        }
        $pdo->commit();
        foreach ($toDelete as $old) delete_stored(basename($old));

        header('Location: student-portal.php?submitted=1');
        exit;
    } catch (RuntimeException $ex) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $error = $ex->getMessage();
    }
}

$v = fn($k, $d = '') => e($_POST[$k] ?? ($existing[$k] ?? $d));
$sel = fn($k, $val) => (($_POST[$k] ?? ($existing[$k] ?? '')) === $val) ? 'selected' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php favicon_tag(); ?>
    <title>Scholarship Application Form</title>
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


/* Submission notice modal */
.notice-overlay { position: fixed; inset: 0; background: rgba(11,46,89,.55); display: none; align-items: center; justify-content: center; padding: 16px; z-index: 100; }
.notice-overlay.open { display: flex; animation: noticeFade .2s ease; }
.notice-box { max-height: 92vh; overflow-y: auto; background: #fff; width: 100%; max-width: 460px; border-radius: 6px; border-top: 5px solid var(--gold); padding: 26px 24px 22px; box-shadow: 0 12px 36px rgba(0,0,0,.35); animation: noticePop .22s ease; }
.notice-box h3 { color: var(--navy); font-size: 1.3rem; margin: 0 0 10px; padding: 0; border: 0; }
.notice-box p { color: var(--ink); font-size: .92rem; line-height: 1.6; }
.notice-check { display: flex; align-items: flex-start; gap: 10px; margin-top: 16px; padding: 12px; background: var(--blue-soft); border-left: 4px solid var(--blue-mid); border-radius: 4px; font-weight: 600; cursor: pointer; }
.notice-check input { width: 18px; height: 18px; margin-top: 2px; flex: none; accent-color: var(--blue); cursor: pointer; }
.notice-sec { color: var(--navy); font-size: .8rem; font-weight: 800; letter-spacing: .5px; text-transform: uppercase; margin: 16px 0 6px; }
.notice-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; flex-wrap: wrap; }
.alert.warn { background: #fff4e0; color: var(--warn); border: 1px solid #f0d9a8; }
.draftbar { display: none; font-size: .85rem; }
.draftbar.show { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.draftbar button { background: none; border: none; color: inherit; text-decoration: underline; cursor: pointer; font: inherit; font-weight: 700; }
.btn.ghost { background: #fff; color: var(--navy); border: 1.5px solid var(--line); }
.btn.ghost:hover { background: var(--blue-soft); }
.btn:disabled { opacity: .5; cursor: not-allowed; }
.btn:disabled:hover { background: var(--blue); }
@keyframes noticeFade { from { opacity: 0; } to { opacity: 1; } }
@keyframes noticePop { from { transform: translateY(10px) scale(.97); opacity: 0; } to { transform: none; opacity: 1; } }
    </style>
</head>
<body>
<?php public_nav(); ?>
<div class="wrap">
  <div class="panel">
    <h2>Scholarship Application Form</h2>
    <p class="sub">Fill out your academic and family financial background below. Your application goes straight to the Scholarship Office for review.</p>

    <?php if ($locked): ?>
        <div class="alert ok">Your application has been approved. It can no longer be edited.</div>
    <?php endif; ?>
    <?php if ($existing && !$locked): ?>
        <div class="alert ok">You already have an application on file. Re-submitting will replace it and send it back for review.</div>
    <?php endif; ?>
    <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>

    <div class="alert ok draftbar" id="draftBar"></div>
    <form method="post" enctype="multipart/form-data" id="applyForm">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <fieldset <?= $locked ? 'disabled' : '' ?> style="border:0">
        <h3>1. Student Information</h3>
        <label>Full Name</label>
        <input type="text" value="<?= e($user['full_name']) ?>" readonly>
        <label>Email Address</label>
        <input type="email" value="<?= e($user['email']) ?>" readonly>
        <label>Date of Birth</label>
        <input type="date" name="birthdate" value="<?= $v('birthdate') ?>" required>
        <label>Gender</label>
        <select name="gender" required>
            <option value="">-- Select --</option>
            <option value="male" <?= $sel('gender', 'male') ?>>Male</option>
            <option value="female" <?= $sel('gender', 'female') ?>>Female</option>
        </select>
        <label>Contact Number</label>
        <input type="tel" name="contact" value="<?= $v('contact') ?>" placeholder="Contact Number" required>
        <label>Residential Address</label>
        <input type="text" name="address" value="<?= $v('address') ?>" placeholder="Complete Home Address" required>

        <h3>2. Parent / Guardian &amp; Financial Background</h3>
        <label>Father's Name</label>
        <input type="text" name="father_name" value="<?= $v('father_name') ?>" placeholder="Father's full name (or Deceased/N/A)">
        <label>Father's Occupation</label>
        <input type="text" name="father_occupation" value="<?= $v('father_occupation') ?>" placeholder="e.g. Farmer, Driver">
        <label>Mother's Maiden Name</label>
        <input type="text" name="mother_name" value="<?= $v('mother_name') ?>" placeholder="Mother's full maiden name">
        <label>Mother's Occupation</label>
        <input type="text" name="mother_occupation" value="<?= $v('mother_occupation') ?>" placeholder="e.g. Housewife, Vendor">
        <label>Estimated Household Income</label>
        <select name="monthly_income" required>
            <option value="">-- Select Income Range --</option>
            <?php foreach ($incomes as $i): ?><option value="<?= e($i) ?>" <?= $sel('monthly_income', $i) ?>><?= e($i) ?></option><?php endforeach; ?>
        </select>
        <label>Are you a beneficiary of the 4Ps (Pantawid Pamilyang Pilipino Program)?</label>
        <select name="is_4ps" required>
            <option value="">-- Select Option --</option>
            <option value="Yes" <?= $sel('is_4ps', 'Yes') ?>>Yes</option>
            <option value="No" <?= $sel('is_4ps', 'No') ?>>No</option>
        </select>

        <h3>3. Academic &amp; Grant Details</h3>
        <label>Course / Degree Program</label>
        <select name="program" required>
            <option value="">-- Select a Program --</option>
            <?php foreach ($programs as $k => $n): ?><option value="<?= e($k) ?>" <?= $sel('program', $k) ?>><?= e($n) ?></option><?php endforeach; ?>
        </select>
        <label>Year Level</label>
        <select name="year_level" required>
            <option value="">-- Select Year Level --</option>
            <?php foreach ($years as $y): ?><option <?= $sel('year_level', $y) ?>><?= e($y) ?></option><?php endforeach; ?>
        </select>
        <label>Current Semester</label>
        <select name="semester" required>
            <option value="">-- Select Semester --</option>
            <?php foreach ($sems as $s): ?><option <?= $sel('semester', $s) ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
        <label>Scholarship Program Applying For</label>
        <select name="scholarship_type" required>
            <option value="">-- Select Scholarship Type --</option>
            <?php foreach ($types as $k => $n): ?><option value="<?= e($k) ?>" <?= $sel('scholarship_type', $k) ?>><?= e($n) ?></option><?php endforeach; ?>
        </select>
        <label>General Weighted Average (GWA)</label>
        <input type="text" name="gwa" value="<?= $v('gwa') ?>" placeholder="e.g. 1.25 or 95%" required>

        <h3>4. Required Scholarship Documents</h3>
        <p class="sub">JPG, PNG or WEBP images, up to 4 MB each.<?= $existing ? ' Leave a file empty to keep the one already uploaded.' : '' ?></p>
        <?php foreach ($docLabels as $key => $label): ?>
            <div class="docbox">
                <label style="margin-top:0"><?= e($label) ?> *</label>
                <input type="file" name="<?= e($key) ?>" accept="image/jpeg,image/png,image/webp" data-prev="prev_<?= e($key) ?>" <?= $existing ? '' : 'required' ?>>
                <img id="prev_<?= e($key) ?>" class="img-preview" alt="Preview">
            </div>
        <?php endforeach; ?>
        <button class="btn full" type="submit">Submit Scholarship Application</button>
        </fieldset>
    </form>
  </div>
</div>
<script>
document.querySelectorAll('input[type=file][data-prev]').forEach(function (inp) {
    inp.addEventListener('change', function () {
        var img = document.getElementById(inp.dataset.prev), f = inp.files[0];
        if (!f) return;
        var r = new FileReader();
        r.onload = function (e) { img.src = e.target.result; img.style.display = 'block'; };
        r.readAsDataURL(f);
    });
});
</script>
<div class="notice-overlay" id="noticeOverlay" role="dialog" aria-modal="true" aria-labelledby="noticeTitle">
    <div class="notice-box">
        <h3 id="noticeTitle">Notice</h3>
        <p>Before you submit, please make sure that all the information and documents you provided are <b>real, true and correct</b>. Submitting false or falsified information or documents may lead to the rejection or cancellation of your application.</p>
        <label class="notice-check">
            <input type="checkbox" class="notice-cb" id="noticeAgree">
            <span>I agree and certify that all the information and documents I am submitting are real and true.</span>
        </label>

        <div class="notice-sec">Data Privacy Notice</div>
        <p>The personal information and documents you submit (including your family background, income and ID documents) will be collected and used only to evaluate your scholarship application. They will be seen only by authorized personnel of the <?= e(OFFICE_NAME) ?> and handled in accordance with the Data Privacy Act of 2012 (RA 10173).</p>
        <label class="notice-check">
            <input type="checkbox" class="notice-cb" id="noticePrivacy">
            <span>I am aware that my information will be viewed and processed by the <?= e(OFFICE_NAME) ?>, and I consent to this.</span>
        </label>
        <div class="notice-actions">
            <button type="button" class="btn ghost" id="noticeCancel">Cancel</button>
            <button type="button" class="btn" id="noticeConfirm" disabled>Confirm &amp; Submit</button>
        </div>
    </div>
</div>
<script>
(function () {
    var form = document.getElementById('applyForm');
    var overlay = document.getElementById('noticeOverlay');
    var boxes = overlay.querySelectorAll('.notice-cb');
    var confirmBtn = document.getElementById('noticeConfirm');
    var cancelBtn = document.getElementById('noticeCancel');

    function allChecked() { return Array.prototype.every.call(boxes, function (b) { return b.checked; }); }
    function openNotice() { boxes.forEach(function (b) { b.checked = false; }); confirmBtn.disabled = true; overlay.classList.add('open'); }
    function closeNotice() { overlay.classList.remove('open'); }

    // Native required-field checks run first; this only fires when the form is valid.
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        openNotice();
    });
    boxes.forEach(function (b) { b.addEventListener('change', function () { confirmBtn.disabled = !allChecked(); }); });
    confirmBtn.addEventListener('click', function () {
        if (!allChecked()) return;
        closeNotice();
        form.submit(); // programmatic submit skips the handler above
    });
    cancelBtn.addEventListener('click', closeNotice);
    overlay.addEventListener('click', function (ev) { if (ev.target === overlay) closeNotice(); });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') closeNotice(); });
})();
</script>
<script>
// Saved progress: keeps typed answers on this device so a lost connection doesn't wipe the form.
(function () {
    var locked = <?= $locked ? 'true' : 'false' ?>;
    if (locked) return;
    var KEY = 'schol_draft_<?= e($user['id']) ?>';
    var form = document.getElementById('applyForm');
    var bar = document.getElementById('draftBar');
    var overlay = document.getElementById('noticeOverlay');
    var timer = null, savedMsg = '';

    function fields() {
        return Array.prototype.filter.call(form.elements, function (el) {
            return el.name && el.name !== 'csrf' && el.type !== 'file' && el.type !== 'hidden' && el.type !== 'submit' && el.type !== 'button';
        });
    }
    function show(cls, html) {
        bar.className = 'alert ' + cls + ' draftbar show';
        bar.innerHTML = html;
    }
    function refreshBar() {
        if (!navigator.onLine) {
            show('warn', '<span><b>You are offline.</b> You can keep filling in the form &mdash; your progress is saved on this device. Reconnect before submitting.</span>');
        } else if (savedMsg) {
            show('ok', '<span>' + savedMsg + '</span><button type="button" id="clearDraft">Clear saved draft</button>');
            document.getElementById('clearDraft').onclick = clearDraft;
        } else {
            bar.className = 'alert ok draftbar';
        }
    }
    function save() {
        try {
            var data = {};
            fields().forEach(function (el) { data[el.name] = el.value; });
            localStorage.setItem(KEY, JSON.stringify({ t: Date.now(), d: data }));
            savedMsg = 'Progress saved on this device at ' + new Date().toLocaleTimeString() + '. Document photos are not saved &mdash; re-select them if you leave this page.';
            refreshBar();
        } catch (e) {}
    }
    function clearDraft() {
        try { localStorage.removeItem(KEY); } catch (e) {}
        savedMsg = '';
        refreshBar();
    }
    function restore() {
        try {
            var raw = localStorage.getItem(KEY);
            if (!raw) return;
            var obj = JSON.parse(raw), n = 0;
            fields().forEach(function (el) {
                if (obj.d && obj.d[el.name] !== undefined && obj.d[el.name] !== '') { el.value = obj.d[el.name]; n++; }
            });
            if (n) savedMsg = 'We restored your saved progress from ' + new Date(obj.t).toLocaleString() + '. Please re-select your document photos.';
        } catch (e) {}
    }

    restore();
    refreshBar();
    ['input', 'change'].forEach(function (evt) {
        form.addEventListener(evt, function () { clearTimeout(timer); timer = setTimeout(save, 400); });
    });
    window.addEventListener('pagehide', save);
    window.addEventListener('online', refreshBar);
    window.addEventListener('offline', refreshBar);

    // Block submitting while offline so the browser never throws the form away on an error page.
    form.addEventListener('submit', function (ev) {
        if (!navigator.onLine) {
            ev.preventDefault(); ev.stopImmediatePropagation();
            save();
            show('warn', '<span><b>No internet connection.</b> Your progress is saved on this device. Reconnect, then tap Submit again.</span>');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }, true);
    overlay.addEventListener('click', function (ev) {
        if (ev.target.id === 'noticeConfirm' && !navigator.onLine) {
            ev.stopPropagation();
            overlay.classList.remove('open');
            save();
            show('warn', '<span><b>No internet connection.</b> Your progress is saved on this device. Reconnect, then tap Submit again.</span>');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }, true);
})();
</script>
<script>
// Shrinks big phone photos before sending (saves mobile data, and stays under the host's upload size limit).
(function () {
    var MAX = 1600, pending = 0, btn = document.querySelector('#applyForm button[type=submit]');
    function busy(d) { pending += d; if (btn) { btn.disabled = pending > 0; } }
    document.querySelectorAll('input[type=file][data-prev]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var f = inp.files[0];
            if (!f || !/^image\/(jpeg|png|webp)$/.test(f.type) || typeof DataTransfer === 'undefined') return;
            busy(1);
            var url = URL.createObjectURL(f), im = new Image();
            im.onload = function () {
                var s = Math.min(1, MAX / Math.max(im.naturalWidth, im.naturalHeight));
                var c = document.createElement('canvas');
                c.width = Math.round(im.naturalWidth * s); c.height = Math.round(im.naturalHeight * s);
                var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(im, 0, 0, c.width, c.height);
                c.toBlob(function (b) {
                    URL.revokeObjectURL(url);
                    if (b && b.size < f.size) {
                        var dt = new DataTransfer();
                        dt.items.add(new File([b], f.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                        inp.files = dt.files;
                    }
                    busy(-1);
                }, 'image/jpeg', 0.8);
            };
            im.onerror = function () { URL.revokeObjectURL(url); busy(-1); };
            im.src = url;
        });
    });
})();
</script>
</body>
</html>
