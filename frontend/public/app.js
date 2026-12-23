'use strict';

// Chỉ sửa hằng này nếu ApiController::add() dùng tên trường khác 'paths' (vd: 'files' hoặc 'path').
const ADD_PATHS_FIELD = 'paths';
const LOG_PAGE = 20;
const STATUS_LIST_CAP = 100;
const FULL_HASH_RE = /^[a-f0-9]{40}$|^[a-f0-9]{64}$/i;
const NOT_COMMITTED_RE = /^0+$/;

const $ = (id) => document.getElementById(id);

let repoCwd = null;
let stagedCount = 0;
let identityReady = false;
let historyCommits = [];
let logLoaded = 0;
let logLoadedOnce = false;
let explorerFiles = [];
let explorerLoadedOnce = false;
const expandedDirs = new Set();
let selectedFile = null;
let activeCommit = null;
let codeMode = 'code';
let pendingRestore = null;
let lastStatusDetail = '';

let repoSeq = 0;
let statusSeq = 0;
let logSeq = 0;
let diffSeq = 0;
let codeSeq = 0;
let explorerSeq = 0;

async function api(url, body) {
    const options = body === undefined ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    };
    const res = await fetch(url, options);
    let data;
    try {
        data = await res.json();
    } catch {
        throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
    }
    if (!data.ok) {
        const detail = data.stderr ? `${data.error}\n${data.stderr.trim()}` : (data.error || `HTTP ${res.status}`);
        throw new Error(detail);
    }
    return data;
}

function setStatus(kind, message, detail = '') {
    const dot = $('status-dot');
    dot.className = 'status-dot' + (kind === 'ok' ? '' : ' ' + kind);
    const firstLine = String(message || '').split('\n')[0];
    $('status-text').textContent = firstLine;
    lastStatusDetail = detail || (String(message || '').includes('\n') ? String(message) : '');
    $('status-detail-btn').hidden = !lastStatusDetail;
}

function showMsg(el, text) {
    el.textContent = text;
    el.hidden = false;
}

function hideMsg(el) {
    el.hidden = true;
    el.textContent = '';
}

function bindBackdropClose(dialog) {
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog) dialog.close();
    });
}

const themeBtn = $('toggle-theme');
function syncThemeButton() {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    themeBtn.textContent = isLight ? '🌙 Dark' : '☀️ Light';
}
themeBtn.addEventListener('click', () => {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    if (isLight) {
        document.documentElement.removeAttribute('data-theme');
        try { localStorage.setItem('git-gui-theme', 'dark'); } catch {}
    } else {
        document.documentElement.setAttribute('data-theme', 'light');
        try { localStorage.setItem('git-gui-theme', 'light'); } catch {}
    }
    syncThemeButton();
});
syncThemeButton();

const sideTabBtns = document.querySelectorAll('[data-side-tab]');
const mainTabBtns = document.querySelectorAll('[data-main-tab]');

function switchSideTab(name) {
    sideTabBtns.forEach((btn) => {
        const active = btn.dataset.sideTab === name;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', String(active));
    });
    $('side-changes').classList.toggle('is-hidden', name !== 'changes');
    $('side-history').classList.toggle('is-hidden', name !== 'history');
    $('side-explorer').classList.toggle('is-hidden', name !== 'explorer');

    if (repoCwd === null) return;
    if (name === 'history' && !logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message));
    }
    if (name === 'explorer' && !explorerLoadedOnce) {
        loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message));
    }
}

function switchMainTab(name) {
    mainTabBtns.forEach((btn) => {
        const active = btn.dataset.mainTab === name;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', String(active));
    });
    $('view-diff').classList.toggle('is-hidden', name !== 'diff');
    $('view-code').classList.toggle('is-hidden', name !== 'code');
    $('view-restore').classList.toggle('is-hidden', name !== 'restore');

    if (name === 'restore' && repoCwd !== null && !logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message));
    }
}

sideTabBtns.forEach((btn) => btn.addEventListener('click', () => switchSideTab(btn.dataset.sideTab)));
mainTabBtns.forEach((btn) => btn.addEventListener('click', () => switchMainTab(btn.dataset.mainTab)));

['repo-modal', 'browser', 'restore-dialog', 'status-detail-dialog'].forEach((id) => bindBackdropClose($(id)));
$('open-meta').addEventListener('click', () => $('repo-modal').showModal());
$('repo-modal-close').addEventListener('click', () => $('repo-modal').close());
$('status-detail-btn').addEventListener('click', () => {
    $('status-detail-text').textContent = lastStatusDetail;
    $('status-detail-dialog').showModal();
});
$('status-detail-close').addEventListener('click', () => $('status-detail-dialog').close());

function resetRepoViews() {
    stagedCount = 0;
    historyCommits = [];
    logLoaded = 0;
    logLoadedOnce = false;
    explorerFiles = [];
    explorerLoadedOnce = false;
    expandedDirs.clear();
    selectedFile = null;
    activeCommit = null;

    $('log-list').replaceChildren();
    $('log-empty').hidden = true;
    $('log-more').hidden = true;
    hideMsg($('log-error'));

    $('explorer-tree').replaceChildren();
    $('explorer-count').textContent = '';
    $('explorer-empty').hidden = true;
    $('explorer-filter').value = '';
    hideMsg($('explorer-error'));

    $('diff-files').replaceChildren();
    $('diff-output').replaceChildren();
    $('diff-output').hidden = true;
    $('diff-summary').textContent = 'Chọn một tệp ở Changes, một commit ở History, hoặc bấm Xem diff.';
    $('diff-commit-bar').hidden = true;
    $('diff-path').value = '';
    hideMsg($('diff-error'));

    $('code-file').value = '';
    $('code-body').replaceChildren();
    $('blame-body').replaceChildren();
    $('code-output').hidden = true;
    $('blame-table').hidden = true;
    $('code-meta').textContent = 'Chọn một tệp trong Explorer hoặc nhập đường dẫn rồi bấm Tải.';
    hideMsg($('code-error'));

    $('restore-hash').value = '';
    $('restore-file').value = '';
    syncRestoreCommitSelect();
    hideMsg($('restore-result'));
    hideMsg($('restore-error'));
    hideMsg($('commit-result'));
}

