<?php
require __DIR__ . '/config.php';
$admin = require_role('admin');
$isMain = is_main_admin($admin);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php favicon_tag(); ?>
    <title>Scholarship Registry | <?= e(SITE_NAME) ?></title>
    <meta name="csrf" content="<?= e(csrf_token()) ?>">
    <style>
        /* Records-office registry: paper, ink, filing tabs and rubber stamps */
        :root {
            --paper: #f4efe3;
            --paper-dark: #e6dfcd;
            --card: #fbf8f0;
            --ink: #14233a;
            --navy: #0f2a4f;
            --blue: #234e8a;
            --rule: #c9bfa6;
            --stamp-ok: #1f6b3d;
            --stamp-bad: #a1262b;
            --stamp-wait: #8a5a10;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Georgia, 'Times New Roman', serif; background: var(--paper-dark); color: var(--ink); min-height: 100vh; }


        /* Top bar: identical to the Index and the other pages (Segoe UI), only the blue bar is shared */
        .topnav, .nav-menu { font-family: 'Segoe UI', Arial, sans-serif; --navy: #0b2e59; --gold: #f2c230; --blue-soft: #e8f0fa; --blue-mid: #2f6db5; }
        .topnav { background: #0b2e59; border-bottom: 4px solid #f2c230; padding: 12px 28px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; position: sticky; top: 0; z-index: 50; }
        .brand { display: flex; align-items: center; gap: 12px; color: #fff; font-weight: 700; font-size: 1.1rem; }
        .brand small { display: block; font-weight: 400; font-size: .75rem; color: #b9cbe6; }
        .nav-logo.seal { margin: 0; }
        img.nav-logo { height: 46px; width: auto; max-width: 120px; object-fit: contain; }
        .topnav ul { list-style: none; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin: 0; padding: 0; }
        .topnav a { color: #dbe7f7; text-decoration: none; font-size: .9rem; padding: 8px 12px; border-radius: 4px; }
        .topnav a:hover, .topnav a.on { background: rgba(255,255,255,.12); color: #fff; }

        /* Letterhead (no longer used) */
        .letterhead { background: var(--navy); color: #fff; padding: 14px 28px; display: flex; justify-content: space-between; align-items: center; border-bottom: 6px double #c9a227; flex-wrap: wrap; gap: 10px; }
        .letterhead h1 { font-size: 1.25rem; letter-spacing: .5px; }
        .letterhead small { display: block; font-style: italic; color: #b8c8e2; font-size: .8rem; margin-top: 2px; }
        .letterhead .who { font-size: .85rem; color: #d7e2f3; }
        .letterhead a { color: #f2d36b; margin-left: 14px; text-decoration: none; font-weight: bold; }

        .lh-brand { display: flex; align-items: center; gap: 14px; }
        img.lh-logo { height: 46px; width: auto; max-width: 120px; object-fit: contain; }
        .seal.lh-logo { width: 46px; height: 46px; border-radius: 50%; background: #fff; color: var(--navy); display: grid; place-items: center; font-size: .7rem; font-weight: 800; border: 3px solid #c9a227; font-family: 'Segoe UI', Arial, sans-serif; }
        .tally { display: flex; gap: 0; background: var(--paper); border-bottom: 1px solid var(--rule); }
        .tally div { flex: 1; text-align: center; padding: 10px 6px; border-right: 1px solid var(--rule); font-size: .8rem; text-transform: uppercase; letter-spacing: 1px; color: #5b5a52; }
        .tally b { display: block; font-size: 1.5rem; color: var(--navy); letter-spacing: 0; }

        .shell { display: grid; grid-template-columns: 330px 1fr; min-height: calc(100vh - 125px); }

        /* Docket (list of index cards) */
        .docket { background: var(--paper); border-right: 1px solid var(--rule); padding: 16px 14px; overflow-y: auto; }
        .docket h2 { font-size: .75rem; text-transform: uppercase; letter-spacing: 2px; color: #6b6a60; margin-bottom: 10px; }
        .filters { display: flex; gap: 4px; margin-bottom: 12px; flex-wrap: wrap; }
        .filters button { font: inherit; font-size: .75rem; padding: 4px 10px; border: 1px solid var(--rule); background: var(--card); color: var(--ink); cursor: pointer; border-radius: 12px 12px 0 0; }
        .filters button.on { background: var(--navy); color: #fff; border-color: var(--navy); }
        .pfp { width: 40px; height: 40px; border-radius: 50%; background: var(--navy); color: #fff; display: grid; place-items: center; font-weight: bold; font-family: 'Segoe UI', Arial, sans-serif; border: 2px solid #c9a227; overflow: hidden; flex: none; user-select: none; }
        .pfp img { width: 100%; height: 100%; object-fit: cover; -webkit-user-drag: none; }
        .pfp.big { width: 72px; height: 72px; font-size: 1.8rem; border-width: 3px; }
        .index-card .pfp { position: absolute; left: 10px; top: 10px; }
        .index-card { padding-left: 62px !important; min-height: 62px; }
        .index-card { background: var(--card); border: 1px solid var(--rule); border-left: 5px solid var(--blue); padding: 10px 12px; margin-bottom: 8px; cursor: pointer; position: relative; box-shadow: 1px 2px 0 rgba(0,0,0,.06); }
        .index-card:hover { background: #fff; }
        .index-card.active { border-left-color: #c9a227; background: #fff; box-shadow: 2px 3px 0 rgba(15,42,79,.25); }
        .index-card strong { display: block; font-size: .98rem; }
        .index-card span { font-size: .78rem; color: #6b6a60; font-style: italic; }
        .index-card .mini { position: absolute; right: 10px; top: 10px; font-size: .62rem; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; padding: 1px 6px; border: 1.5px solid currentColor; transform: rotate(-4deg); }
        .mini.Pending { color: var(--stamp-wait); } .mini.Approved { color: var(--stamp-ok); } .mini.Rejected { color: var(--stamp-bad); }
        .new-dot { display: inline-block; background: var(--stamp-bad); color: #fff; font-size: .6rem; font-style: normal; padding: 1px 5px; margin-left: 6px; letter-spacing: 1px; vertical-align: middle; }
        .empty { color: #7a7968; font-style: italic; padding: 20px 4px; }

        /* Case file */
        .desk { padding: 28px 34px; overflow-y: auto; }
        .placeholder { text-align: center; margin-top: 110px; color: #6b6a60; font-style: italic; }
        .folder-tab { display: inline-block; background: var(--card); border: 1px solid var(--rule); border-bottom: none; padding: 6px 20px; font-size: .75rem; text-transform: uppercase; letter-spacing: 2px; color: var(--blue); border-radius: 8px 8px 0 0; }
        .folder { background: var(--card); border: 1px solid var(--rule); padding: 28px 30px 32px; position: relative; box-shadow: 3px 4px 0 rgba(0,0,0,.08); }
        .folder h2 { font-size: 1.6rem; color: var(--navy); }
        .folder .email { color: #6b6a60; font-style: italic; margin-bottom: 18px; }
        .stamp { position: absolute; right: 28px; top: 24px; font-size: 1.3rem; font-weight: bold; text-transform: uppercase; letter-spacing: 3px; padding: 4px 14px; border: 3px double currentColor; transform: rotate(-7deg); opacity: .85; }
        .stamp.Pending { color: var(--stamp-wait); } .stamp.Approved { color: var(--stamp-ok); } .stamp.Rejected { color: var(--stamp-bad); }

        .ledger { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0 26px; margin-bottom: 8px; }
        .ledger .f { padding: 8px 0; border-bottom: 1px dotted var(--rule); }
        .ledger .f span { display: block; font-size: .66rem; text-transform: uppercase; letter-spacing: 1.5px; color: #7a7968; }
        .ledger .f div { font-size: .98rem; margin-top: 2px; word-break: break-word; }
        .section-title { font-size: .8rem; text-transform: uppercase; letter-spacing: 2px; color: var(--blue); margin: 24px 0 8px; padding-bottom: 4px; border-bottom: 2px solid var(--navy); }

        table.docs { width: 100%; border-collapse: collapse; }
        table.docs th { text-align: left; font-size: .68rem; text-transform: uppercase; letter-spacing: 1.5px; color: #7a7968; padding: 6px 8px; border-bottom: 1px solid var(--navy); }
        table.docs td { padding: 8px; border-bottom: 1px solid var(--rule); vertical-align: middle; }
        table.docs img { width: 74px; height: 54px; object-fit: cover; border: 1px solid var(--rule); padding: 2px; background: #fff; cursor: zoom-in; }
        table.docs select { font: inherit; font-size: .85rem; padding: 4px 6px; border: 1px solid var(--rule); background: #fff; }
        .saved { color: var(--stamp-ok); font-size: .75rem; margin-left: 6px; opacity: 0; transition: opacity .3s; }
        .saved.show { opacity: 1; }

        .actions { margin-top: 26px; padding-top: 18px; border-top: 1px solid var(--rule); display: flex; gap: 10px; flex-wrap: wrap; }
        .act { font: inherit; font-weight: bold; letter-spacing: .5px; padding: 10px 20px; border: 2px solid; background: transparent; cursor: pointer; text-transform: uppercase; font-size: .8rem; }
        .act.ok { color: var(--stamp-ok); border-color: var(--stamp-ok); } .act.ok:hover { background: var(--stamp-ok); color: #fff; }
        .act.bad { color: var(--stamp-bad); border-color: var(--stamp-bad); } .act.bad:hover { background: var(--stamp-bad); color: #fff; }
        .act.neutral { color: #6b6a60; border-color: #6b6a60; margin-left: auto; } .act.neutral:hover { background: #6b6a60; color: #fff; }

        .lightbox { position: fixed; inset: 0; background: rgba(15,30,50,.85); display: none; align-items: center; justify-content: center; z-index: 99; cursor: zoom-out; }
        .lightbox.open { display: flex; }
        .lightbox img { max-width: 92vw; max-height: 90vh; border: 8px solid #fff; }

        /* Accounts (main administrator only) */
        .accounts { padding: 28px 34px; max-width: 1000px; margin: 0 auto; }
        .accounts h2 { color: var(--navy); font-size: 1.5rem; }
        .accounts .note { color: #6b6a60; font-style: italic; margin: 4px 0 16px; font-size: .9rem; }
        table.acc { width: 100%; border-collapse: collapse; background: var(--card); border: 1px solid var(--rule); }
        table.acc th { text-align: left; font-size: .68rem; text-transform: uppercase; letter-spacing: 1.5px; color: #7a7968; padding: 8px; border-bottom: 1px solid var(--navy); }
        table.acc td { padding: 9px 8px; border-bottom: 1px solid var(--rule); font-size: .92rem; vertical-align: middle; }
        .tag { display: inline-block; font-size: .65rem; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; padding: 1px 7px; border: 1.5px solid currentColor; }
        .tag.main { color: #8a5a10; } .tag.admin { color: var(--blue); } .tag.student { color: #6b6a60; }
        .mini-act { font: inherit; font-size: .72rem; font-weight: bold; text-transform: uppercase; letter-spacing: .5px; padding: 5px 10px; border: 1.5px solid; background: transparent; cursor: pointer; margin-right: 4px; }
        .mini-act.ok { background: var(--stamp-ok); color: #fff; border-color: var(--stamp-ok); box-shadow: 0 0 0 3px rgba(31,107,61,.18); } .mini-act.ok:hover { background: #17512e; border-color: #17512e; }
        .mini-act.bad { color: var(--stamp-bad); border-color: var(--stamp-bad); } .mini-act.bad:hover { background: var(--stamp-bad); color: #fff; }
        .mini-act.neutral { color: #6b6a60; border-color: #6b6a60; } .mini-act.neutral:hover { background: #6b6a60; color: #fff; }
        .acc-wrap { overflow-x: auto; }
        .cf-overlay { position: fixed; inset: 0; background: rgba(8,20,38,.62); display: none; align-items: center; justify-content: center; padding: 16px; z-index: 200; }
        .cf-overlay.open { display: flex; }
        .confirm-box { background: var(--card); width: 100%; max-width: 440px; border: 1px solid var(--rule); border-top: 5px solid #c9a227; padding: 24px 24px 20px; box-shadow: 4px 6px 0 rgba(0,0,0,.25); }
        .confirm-box h3 { color: var(--navy); font-size: 1.25rem; margin-bottom: 8px; }
        .confirm-box .who { font-weight: bold; margin-top: 10px; }
        .confirm-box .who small { display: block; font-weight: normal; color: #7a7968; }
        .confirm-box .warn { margin-top: 12px; padding: 10px 12px; border-left: 4px solid var(--stamp-wait); background: rgba(138,90,16,.1); font-size: .9rem; line-height: 1.5; }
        .confirm-box .btns { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; flex-wrap: wrap; }
        @media (max-width: 860px) {
            .accounts { padding: 16px; }
            .shell { grid-template-columns: 1fr; }
            .docket { border-right: 0; border-bottom: 1px solid var(--rule); max-height: 260px; }
            .ledger { grid-template-columns: 1fr 1fr; }
            .desk { padding: 16px; }
            .stamp { position: static; display: inline-block; margin-bottom: 10px; }
        }
    </style>
</head>
<body class="adm">
    <?php public_nav('admin', true); ?>

    <?php if ($isMain): ?>
    <section class="accounts" id="accountsView" style="display:none">
        <h2>Accounts</h2>
        <p class="note">Only you, the main administrator, see this. Accept a person as Admin or return them to Student. Accepted admins can review applications but cannot see Accounts.</p>
        <div class="acc-wrap"><table class="acc">
            <thead><tr><th>Name</th><th>E-mail</th><th>E-mail type</th><th>Role</th><th>Action</th></tr></thead>
            <tbody id="accRows"></tbody>
        </table></div>
    </section>
    <?php endif; ?>

    <div class="tally" id="tallyBar">
        <div><b id="tPending">0</b>Awaiting review</div>
        <div><b id="tApproved">0</b>Approved</div>
        <div><b id="tRejected">0</b>Rejected</div>
    </div>

    <div class="shell" id="shellView">
        <aside class="docket">
            <h2>Docket &mdash; <span id="count">0</span> on file</h2>
            <div class="filters" id="filters">
                <button data-f="all" class="on">All</button>
                <button data-f="Pending">Pending</button>
                <button data-f="Approved">Approved</button>
                <button data-f="Rejected">Rejected</button>
            </div>
            <div id="docket"></div>
        </aside>

        <main class="desk">
            <div id="placeholder" class="placeholder">Select a file from the docket to review its requirements.</div>
            <div id="caseFile" style="display:none">
                <div class="folder-tab">Case File</div>
                <div class="folder">
                    <div class="stamp" id="stamp"></div>
                    <div style="display:flex;align-items:center;gap:16px;margin-bottom:18px;padding-right:150px">
                        <div class="pfp big" id="vPfp"></div>
                        <div>
                            <h2 id="vName"></h2>
                            <div class="email" id="vEmail" style="margin-bottom:0"></div>
                        </div>
                    </div>

                    <div class="section-title" style="margin-top:0">Applicant Record</div>
                    <div class="ledger" id="ledger"></div>

                    <div class="section-title">Document Checklist</div>
                    <table class="docs">
                        <thead><tr><th>Document</th><th>Scan</th><th>Verification</th></tr></thead>
                        <tbody id="docRows"></tbody>
                    </table>

                    <div class="actions">
                        <button class="act ok" onclick="setStatus('Approved')">Approve Grant</button>
                        <button class="act bad" onclick="setStatus('Rejected')">Reject Application</button>
                        <button class="act neutral" onclick="removeRecord()">Remove Record</button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="cf-overlay" id="cfOverlay" role="dialog" aria-modal="true" aria-labelledby="cfTitle">
        <div class="confirm-box">
            <h3 id="cfTitle"></h3>
            <p id="cfText"></p>
            <div class="who" id="cfWho"></div>
            <div class="warn" id="cfWarn"></div>
            <div class="btns">
                <button type="button" class="act neutral" id="cfNo" style="margin-left:0">Cancel</button>
                <button type="button" class="act ok" id="cfYes"></button>
            </div>
        </div>
    </div>

    <div class="lightbox" id="lightbox" onclick="this.classList.remove('open')"><img id="lightImg" alt="Document"></div>

<script>
const CSRF = document.querySelector('meta[name=csrf]').content;
let list = [], filter = 'all', activeId = null;

let busy = 0; // while a change is being saved, the 20-second refresh must not overwrite what is on screen
async function api(action, data) {
    const opts = data
        ? { method: 'POST', cache: 'no-store', headers: { 'X-CSRF-Token': CSRF }, body: new URLSearchParams({ action, ...data }) }
        : { cache: 'no-store' };
    try {
        const res = await fetch('api.php?action=' + action + (!data && arguments[2] ? arguments[2] : '') + (data ? '' : '&_=' + Date.now()), opts);
        if (res.status === 403) { location.href = 'login.php'; return; }
        return await res.json();
    } catch (e) {
        return { error: 'Network problem. Please try again.' };
    }
}
// Applicant's profile picture, or their first initial when they have none
function pfp(a, big) {
    const d = el('div', 'pfp' + (big ? ' big' : ''));
    const uid = a.user_id;
    if (a.avatar && uid) {
        const i = document.createElement('img');
        i.src = 'avatar.php?u=' + encodeURIComponent(uid) + '&v=' + encodeURIComponent(a.avatar);
        i.alt = ''; i.draggable = false;
        i.onerror = () => { d.textContent = (a.full_name || '?').charAt(0).toUpperCase(); i.remove(); };
        d.appendChild(i);
    } else { d.textContent = (a.full_name || '?').charAt(0).toUpperCase(); }
    return d;
}
function recount() {
    ['Pending', 'Approved', 'Rejected'].forEach(s => { document.getElementById('t' + s).textContent = list.filter(a => a.status === s).length; });
    document.getElementById('count').textContent = list.length;
}

function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
}

async function loadList() {
    if (busy) return;
    const d = await api('list');
    if (!d || d.error || busy) return;
    list = d.applications;
    document.getElementById('tPending').textContent = d.counts.Pending;
    document.getElementById('tApproved').textContent = d.counts.Approved;
    document.getElementById('tRejected').textContent = d.counts.Rejected;
    document.getElementById('count').textContent = list.length;
    renderList();
}

function renderList() {
    const box = document.getElementById('docket');
    box.replaceChildren();
    const shown = list.filter(a => filter === 'all' || a.status === filter);
    if (!shown.length) { box.appendChild(el('div', 'empty', 'No files to show.')); }
    shown.forEach(a => {
        const c = el('div', 'index-card' + (a.id == activeId ? ' active' : ''));
        c.appendChild(pfp(a, false));
        const s = el('strong', '', a.full_name);
        if (a.is_new == 1) s.appendChild(el('em', 'new-dot', 'NEW'));
        c.appendChild(s);
        c.appendChild(el('span', '', a.scholarship_type));
        c.appendChild(el('div', 'mini ' + a.status, a.status));
        c.onclick = () => openCase(a.id);
        box.appendChild(c);
    });
}

async function openCase(id) {
    activeId = id;
    const d = await api('get', null, '&id=' + id);
    if (!d || d.error) return;
    const a = d.application;
    document.getElementById('placeholder').style.display = 'none';
    document.getElementById('caseFile').style.display = 'block';
    document.getElementById('vName').textContent = a.full_name;
    document.getElementById('vPfp').replaceWith(Object.assign(pfp(a, true), { id: 'vPfp' }));
    document.getElementById('vEmail').textContent = a.email;
    const stamp = document.getElementById('stamp');
    stamp.textContent = a.status; stamp.className = 'stamp ' + a.status;

    const fields = [
        ['Program / Year', a.program + ' (' + a.year_level + ')'], ['Semester', a.semester], ['Scholarship Grant', a.scholarship_type],
        ['GWA', a.gwa], ['Date of Birth', a.birthdate], ['Gender', a.gender],
        ['Contact', a.contact], ['Address', a.address], ['Household Income', a.monthly_income],
        ['4Ps Beneficiary', a.is_4ps], ['Father', [a.father_name, a.father_occupation].filter(Boolean).join(' / ') || '—'], ['Mother', [a.mother_name, a.mother_occupation].filter(Boolean).join(' / ') || '—'],
        ['Submitted', a.submitted_at]
    ];
    const ledger = document.getElementById('ledger');
    ledger.replaceChildren();
    fields.forEach(([k, v]) => { const f = el('div', 'f'); f.appendChild(el('span', '', k)); f.appendChild(el('div', '', v)); ledger.appendChild(f); });

    const rows = document.getElementById('docRows');
    rows.replaceChildren();
    d.documents.forEach(doc => {
        const tr = document.createElement('tr');
        tr.appendChild(el('td', '', doc.doc_name));
        const tdImg = document.createElement('td');
        const img = document.createElement('img');
        img.src = 'file.php?id=' + doc.id; img.alt = doc.doc_name;
        img.onclick = () => { document.getElementById('lightImg').src = img.src; document.getElementById('lightbox').classList.add('open'); };
        tdImg.appendChild(img); tr.appendChild(tdImg);
        const tdSel = document.createElement('td');
        const sel = document.createElement('select');
        ['Submitted', 'Pending', 'Approved', 'Rejected', 'Missing'].forEach(s => { const o = el('option', '', s); o.value = s; if (s === doc.status) o.selected = true; sel.appendChild(o); });
        const saved = el('span', 'saved', 'saved');
        sel.onchange = async () => { await api('doc_status', { doc_id: doc.id, status: sel.value }); saved.classList.add('show'); setTimeout(() => saved.classList.remove('show'), 1200); };
        tdSel.appendChild(sel); tdSel.appendChild(saved); tr.appendChild(tdSel);
        rows.appendChild(tr);
    });
    loadList();
}

async function setStatus(status) {
    if (!activeId) return;
    if (!confirm(status === 'Approved' ? 'Approve this scholarship grant?' : 'Reject this application?')) return;
    // Show the result on screen straight away, then save it; undo if saving fails
    const id = activeId, a = list.find(x => x.id == id), prev = a ? a.status : null;
    const stamp = document.getElementById('stamp');
    if (a) { a.status = status; a.is_new = 0; renderList(); recount(); }
    stamp.textContent = status; stamp.className = 'stamp ' + status;
    busy++;
    const r = await api('app_status', { id, status });
    busy--;
    if (!r || r.error) {
        if (a) { a.status = prev; renderList(); recount(); }
        if (prev) { stamp.textContent = prev; stamp.className = 'stamp ' + prev; }
        alert((r && r.error) || 'Could not save. Please try again.');
        return;
    }
    loadList();
}

async function removeRecord() {
    if (!activeId || !confirm('Permanently remove this record and its uploaded documents?')) return;
    const id = activeId;
    list = list.filter(a => a.id != id); // remove it from the screen immediately
    activeId = null;
    document.getElementById('caseFile').style.display = 'none';
    document.getElementById('placeholder').style.display = 'block';
    renderList(); recount();
    busy++;
    const r = await api('delete', { id });
    busy--;
    if (r && r.error) alert(r.error);
    loadList(); // re-sync with the server (brings the record back if the delete failed)
}

document.getElementById('filters').addEventListener('click', e => {
    if (e.target.tagName !== 'BUTTON') return;
    filter = e.target.dataset.f;
    document.querySelectorAll('#filters button').forEach(b => b.classList.toggle('on', b === e.target));
    renderList();
});

<?php if ($isMain): ?>
const ME = <?= json_encode($admin['id']) ?>;
let accOpen = false;
async function loadAccounts() {
    const d = await api('accounts');
    if (!d || d.error) { alert(d && d.error || 'Could not load accounts.'); return; }
    const body = document.getElementById('accRows');
    body.replaceChildren();
    d.accounts.forEach(a => {
        const tr = document.createElement('tr');
        const tdN = document.createElement('td');
        const nm = el('div', '');
        nm.style.cssText = 'display:flex;align-items:center;gap:10px';
        nm.appendChild(pfp({ full_name: a.full_name, avatar: a.avatar, user_id: a.id }, false));
        nm.appendChild(el('span', '', a.full_name));
        tdN.appendChild(nm); tr.appendChild(tdN);
        tr.appendChild(el('td', '', a.email));
        tr.appendChild(el('td', '', a.affiliation));
        const tdR = document.createElement('td');
        tdR.appendChild(el('span', 'tag ' + (a.main ? 'main' : a.role), a.main ? 'Main Admin' : (a.role === 'admin' ? 'Admin' : 'Student')));
        tr.appendChild(tdR);
        const tdA = document.createElement('td');
        if (!a.main && a.id !== ME) {
            if (a.role === 'student') {
                const b = el('button', 'mini-act ok', 'Accept as Admin');
                b.onclick = () => changeRole(a, 'admin');
                tdA.appendChild(b);
            } else {
                const b = el('button', 'mini-act neutral', 'Remove Admin');
                b.onclick = () => changeRole(a, 'student');
                tdA.appendChild(b);
            }
            const del = el('button', 'mini-act bad', 'Delete');
            del.onclick = () => deleteAccount(a);
            tdA.appendChild(del);
        } else { tdA.textContent = '—'; }
        tr.appendChild(tdA);
        body.appendChild(tr);
    });
}
// In-page confirmation box (returns true when the officer presses the confirm button)
function askConfirm(o) {
    return new Promise(resolve => {
        const ov = document.getElementById('cfOverlay'), yes = document.getElementById('cfYes'), no = document.getElementById('cfNo');
        document.getElementById('cfTitle').textContent = o.title;
        document.getElementById('cfText').textContent = o.text || '';
        const who = document.getElementById('cfWho'); who.replaceChildren();
        if (o.name) { who.appendChild(document.createTextNode(o.name)); who.appendChild(el('small', '', o.email || '')); }
        const warn = document.getElementById('cfWarn'); warn.textContent = o.warn || ''; warn.style.display = o.warn ? 'block' : 'none';
        yes.textContent = o.okLabel; yes.className = 'act ' + (o.danger ? 'bad' : 'ok');
        function done(v) { ov.classList.remove('open'); yes.onclick = no.onclick = ov.onclick = null; document.removeEventListener('keydown', key); resolve(v); }
        function key(e) { if (e.key === 'Escape') done(false); }
        yes.onclick = () => done(true); no.onclick = () => done(false);
        ov.onclick = e => { if (e.target === ov) done(false); };
        document.addEventListener('keydown', key);
        ov.classList.add('open'); no.focus();
    });
}
async function changeRole(a, role) {
    const ok = await askConfirm(role === 'admin'
        ? { title: 'Accept as Admin?', text: 'You are about to give this person administrator access.', name: a.full_name, email: a.email,
            warn: 'Admins can see every applicant\'s private information (IDs, address, family income) and can approve, reject or delete applications. Only continue if you know this person. Accepting turns their Student account into an Admin account.', okLabel: 'Yes, Accept as Admin' }
        : { title: 'Remove Admin access?', text: 'This person will go back to a Student account and lose access to the registry.', name: a.full_name, email: a.email, okLabel: 'Yes, Remove Admin', danger: true });
    if (!ok) return;
    const r = await api('account_role', { id: a.id, role });
    if (r && r.error) alert(r.error);
    loadAccounts();
}
async function deleteAccount(a) {
    const ok = await askConfirm({ title: 'Delete this account?', text: 'The account, any application they filed and their uploaded documents will be permanently deleted.', name: a.full_name, email: a.email, okLabel: 'Yes, Delete', danger: true });
    if (!ok) return;
    const r = await api('account_delete', { id: a.id });
    if (r && r.error) alert(r.error);
    loadAccounts(); loadList();
}
function showAccounts(open) {
    accOpen = open;
    document.getElementById('accountsView').style.display = open ? 'block' : 'none';
    document.getElementById('tallyBar').style.display = open ? 'none' : '';
    document.getElementById('shellView').style.display = open ? 'none' : '';
    document.getElementById('accLink').classList.toggle('on', open);
    document.getElementById('monLink').classList.toggle('on', !open);
    if (open) loadAccounts();
}
document.getElementById('accLink').addEventListener('click', e => { e.preventDefault(); showAccounts(true); history.replaceState(null, '', '#accounts'); });
document.getElementById('monLink').addEventListener('click', e => { e.preventDefault(); showAccounts(false); history.replaceState(null, '', location.pathname); });
if (location.hash === '#accounts') showAccounts(true);
<?php endif; ?>

loadList();
setInterval(loadList, 20000); // new submissions appear on the docket automatically
</script>
</body>
</html>