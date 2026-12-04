<?php
// JSON API used by the admin Monitoring Registry. Admin only.
require __DIR__ . '/config.php';
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); // mobile networks must never reuse an old answer

$u = current_user();
if (!$u || $u['role'] !== 'admin') { http_response_code(403); echo json_encode(['error' => 'Forbidden']); exit; }

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$pdo = db();

function out($data) { echo json_encode($data); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_check($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    http_response_code(400); out(['error' => 'Bad token']);
}

switch ($action) {
    case 'list':
        $rows = $pdo->query("SELECT a.id, a.status, a.is_new, a.scholarship_type, a.submitted_at, u.full_name, u.avatar, a.user_id
                             FROM applications a JOIN users u ON u.id = a.user_id
                             ORDER BY a.is_new DESC, a.submitted_at DESC")->fetchAll();
        $counts = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
        foreach ($rows as $r) $counts[$r['status']]++;
        out(['applications' => $rows, 'counts' => $counts]);

    case 'get':
        $id = clean_id($_GET['id'] ?? '');
        $st = $pdo->prepare("SELECT a.*, u.full_name, u.email, u.avatar FROM applications a JOIN users u ON u.id = a.user_id WHERE a.id = ?");
        $st->execute([$id]);
        $app = $st->fetch();
        if (!$app) { http_response_code(404); out(['error' => 'Not found']); }
        $d = $pdo->prepare('SELECT id, doc_key, doc_name, status FROM application_documents WHERE application_id = ? ORDER BY id');
        $d->execute([$id]);
        $pdo->prepare('UPDATE applications SET is_new = 0 WHERE id = ?')->execute([$id]);
        out(['application' => $app, 'documents' => $d->fetchAll()]);

    case 'doc_status':
        $allowed = ['Submitted', 'Pending', 'Approved', 'Rejected', 'Missing'];
        $status = $_POST['status'] ?? '';
        if (!in_array($status, $allowed, true)) { http_response_code(422); out(['error' => 'Invalid status']); }
        $pdo->prepare('UPDATE application_documents SET status = ? WHERE id = ?')->execute([$status, clean_id($_POST['doc_id'] ?? '')]);
        out(['ok' => true]);

    case 'app_status':
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['Pending', 'Approved', 'Rejected'], true)) { http_response_code(422); out(['error' => 'Invalid status']); }
        $pdo->prepare('UPDATE applications SET status = ?, is_new = 0 WHERE id = ?')->execute([$status, clean_id($_POST['id'] ?? '')]);
        out(['ok' => true]);

    case 'delete':
        $id = clean_id($_POST['id'] ?? '');
        $f = $pdo->prepare('SELECT file_path FROM application_documents WHERE application_id = ?');
        $f->execute([$id]);
        $files = $f->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM applications WHERE id = ?')->execute([$id]);
        foreach ($files as $file) delete_stored(basename($file));
        out(['ok' => true]);

    // ---- Accounts: main administrator only ----
    case 'accounts':
    case 'account_role':
    case 'account_delete':
        if (!is_main_admin($u)) { http_response_code(403); out(['error' => 'Only the main administrator can manage accounts.']); }
        if ($action === 'accounts') {
            $rows = $pdo->query("SELECT id, full_name, email, role, avatar, created_at FROM users ORDER BY (role = 'admin') DESC, full_name")->fetchAll();
            foreach ($rows as &$r) {
                $r['affiliation'] = email_affiliation($r['email']);
                $r['main']        = $r['id'] === MAIN_ADMIN_ID;
            }
            out(['accounts' => $rows]);
        }
        $id = clean_id($_POST['id'] ?? '');
        if ($id === '' || $id === MAIN_ADMIN_ID || $id === $u['id']) { http_response_code(422); out(['error' => 'That account cannot be changed.']); }
        $st = $pdo->prepare('SELECT email, role, avatar FROM users WHERE id = ?');
        $st->execute([$id]);
        $t = $st->fetch();
        if (!$t) { http_response_code(404); out(['error' => 'Account not found']); }
        if ($action === 'account_role') {
            $role = $_POST['role'] ?? '';
            if (!in_array($role, ['admin', 'student'], true)) { http_response_code(422); out(['error' => 'Invalid role']); }
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
            out(['ok' => true]);
        }
        // account_delete: remove the account, its application and uploaded files
        $f = $pdo->prepare('SELECT d.file_path FROM application_documents d JOIN applications a ON a.id = d.application_id WHERE a.user_id = ?');
        $f->execute([$id]);
        $files = $f->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        foreach ($files as $file) delete_stored(basename($file));
        if (!empty($t['avatar'])) delete_stored(basename($t['avatar']));
        out(['ok' => true]);

    default:
        http_response_code(400);
        out(['error' => 'Unknown action']);
}