async function loadCheck() {
    const seq = ++repoSeq;
    hideMsg($('init-result'));
    setStatus('busy', 'Đang kiểm tra repository…');

    const cwd = $('cwd').value.trim();
    const res = await fetch('/api/check' + (cwd ? '?cwd=' + encodeURIComponent(cwd) : ''));
    let data;
    try {
        data = await res.json();
    } catch {
        throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
    }
    if (seq !== repoSeq) return;

    if (data.allowedRoots) {
        $('roots').textContent = 'Thư mục được phép: ' + data.allowedRoots.join(', ');
    }
    if (!data.ok) {
        setStatus('error', data.error || 'Không kiểm tra được thư mục.', data.stderr || '');
        throw new Error(data.error || 'Không kiểm tra được thư mục.');
    }

    const infoTable = $('info');
    infoTable.replaceChildren();
    const rows = {
        'Đường dẫn git': data.gitPath,
        'Phiên bản': data.version,
        'Thư mục': data.cwd,
        'Là repo git?': data.isRepository ? 'Có' : 'Không',
    };
    for (const [label, value] of Object.entries(rows)) {
        const tr = infoTable.insertRow();
        const th = document.createElement('th');
        th.textContent = label;
        tr.appendChild(th);
        tr.insertCell().textContent = value;
    }
    infoTable.hidden = false;
    $('init').dataset.cwd = data.cwd;
    $('status-repo').textContent = data.cwd;
    $('modal-init-hint').hidden = data.isRepository;

    if (!data.isRepository) {
        repoCwd = null;
        resetRepoViews();
        $('workspace').hidden = true;
        $('not-repo-card').hidden = false;
        $('not-repo-path').textContent = data.cwd;
        $('status-branch').textContent = '';
        await loadIdentity();
        setStatus('warn', `Thư mục chưa phải git repo: ${data.cwd}`);
        return;
    }

    const changedRepo = repoCwd !== data.cwd;
    repoCwd = data.cwd;
    $('not-repo-card').hidden = true;
    $('workspace').hidden = false;

    if (changedRepo) {
        resetRepoViews();
    }
    await loadCommitState();
    if (seq !== repoSeq) return;

    if (explorerLoadedOnce) {
        loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message));
    }
    if (logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message));
    }
    setStatus('ok', `Đã mở repo: ${data.cwd}`);
}

$('pick').addEventListener('submit', (e) => {
    e.preventDefault();
    loadCheck().catch((err) => {
        setStatus('error', err.message);
        $('repo-modal').showModal();
    });
});

$('init').addEventListener('click', async () => {
    const btn = $('init');
    const initResult = $('init-result');
    hideMsg(initResult);
    initResult.className = 'msg-ok';
    btn.disabled = true;
    setStatus('busy', 'Đang khởi tạo repository…');
    try {
        const data = await api('/api/init', {
            cwd: btn.dataset.cwd,
            addAll: $('init-add').checked,
        });
        await loadCheck();
        let message = `Đã tạo repo tại ${data.init.path}.`;
        if (data.add?.error) {
            message += ` Nhưng git add lỗi: ${data.add.error}${data.add.stderr ? '\n' + data.add.stderr : ''}`;
            initResult.className = 'msg-error';
            setStatus('warn', 'Đã init repo nhưng git add gặp lỗi.', message);
        } else if (data.add) {
            const files = data.add.staged;
            message += files.length === 0
                ? ' Thư mục chưa có file nào để add.'
                : ` Đã add ${files.length} file.`;
            setStatus('ok', message);
        } else {
            setStatus('ok', message);
        }
        showMsg(initResult, message);
    } catch (e) {
        setStatus('error', e.message);
        initResult.className = 'msg-error';
        showMsg(initResult, e.message);
    } finally {
        btn.disabled = false;
    }
});

const browser = $('browser');
let browseCurrent = null;
let browseParent = null;

async function browse(path) {
    hideMsg($('browse-error'));
    const data = await api('/api/browse' + (path ? '?path=' + encodeURIComponent(path) : ''));
    const listing = data.browse;
    browseCurrent = listing.path;
    browseParent = listing.parent;
    $('browse-path').textContent = listing.path ?? '(các thư mục được phép)';
    $('browse-up').disabled = listing.path === null;
    $('browse-choose').disabled = listing.path === null;

    const list = $('browse-list');
    list.replaceChildren();
    if (listing.entries.length === 0) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.style.padding = '8px 10px';
        li.textContent = '(không có thư mục con)';
        list.appendChild(li);
    }
    for (const entry of listing.entries) {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = '📁 ' + entry.name + (entry.isRepository ? '  (repo)' : '');
        btn.addEventListener('click', () => browse(entry.path).catch((e) => showMsg($('browse-error'), e.message)));
        li.appendChild(btn);
        list.appendChild(li);
    }
    if (listing.truncated) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.style.padding = '6px 10px';
        li.textContent = '… còn nữa, chỉ hiện 1000 thư mục đầu.';
        list.appendChild(li);
    }
}

async function openWebBrowser(start) {
    browser.showModal();
    try {
        await browse(start);
    } catch {
        await browse(null).catch((e) => showMsg($('browse-error'), e.message));
    }
}

$('browse-open').addEventListener('click', async () => {
    const start = $('cwd').value.trim() || $('init').dataset.cwd || '';
    const browseBtn = $('browse-open');
    const originalText = browseBtn.textContent;
    browseBtn.disabled = true;
    $('check-submit').disabled = true;
    browseBtn.textContent = 'Đang mở…';
    setStatus('busy', 'Đang mở hộp thoại chọn thư mục…');

    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start }),
        });

        let data;
        try {
            data = await res.json();
        } catch {
            if ([200, 404, 405, 501].includes(res.status)) {
                await openWebBrowser(start);
                setStatus('ok', 'Đang dùng hộp thoại duyệt thư mục trên web.');
                return;
            }
            throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
        }

        if (data.ok) {
            if (data.folder) {
                $('cwd').value = data.folder;
                await loadCheck();
            } else {
                setStatus('ok', 'Đã huỷ chọn thư mục.');
            }
            return;
        }

        if (data.unsupported || [404, 405, 501].includes(res.status)) {
            await openWebBrowser(start);
            setStatus('ok', 'Đang dùng hộp thoại duyệt thư mục trên web.');
            return;
        }

        setStatus('error', data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
    } catch (e) {
        setStatus('error', e.message);
    } finally {
        browseBtn.disabled = false;
        $('check-submit').disabled = false;
        browseBtn.textContent = originalText;
    }
});

$('browse-up').addEventListener('click', () => browse(browseParent).catch((e) => showMsg($('browse-error'), e.message)));
$('browse-close').addEventListener('click', () => browser.close());
$('browse-choose').addEventListener('click', () => {
    if (browseCurrent === null) return;
    $('cwd').value = browseCurrent;
    browser.close();
    loadCheck().catch((e) => setStatus('error', e.message));
});

function showIdentity(identity) {
    identityReady = Boolean(identity.configured);
    $('identity-name').value = identity.name ?? '';
    $('identity-email').value = identity.email ?? '';
    $('identity-badge').hidden = identityReady;

    const statusEl = $('identity-status');
    if (identityReady) {
        statusEl.textContent = `Đã cấu hình: ${identity.name} <${identity.email}>`;
        statusEl.className = 'muted';
    } else {
        statusEl.textContent = 'Chưa cấu hình user.name / user.email. Cần lưu trước khi commit.';
        statusEl.className = 'warn-text';
    }
}

async function loadIdentity() {
    hideMsg($('identity-error'));
    const q = repoCwd ? '?cwd=' + encodeURIComponent(repoCwd) : '';
    const { identity } = await api('/api/identity' + q);
    showIdentity(identity);
}

$('identity').addEventListener('submit', async (e) => {
    e.preventDefault();
    hideMsg($('identity-error'));
    try {
        const { identity } = await api('/api/identity', {
            name: $('identity-name').value.trim(),
            email: $('identity-email').value.trim(),
        });
        showIdentity(identity);
        updateCommitButton();
        setStatus('ok', `Đã lưu danh tính: ${identity.name} <${identity.email}>`);
    } catch (err) {
        showMsg($('identity-error'), err.message);
        setStatus('error', err.message);
    }
});

function renderStatusGroup(listId, countId, files, kind, emptyText) {
    const ul = $(listId);
    ul.replaceChildren();
    $(countId).textContent = String(files.length);

    if (files.length === 0) {
        const li = document.createElement('li');
        li.className = 'file-row empty-row';
        li.textContent = emptyText;
        ul.appendChild(li);
        return;
    }

    const tagMap = {
        conflicted: ['!', 'st-conflicted'],
        staged: ['S', 'st-staged'],
        unstaged: ['M', 'st-unstaged'],
        untracked: ['?', 'st-untracked'],
    };
    const [symbol, tagClass] = tagMap[kind];

    for (const path of files.slice(0, STATUS_LIST_CAP)) {
        const li = document.createElement('li');
        li.className = 'file-row' + (selectedFile === path ? ' selected' : '');

        const tag = document.createElement('span');
        tag.className = 'st-tag ' + tagClass;
        tag.textContent = symbol;
        li.appendChild(tag);

        const link = document.createElement('button');
        link.type = 'button';
        link.className = 'file-link';
        link.textContent = path;
        link.title = path;
        link.addEventListener('click', () => {
            selectedFile = path;
            if (kind === 'untracked') {
                openCodeView(path, 'code');
            } else {
                const mode = kind === 'staged' ? 'staged' : 'worktree';
                openDiff(mode, { path });
            }
        });
        li.appendChild(link);

        if (kind === 'unstaged' || kind === 'untracked') {
            const stageBtn = document.createElement('button');
            stageBtn.type = 'button';
            stageBtn.className = 'row-act';
            stageBtn.textContent = '+';
            stageBtn.title = 'Stage tệp này';
            stageBtn.addEventListener('click', () => stageFile(path, stageBtn));
            li.appendChild(stageBtn);
        }

        if (kind !== 'untracked') {
            const blameBtn = document.createElement('button');
            blameBtn.type = 'button';
            blameBtn.className = 'row-act';
            blameBtn.textContent = 'B';
            blameBtn.title = 'Xem Blame';
            blameBtn.addEventListener('click', () => openCodeView(path, 'blame'));
            li.appendChild(blameBtn);
        }

        ul.appendChild(li);
    }

    if (files.length > STATUS_LIST_CAP) {
        const li = document.createElement('li');
        li.className = 'file-row empty-row';
        li.textContent = `… và ${files.length - STATUS_LIST_CAP} tệp khác`;
        ul.appendChild(li);
    }
}

async function loadCommitState() {
    if (repoCwd === null) return;
    const seq = ++statusSeq;
    const targetCwd = repoCwd;
    const q = '?cwd=' + encodeURIComponent(targetCwd);

    const [{ status }, { identity }] = await Promise.all([
        api('/api/status' + q),
        api('/api/identity' + q),
    ]);
    if (seq !== statusSeq || repoCwd !== targetCwd) return;

    showIdentity(identity);

    const staged = Array.isArray(status.staged) ? status.staged : [];
    const unstaged = Array.isArray(status.unstaged) ? status.unstaged : [];
    const untracked = Array.isArray(status.untracked) ? status.untracked : [];
    const conflicted = Array.isArray(status.conflicted)
        ? status.conflicted
        : (Array.isArray(status.conflicts) ? status.conflicts : []);

    stagedCount = staged.length;
    const totalChanges = staged.length + unstaged.length + untracked.length + conflicted.length;
    const branchLabel = status.branch ?? '(detached HEAD)';

    $('badge-changes').textContent = String(totalChanges);
    $('commit-branch').textContent = branchLabel;
    $('status-branch').textContent = branchLabel;
    $('commit-counts').textContent = `${staged.length} staged · ${unstaged.length} sửa · ${untracked.length} mới`
        + (conflicted.length > 0 ? ` · ${conflicted.length} xung đột` : '');

    $('group-conflicted').hidden = conflicted.length === 0;
    renderStatusGroup('list-conflicted', 'count-conflicted', conflicted, 'conflicted', '');
    renderStatusGroup('list-staged', 'count-staged', staged, 'staged', 'Chưa có tệp nào được stage.');
    renderStatusGroup('list-unstaged', 'count-unstaged', unstaged, 'unstaged', 'Không có thay đổi chưa stage.');
    renderStatusGroup('list-untracked', 'count-untracked', untracked, 'untracked', 'Không có tệp mới chưa theo dõi.');

    $('add-all').disabled = (unstaged.length + untracked.length + conflicted.length) === 0;
    $('commit').textContent = status.branch ? `Commit to ${status.branch}` : 'Commit';
    updateCommitButton();
}

function updateCommitButton() {
    let hint = '';
    if (!identityReady) hint = 'Cần lưu Name & Email trong ⚙ Cấu hình Repo.';
    else if (stagedCount === 0) hint = 'Chưa có tệp nào được stage.';
    else if ($('commit-message').value.trim() === '') hint = 'Nhập nội dung commit.';
    $('commit').disabled = hint !== '';
    $('commit-hint').textContent = hint;
}

async function stageFile(path, triggerBtn) {
    if (repoCwd === null || !path) return;
    if (triggerBtn) triggerBtn.disabled = true;
    setStatus('busy', `Đang stage ${path}…`);
    try {
        await api('/api/add', { cwd: repoCwd, [ADD_PATHS_FIELD]: [path] });
        await loadCommitState();
        setStatus('ok', `Đã stage ${path}.`);
    } catch (e) {
        setStatus('error', `Stage lỗi (${path}): ${e.message}`, e.message);
        if (triggerBtn) triggerBtn.disabled = false;
    }
}

$('commit-message').addEventListener('input', updateCommitButton);
$('commit-message').addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && !$('commit').disabled) {
        e.preventDefault();
        $('commit').click();
    }
});

$('status-refresh').addEventListener('click', () => {
    loadCommitState().then(() => setStatus('ok', 'Đã làm mới trạng thái.')).catch((e) => setStatus('error', e.message));
});

$('add-all').addEventListener('click', async () => {
    const btn = $('add-all');
    const result = $('commit-result');
    hideMsg(result);
    btn.disabled = true;
    setStatus('busy', 'Đang chạy git add . …');
    try {
        await api('/api/add', { cwd: repoCwd, all: true });
        await loadCommitState();
        setStatus('ok', 'Đã stage tất cả thay đổi.');
    } catch (e) {
        result.className = 'msg-error';
        showMsg(result, e.message);
        setStatus('error', e.message);
        btn.disabled = false;
    }
});

$('commit').addEventListener('click', async () => {
    const result = $('commit-result');
    hideMsg(result);
    $('commit').disabled = true;
    setStatus('busy', 'Đang tạo commit…');
    try {
        const { commit } = await api('/api/commit', {
            cwd: repoCwd,
            message: $('commit-message').value,
        });
        $('commit-message').value = '';
        result.className = 'msg-ok';
        showMsg(result, `Đã commit ${commit.shortHash}\n${commit.output}`);
        setStatus('ok', `Đã commit ${commit.shortHash}.`);
        await loadCommitState();
        if (logLoadedOnce) await loadLog(true);
        if (explorerLoadedOnce) await loadExplorerList();
    } catch (e) {
        result.className = 'msg-error';
        showMsg(result, e.message);
        setStatus('error', e.message);
        updateCommitButton();
    }
});

function syncRestoreCommitSelect() {
    const sel = $('restore-commit-select');
    const current = sel.value;
    sel.replaceChildren();
    const def = document.createElement('option');
    def.value = '';
    def.textContent = historyCommits.length === 0 ? '— Chưa tải lịch sử commit —' : '— Chọn commit đã tải —';
    sel.appendChild(def);
    for (const c of historyCommits) {
        const opt = document.createElement('option');
        opt.value = c.hash;
        opt.textContent = `${c.shortHash} — ${c.subject}`;
        sel.appendChild(opt);
    }
    if (current && historyCommits.some((c) => c.hash === current)) {
        sel.value = current;
    }
}

async function loadLog(reset) {
    if (repoCwd === null) return;
    const seq = ++logSeq;
    const targetCwd = repoCwd;
    hideMsg($('log-error'));

    if (reset) {
        logLoaded = 0;
        historyCommits = [];
        $('log-list').replaceChildren();
    }

    const q = `?cwd=${encodeURIComponent(targetCwd)}&limit=${LOG_PAGE}&skip=${logLoaded}`;
    const { commits } = await api('/api/log' + q);
    if (seq !== logSeq || repoCwd !== targetCwd) return;

    logLoadedOnce = true;
    const list = $('log-list');
    for (const c of commits) {
        historyCommits.push(c);
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'log-card' + (activeCommit?.hash === c.hash ? ' active' : '');
        card.dataset.hash = c.hash;
        card.title = `${c.hash}${c.body ? '\n\n' + c.body : ''}`;

        const top = document.createElement('div');
        top.className = 'log-card-top';
        const hash = document.createElement('span');
        hash.className = 'hash-chip';
        hash.textContent = c.shortHash;
        const subject = document.createElement('span');
        subject.className = 'log-subject';
        subject.textContent = c.subject;
        top.append(hash, subject);

        const meta = document.createElement('div');
        meta.className = 'log-meta';
        meta.textContent = `${c.author} · ${new Date(c.date).toLocaleString('vi-VN')}`;

        card.append(top, meta);
        card.addEventListener('click', () => {
            activeCommit = c;
            document.querySelectorAll('.log-card').forEach((el) => {
                el.classList.toggle('active', el.dataset.hash === c.hash);
            });
            openDiff('commit', { to: c.hash, path: '' });
        });
        list.appendChild(card);
    }

    logLoaded += commits.length;
    $('log-empty').hidden = logLoaded !== 0;
    $('log-more').hidden = commits.length < LOG_PAGE;
    syncRestoreCommitSelect();
}

$('history-refresh').addEventListener('click', () => {
    loadLog(true).then(() => setStatus('ok', 'Đã tải lại lịch sử commit.')).catch((e) => {
        showMsg($('log-error'), e.message);
        setStatus('error', e.message);
    });
});
$('log-more').addEventListener('click', async () => {
    $('log-more').disabled = true;
    await loadLog(false).catch((e) => showMsg($('log-error'), e.message));
    $('log-more').disabled = false;
});

function buildFileTree(paths) {
    const root = { dirs: new Map(), files: [] };
    for (const fullPath of paths) {
        const parts = fullPath.split('/');
        let node = root;
        for (let i = 0; i < parts.length - 1; i++) {
            const name = parts[i];
            if (!node.dirs.has(name)) {
                node.dirs.set(name, { dirs: new Map(), files: [], path: parts.slice(0, i + 1).join('/') });
            }
            node = node.dirs.get(name);
        }
        node.files.push({ name: parts[parts.length - 1], path: fullPath });
    }
    return root;
}

function countNodeFiles(node) {
    let n = node.files.length;
    for (const sub of node.dirs.values()) n += countNodeFiles(sub);
    return n;
}

function renderTreeNode(container, node, depth) {
    const sortedDirs = [...node.dirs.entries()].sort((a, b) => a[0].localeCompare(b[0], 'vi'));
    for (const [name, sub] of sortedDirs) {
        const isOpen = expandedDirs.has(sub.path);
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'tree-btn dir';
        btn.style.paddingLeft = `${6 + depth * 12}px`;

        const arrow = document.createElement('span');
        arrow.className = 'tree-arrow';
        arrow.textContent = isOpen ? '▾' : '▸';
        const label = document.createElement('span');
        label.className = 'tree-name';
        label.textContent = name;
        const count = document.createElement('span');
        count.className = 'tree-count';
        count.textContent = String(countNodeFiles(sub));

        btn.append(arrow, label, count);
        btn.addEventListener('click', () => {
            if (expandedDirs.has(sub.path)) expandedDirs.delete(sub.path);
            else expandedDirs.add(sub.path);
            renderExplorer();
        });
        li.appendChild(btn);
        container.appendChild(li);

        if (isOpen) {
            renderTreeNode(container, sub, depth + 1);
        }
    }

    const sortedFiles = [...node.files].sort((a, b) => a.name.localeCompare(b.name, 'vi'));
    for (const file of sortedFiles) {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'tree-btn' + (selectedFile === file.path ? ' selected' : '');
        btn.style.paddingLeft = `${18 + depth * 12}px`;
        btn.title = file.path;
        const label = document.createElement('span');
        label.className = 'tree-name';
        label.textContent = file.name;
        btn.appendChild(label);
        btn.addEventListener('click', () => {
            selectedFile = file.path;
            renderExplorer();
            openCodeView(file.path, 'code');
        });
        li.appendChild(btn);
        container.appendChild(li);
    }
}

function renderExplorer() {
    const query = $('explorer-filter').value.trim().toLowerCase();
    const ul = $('explorer-tree');
    ul.replaceChildren();

    if (query) {
        const matches = explorerFiles.filter((p) => p.toLowerCase().includes(query));
        $('explorer-count').textContent = `${matches.length} / ${explorerFiles.length} tệp`;
        $('explorer-empty').hidden = matches.length !== 0;
        for (const path of matches.slice(0, 300)) {
            const li = document.createElement('li');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'tree-btn' + (selectedFile === path ? ' selected' : '');
            btn.title = path;
            const label = document.createElement('span');
            label.className = 'tree-name';
            label.textContent = path;
            btn.appendChild(label);
            btn.addEventListener('click', () => {
                selectedFile = path;
                renderExplorer();
                openCodeView(path, 'code');
            });
            li.appendChild(btn);
            ul.appendChild(li);
        }
        return;
    }

    $('explorer-count').textContent = `${explorerFiles.length} tệp trong repo`;
    $('explorer-empty').hidden = explorerFiles.length !== 0;
    const tree = buildFileTree(explorerFiles);
    renderTreeNode(ul, tree, 0);
}

async function loadExplorerList() {
    if (repoCwd === null) return;
    const seq = ++explorerSeq;
    const targetCwd = repoCwd;
    hideMsg($('explorer-error'));
    $('explorer-count').textContent = 'Đang tải danh sách tệp…';

    const { files } = await api('/api/explorer?cwd=' + encodeURIComponent(targetCwd));
    if (seq !== explorerSeq || repoCwd !== targetCwd) return;

    explorerLoadedOnce = true;
    explorerFiles = Array.isArray(files) ? files : [];
    renderExplorer();
}

$('explorer-filter').addEventListener('input', renderExplorer);
$('explorer-refresh').addEventListener('click', () => {
    loadExplorerList().then(() => setStatus('ok', 'Đã làm mới Explorer.')).catch((e) => {
        showMsg($('explorer-error'), e.message);
        setStatus('error', e.message);
    });
});

const DIFF_RULES = [
    ['diff --git', 'diff-line-file'],
    ['+++', 'diff-line-meta'],
    ['---', 'diff-line-meta'],
    ['index ', 'diff-line-meta'],
    ['new file mode', 'diff-line-meta'],
    ['deleted file mode', 'diff-line-meta'],
    ['rename ', 'diff-line-meta'],
    ['similarity index', 'diff-line-meta'],
    ['@@', 'diff-line-hunk'],
    ['+', 'diff-line-add'],
    ['-', 'diff-line-del'],
];

function syncDiffInputs() {
    const mode = $('diff-mode').value;
    $('diff-from-wrap').hidden = mode !== 'commits';
    $('diff-to-wrap').hidden = mode !== 'commit' && mode !== 'commits';
    $('diff-to-label').textContent = mode === 'commit' ? 'Commit:' : 'Đến (B):';
}

function updateDiffCommitBanner() {
    const mode = $('diff-mode').value;
    const to = $('diff-to').value.trim();
    if (mode !== 'commit' || !to) {
        $('diff-commit-bar').hidden = true;
        return;
    }
    const meta = $('diff-commit-meta');
    if (activeCommit && activeCommit.hash.toLowerCase() === to.toLowerCase()) {
        meta.textContent = `${activeCommit.shortHash} — ${activeCommit.subject} (${activeCommit.author})`;
    } else {
        meta.textContent = `Commit: ${to}`;
    }
    $('diff-commit-bar').hidden = false;
}

function renderDiff(diff) {
    const filesEl = $('diff-files');
    const outEl = $('diff-output');
    filesEl.replaceChildren();
    outEl.replaceChildren();

    const files = Array.isArray(diff.files) ? diff.files : [];
    const adds = files.reduce((n, f) => n + f.additions, 0);
    const dels = files.reduce((n, f) => n + f.deletions, 0);
    $('diff-summary').textContent = files.length === 0
        ? 'Không có thay đổi nào.'
        : `${files.length} tệp thay đổi · +${adds} dòng · -${dels} dòng`;

    for (const file of files) {
        const li = document.createElement('li');
        const nameBtn = document.createElement('button');
        nameBtn.type = 'button';
        nameBtn.className = 'file-link';
        nameBtn.style.flex = '0 1 auto';
        nameBtn.textContent = file.path;
        nameBtn.title = 'Lọc diff riêng tệp này';
        nameBtn.addEventListener('click', () => {
            openDiff($('diff-mode').value, {
                from: $('diff-from').value.trim(),
                to: $('diff-to').value.trim(),
                path: file.path,
            });
        });

        const stat = document.createElement('span');
        const a = document.createElement('span');
        a.className = 'stat-add';
        a.textContent = `+${file.additions}`;
        const d = document.createElement('span');
        d.className = 'stat-del';
        d.textContent = `-${file.deletions}`;
        stat.append(a, ' ', d);

        const blameBtn = document.createElement('button');
        blameBtn.type = 'button';
        blameBtn.className = 'row-act';
        blameBtn.textContent = 'Blame';
        blameBtn.disabled = file.newPath === null;
        blameBtn.addEventListener('click', () => openCodeView(file.newPath, 'blame'));

        const codeBtn = document.createElement('button');
        codeBtn.type = 'button';
        codeBtn.className = 'row-act';
        codeBtn.textContent = 'Code';
        codeBtn.disabled = file.newPath === null;
        codeBtn.addEventListener('click', () => openCodeView(file.newPath, 'code'));

        li.append(nameBtn, stat, blameBtn, codeBtn);
        filesEl.appendChild(li);
    }

    const raw = diff.raw ?? '';
    if (raw !== '') {
        for (const line of raw.split('\n')) {
            const span = document.createElement('span');
            const rule = DIFF_RULES.find(([prefix]) => line.startsWith(prefix));
            span.className = 'diff-line' + (rule ? ' ' + rule[1] : '');
            span.textContent = line === '' ? ' ' : line;
            outEl.appendChild(span);
        }
        outEl.hidden = false;
    } else {
        outEl.hidden = true;
    }
}

async function loadDiff() {
    if (repoCwd === null) return;
    const seq = ++diffSeq;
    const targetCwd = repoCwd;
    hideMsg($('diff-error'));
    updateDiffCommitBanner();

    const mode = $('diff-mode').value;
    const params = new URLSearchParams({ cwd: targetCwd, mode });
    if (mode === 'commit') {
        const to = $('diff-to').value.trim();
        if (!to) throw new Error('Cần nhập mã hash commit đầy đủ.');
        params.set('to', to);
    } else if (mode === 'commits') {
        const from = $('diff-from').value.trim();
        const to = $('diff-to').value.trim();
        if (!from || !to) throw new Error('So sánh A → B cần đủ hash A và hash B.');
        params.set('from', from);
        params.set('to', to);
    }
    const path = $('diff-path').value.trim();
    if (path) params.set('path', path);

    setStatus('busy', 'Đang tải diff…');
    const { diff } = await api('/api/diff?' + params);
    if (seq !== diffSeq || repoCwd !== targetCwd) return;

    renderDiff(diff);
    setStatus('ok', `Đã tải diff (${mode}).`);
}

function openDiff(mode, opts = {}) {
    switchMainTab('diff');
    $('diff-mode').value = mode;
    if (opts.from !== undefined) $('diff-from').value = opts.from;
    if (opts.to !== undefined) $('diff-to').value = opts.to;
    if (opts.path !== undefined) $('diff-path').value = opts.path;
    syncDiffInputs();
    loadDiff().catch((e) => {
        showMsg($('diff-error'), e.message);
        setStatus('error', e.message);
    });
}

$('diff-mode').addEventListener('change', () => {
    syncDiffInputs();
    updateDiffCommitBanner();
});
$('diff-form').addEventListener('submit', (e) => {
    e.preventDefault();
    loadDiff().catch((err) => {
        showMsg($('diff-error'), err.message);
        setStatus('error', err.message);
    });
});
$('diff-set-a').addEventListener('click', () => {
    const hash = $('diff-to').value.trim();
    if (!hash) return;
    $('diff-mode').value = 'commits';
    $('diff-from').value = hash;
    syncDiffInputs();
    updateDiffCommitBanner();
    setStatus('ok', `Đã đặt A = ${hash.slice(0, 10)}. Chọn commit B rồi bấm Xem diff.`);
});
$('diff-set-b').addEventListener('click', () => {
    const hash = $('diff-to').value.trim();
    if (!hash) return;
    $('diff-mode').value = 'commits';
    $('diff-to').value = hash;
    syncDiffInputs();
    updateDiffCommitBanner();
    setStatus('ok', `Đã đặt B = ${hash.slice(0, 10)}.`);
});
$('diff-restore-commit').addEventListener('click', () => {
    const hash = $('diff-to').value.trim();
    if (!hash) return;
    openRestoreView('repo', hash, '');
});

function setCodeMode(mode) {
    codeMode = mode;
    $('code-mode-code').classList.toggle('active', mode === 'code');
    $('code-mode-blame').classList.toggle('active', mode === 'blame');
    $('blame-range').hidden = mode !== 'blame';
}

async function loadCode() {
    if (repoCwd === null) return;
    const seq = ++codeSeq;
    const targetCwd = repoCwd;
    const file = $('code-file').value.trim();
    if (!file) throw new Error('Cần nhập đường dẫn tệp.');

    hideMsg($('code-error'));
    $('code-output').hidden = true;
    $('blame-table').hidden = true;
    setStatus('busy', `Đang đọc ${file}…`);

    const params = new URLSearchParams({ cwd: targetCwd, file });
    const { code } = await api('/api/explorer?' + params);
    if (seq !== codeSeq || repoCwd !== targetCwd) return;

    const lines = String(code ?? '').split('\n');
    const tbody = $('code-body');
    tbody.replaceChildren();
    lines.forEach((line, idx) => {
        const tr = tbody.insertRow();
        const ln = tr.insertCell();
        ln.className = 'ln';
        ln.textContent = String(idx + 1);
        const src = tr.insertCell();
        src.className = 'src';
        src.textContent = line;
    });
    $('code-meta').textContent = code === ''
        ? `${file} · tệp rỗng`
        : `${file} · ${lines.length} dòng`;
    $('code-output').hidden = false;
    $('restore-file').value = file;
    setStatus('ok', `Đang xem ${file}.`);
}

async function loadBlame() {
    if (repoCwd === null) return;
    const seq = ++codeSeq;
    const targetCwd = repoCwd;
    const file = $('code-file').value.trim();
    if (!file) throw new Error('Cần nhập đường dẫn tệp.');

    hideMsg($('code-error'));
    $('code-output').hidden = true;
    $('blame-table').hidden = true;
    setStatus('busy', `Đang tải blame cho ${file}…`);

    const params = new URLSearchParams({ cwd: targetCwd, file });
    if ($('blame-start').value) params.set('lineStart', $('blame-start').value);
    if ($('blame-end').value) params.set('lineEnd', $('blame-end').value);

    const { lines } = await api('/api/blame?' + params);
    if (seq !== codeSeq || repoCwd !== targetCwd) return;

    const tbody = $('blame-body');
    tbody.replaceChildren();
    let prevHash = null;
    for (const line of lines) {
        const tr = tbody.insertRow();
        const same = line.hash === prevHash;
        prevHash = line.hash;
        const uncommitted = NOT_COMMITTED_RE.test(line.hash);
        if (uncommitted) tr.className = 'blame-uncommitted';

        const ln = tr.insertCell();
        ln.className = 'ln';
        ln.textContent = String(line.finalLine);

        const hash = tr.insertCell();
        hash.className = 'hash';
        const author = tr.insertCell();
        author.className = 'author';
        const date = tr.insertCell();
        date.className = 'date';

        if (!same) {
            hash.textContent = uncommitted ? '(chưa commit)' : line.shortHash;
            hash.title = uncommitted ? '' : `${line.hash}\n${line.summary}`;
            author.textContent = uncommitted ? '' : line.author;
            date.textContent = uncommitted ? '' : new Date(line.authorDate).toLocaleString('vi-VN');
        }

        const src = tr.insertCell();
        src.className = 'src';
        src.textContent = line.content ?? '';
    }

    if (lines.length === 0) {
        $('code-meta').textContent = `${file} · tệp rỗng`;
        showMsg($('code-error'), 'File rỗng hoặc không có dòng trong khoảng đã chọn.');
    } else {
        $('code-meta').textContent = `Blame: ${file} · ${lines.length} dòng`;
        $('blame-table').hidden = false;
    }
    $('restore-file').value = file;
    setStatus('ok', `Đã tải blame ${file}.`);
}

function runCodeView() {
    const fn = codeMode === 'blame' ? loadBlame : loadCode;
    fn().catch((e) => {
        showMsg($('code-error'), e.message);
        setStatus('error', e.message);
    });
}

function openCodeView(path, mode = 'code') {
    selectedFile = path;
    switchMainTab('code');
    $('code-file').value = path;
    $('restore-file').value = path;
    setCodeMode(mode);
    runCodeView();
}

$('code-mode-code').addEventListener('click', () => {
    setCodeMode('code');
    if ($('code-file').value.trim()) runCodeView();
});
$('code-mode-blame').addEventListener('click', () => {
    setCodeMode('blame');
    if ($('code-file').value.trim()) runCodeView();
});
$('code-form').addEventListener('submit', (e) => {
    e.preventDefault();
    runCodeView();
});
$('code-stage-btn').addEventListener('click', () => {
    const file = $('code-file').value.trim();
    if (file) stageFile(file, $('code-stage-btn'));
});
$('code-restore-btn').addEventListener('click', () => {
    const file = $('code-file').value.trim();
    openRestoreView('file', activeCommit?.hash ?? '', file);
});
$('code-copy-btn').addEventListener('click', async () => {
    const file = $('code-file').value.trim();
    if (!file) return;
    try {
        await navigator.clipboard.writeText(file);
        setStatus('ok', `Đã chép đường dẫn: ${file}`);
    } catch {
        setStatus('warn', 'Trình duyệt chặn clipboard — hãy chép thủ công từ ô Tệp.');
    }
});

function syncRestoreScope() {
    const isFile = $('restore-scope').value === 'file';
    $('restore-file-wrap').hidden = !isFile;
    $('restore-file').required = isFile;
}

function openRestoreView(scope, hash, file) {
    switchMainTab('restore');
    $('restore-scope').value = scope;
    if (hash) $('restore-hash').value = hash;
    if (file !== undefined) $('restore-file').value = file;
    syncRestoreScope();
    hideMsg($('restore-result'));
    hideMsg($('restore-error'));
}

$('restore-scope').addEventListener('change', syncRestoreScope);
$('restore-commit-select').addEventListener('change', () => {
    if ($('restore-commit-select').value) {
        $('restore-hash').value = $('restore-commit-select').value;
    }
});

$('restore-form').addEventListener('submit', (e) => {
    e.preventDefault();
    hideMsg($('restore-result'));
    hideMsg($('restore-error'));

    if (!repoCwd) {
        showMsg($('restore-error'), 'Cần chọn thư mục repo trước khi khôi phục.');
        return;
    }
    const scope = $('restore-scope').value;
    const hash = $('restore-hash').value.trim();
    const file = $('restore-file').value.trim();

    if (!FULL_HASH_RE.test(hash)) {
        showMsg($('restore-error'), 'Cần mã hash đầy đủ 40 hoặc 64 ký tự hex của một commit.');
        return;
    }
    if (scope === 'file' && !file) {
        showMsg($('restore-error'), 'Cần nhập đường dẫn tệp cần khôi phục.');
        return;
    }

    pendingRestore = scope === 'file' ? { cwd: repoCwd, scope, hash, file } : { cwd: repoCwd, scope, hash };
    $('rd-cwd').textContent = pendingRestore.cwd;
    $('rd-scope').textContent = scope === 'file' ? 'Một tệp (file)' : 'Toàn bộ repository (repo)';
    $('rd-hash').textContent = hash;
    $('rd-file-row').hidden = scope !== 'file';
    $('rd-file').textContent = file;
    $('restore-dialog').showModal();
});

$('rd-cancel').addEventListener('click', () => {
    pendingRestore = null;
    $('restore-dialog').close();
});

$('rd-confirm').addEventListener('click', async () => {
    if (!pendingRestore) return;
    const payload = pendingRestore;
    pendingRestore = null;
    $('rd-confirm').disabled = true;
    $('restore-dialog').close();
    setStatus('busy', 'Đang khôi phục…');

    try {
        await api('/api/restore', payload);
        const msg = payload.scope === 'file'
            ? `Đã khôi phục tệp ${payload.file} về commit ${payload.hash.slice(0, 10)}.`
            : `Đã khôi phục toàn bộ repo về commit ${payload.hash.slice(0, 10)}.`;
        showMsg($('restore-result'), msg);
        setStatus('ok', msg);
        await loadCommitState();
        if (explorerLoadedOnce) await loadExplorerList();
        if (logLoadedOnce) await loadLog(true);
    } catch (e) {
        showMsg($('restore-error'), e.message);
        setStatus('error', e.message);
    } finally {
        $('rd-confirm').disabled = false;
    }
});

syncDiffInputs();
syncRestoreScope();
loadCheck().catch((e) => {
    setStatus('error', e.message);
    $('repo-modal').showModal();
});