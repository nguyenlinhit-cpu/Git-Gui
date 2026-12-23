'use strict';

const ADD_PATHS_FIELD = 'paths';
const EMPTY_TREE = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';
const LOG_PAGE = 20;
const STATUS_LIST_CAP = 100;
const FULL_HASH_RE = /^[a-f0-9]{40}$|^[a-f0-9]{64}$/i;
const NOT_COMMITTED_RE = /^0+$/;

const DIFF_COLORS = [
    ['+++', 'diff-line-file'],
    ['---', 'diff-line-file'],
    ['diff --git', 'diff-line-meta'],
    ['@@', 'diff-line-hunk'],
    ['+', 'diff-line-add'],
    ['-', 'diff-line-del'],
];

const $ = (id) => document.getElementById(id);

let repoCwd = null;
let stagedCount = 0;
let identityReady = false;
let changesScope = 'all';
let dirtyMap = new Map();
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
    const text = String(message || '');
    $('status-text').textContent = text.split('\n')[0];
    lastStatusDetail = detail || (text.includes('\n') ? text : '');
    $('status-detail-btn').hidden = !lastStatusDetail;
}

function showMsg(el, text, isError = false) {
    el.textContent = text;
    if (isError) el.style.color = '#fca5a5';
    else el.style.color = '';
    el.hidden = false;
}
function hideMsg(el) { el.hidden = true; el.textContent = ''; }
function bindBackdropClose(dialog) {
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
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
    sideTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.sideTab === name));
    $('side-explorer').classList.toggle('is-hidden', name !== 'explorer');
    $('side-changes').classList.toggle('is-hidden', name !== 'changes');
    $('side-history').classList.toggle('is-hidden', name !== 'history');

    if (repoCwd === null) return;
    if (name === 'history' && !logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    if (name === 'explorer' && !explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
}

function switchMainTab(name) {
    mainTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.mainTab === name));
    $('view-code').classList.toggle('is-hidden', name !== 'code');
    $('view-diff').classList.toggle('is-hidden', name !== 'diff');
    $('view-restore').classList.toggle('is-hidden', name !== 'restore');
    if (name === 'restore' && repoCwd !== null && !logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    }
}

sideTabBtns.forEach((btn) => btn.addEventListener('click', () => switchSideTab(btn.dataset.sideTab)));
mainTabBtns.forEach((btn) => btn.addEventListener('click', () => switchMainTab(btn.dataset.mainTab)));

document.querySelectorAll('[data-changes-scope]').forEach((btn) => {
    btn.addEventListener('click', () => {
        changesScope = btn.dataset.changesScope;
        document.querySelectorAll('[data-changes-scope]').forEach((b) => b.classList.toggle('active', b === btn));
        applyChangesScope();
    });
});

function applyChangesScope() {
    const showStaged = changesScope === 'all' || changesScope === 'staged';
    const showUnstaged = changesScope === 'all' || changesScope === 'unstaged';
    $('group-staged').classList.toggle('is-hidden', !showStaged);
    $('group-unstaged').classList.toggle('is-hidden', !showUnstaged);
    $('group-untracked').classList.toggle('is-hidden', !showUnstaged);
}

['repo-modal', 'browser', 'restore-dialog', 'status-detail-dialog'].forEach((id) => bindBackdropClose($(id)));
$('open-meta').addEventListener('click', () => $('repo-modal').showModal());
$('repo-modal-close').addEventListener('click', () => $('repo-modal').close());
$('status-detail-btn').addEventListener('click', () => {
    $('status-detail-text').textContent = lastStatusDetail;
    $('status-detail-dialog').showModal();
});
$('status-detail-close').addEventListener('click', () => $('status-detail-dialog').close());

function fileIconCode(path) {
    const base = path.split('/').pop().toLowerCase();
    if (base === 'dockerfile') return 'DK';
    if (base.endsWith('.zig')) return 'ZG';
    if (base.endsWith('.php')) return 'PH';
    if (base.endsWith('.js')) return 'JS';
    if (base.endsWith('.json')) return '{}';
    if (base.endsWith('.md')) return 'MD';
    if (base.endsWith('.sh')) return 'SH';
    return 'TX';
}

function resetRepoViews() {
    stagedCount = 0;
    dirtyMap.clear();
    historyCommits = [];
    logLoaded = 0;
    logLoadedOnce = false;
    explorerFiles = [];
    explorerLoadedOnce = false;
    expandedDirs.clear();
    selectedFile = null;
    activeCommit = null;
    $('log-list').replaceChildren();
    $('explorer-tree').replaceChildren();
    $('explorer-count').textContent = '';
    $('diff-files').replaceChildren();
    $('diff-output').replaceChildren();
    $('diff-output').hidden = true;
    $('diff-summary').textContent = '';
    $('diff-commit-bar').hidden = true;
    $('code-body').replaceChildren();
    $('blame-body').replaceChildren();
    $('code-output').hidden = true;
    $('blame-table').hidden = true;
    $('code-meta').textContent = 'Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.';
    ['explorer-error', 'log-error', 'diff-error', 'code-error', 'restore-error', 'restore-result', 'commit-result'].forEach((id) => hideMsg($(id)));
    syncRestoreCommitSelect();
}

function clearRepoPanelState() {
    repoCwd = null;
    resetRepoViews();
    const _b = $('badge-changes');
    _b.textContent = '0';
    _b.hidden = true;
    _b.classList.remove('is-danger', 'is-warn', 'is-staged', 'badge-pop');
    _b.dataset.lastTotal = '0';
    const _sAll = document.querySelector('[data-changes-scope="all"]');
    const _sUn = document.querySelector('[data-changes-scope="unstaged"]');
    const _sSt = document.querySelector('[data-changes-scope="staged"]');
    if (_sAll) _sAll.textContent = 'Tất cả';
    if (_sUn) _sUn.textContent = 'Chưa stage';
    if (_sSt) _sSt.textContent = 'Đã stage';
    $('commit-branch').textContent = '—';
    $('commit-counts').textContent = '';
    $('status-repo').textContent = '';
    $('status-branch').textContent = '';
    $('status-changes').textContent = '0 tệp thay đổi';
    $('status-staged').textContent = '0 đã stage';
    $('group-conflicted').hidden = true;
    ['list-conflicted', 'list-staged', 'list-unstaged', 'list-untracked'].forEach((id) => $(id).replaceChildren());
    ['count-conflicted', 'count-staged', 'count-unstaged', 'count-untracked'].forEach((id) => { $(id).textContent = '0'; });
    $('add-all').disabled = true;
    $('commit').disabled = true;
    $('commit').textContent = 'Commit';
    $('commit-hint').textContent = '';
}

async function loadCheck() {
    const seq = ++repoSeq;
    hideMsg($('init-result'));
    if ($('check-error')) hideMsg($('check-error'));
    setStatus('busy', 'Đang kiểm tra repository…');

    const cwd = $('cwd').value.trim();
    const res = await fetch('/api/check' + (cwd ? '?cwd=' + encodeURIComponent(cwd) : ''));
    let data;
    try {
        data = await res.json();
    } catch {
        clearRepoPanelState();
        setStatus('error', `Phản hồi không hợp lệ từ /api/check (HTTP ${res.status}).`);
        throw new Error(`Phản hồi không hợp lệ từ /api/check (HTTP ${res.status}).`);
    }
    if (seq !== repoSeq) return;

    if (data.allowedRoots) $('roots').textContent = 'Thư mục được phép: ' + data.allowedRoots.join(', ');
    if (!data.ok) {
        clearRepoPanelState();
        $('workspace').classList.remove('is-hidden');
        $('not-repo-card').hidden = true;
        if ($('check-error')) showMsg($('check-error'), data.error || 'Không kiểm tra được thư mục.', true);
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
        th.align = 'left';
        th.textContent = label;
        tr.appendChild(th);
        tr.insertCell().textContent = value;
    }
    infoTable.hidden = false;

    $('cwd').value = data.cwd;
    $('init').dataset.cwd = data.cwd;
    $('status-repo').textContent = data.cwd;
    $('modal-init-hint').hidden = data.isRepository;

    if (!data.isRepository) {
        clearRepoPanelState();
        $('status-repo').textContent = data.cwd;
        $('workspace').classList.add('is-hidden');
        $('not-repo-card').hidden = false;
        $('not-repo-path').textContent = data.cwd;
        await loadIdentity().catch((e) => showMsg($('identity-error'), e.message, true));
        setStatus('warn', `Thư mục chưa phải git repo: ${data.cwd}`);
        return;
    }

    const changedRepo = repoCwd !== data.cwd;
    repoCwd = data.cwd;
    $('workspace').classList.remove('is-hidden');
    $('not-repo-card').hidden = true;
    if (changedRepo) resetRepoViews();
    await loadCommitState();
    const activeSide = document.querySelector('.act-btn.active')?.dataset.sideTab || 'explorer';
    if (activeSide === 'explorer' || explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
    if (activeSide === 'history' || logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    setStatus('ok', `Đã mở repo: ${data.cwd}`);
}

$('pick').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = $('check-submit');
    const orig = btn ? btn.textContent : '';
    if (btn) { btn.disabled = true; btn.textContent = 'Đang kiểm tra…'; }
    try {
        await loadCheck();
    } catch (err) {
        setStatus('error', err.message);
        if ($('check-error')) showMsg($('check-error'), err.message, true);
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = orig; }
    }
});

$('init').addEventListener('click', async () => {
    const btn = $('init');
    hideMsg($('init-result'));
    btn.disabled = true;
    try {
        const res = await fetch('/api/init', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ cwd: btn.dataset.cwd, addAll: $('init-add').checked }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.stderr ? `${data.error}\n${data.stderr}` : data.error);
        await loadCheck();

        let message = `Đã tạo repo tại ${data.init.path}.`;
        if (data.add?.error) {
            message += ` Nhưng git add lỗi: ${data.add.error}${data.add.stderr ? '\n' + data.add.stderr : ''}`;
        } else if (data.add) {
            const files = data.add.staged ?? [];
            message += files.length === 0
                ? ' Thư mục chưa có file nào để add.'
                : ` Đã add ${files.length} file: ${files.slice(0, 10).join(', ')}${files.length > 10 ? ', …' : ''}`;
        }
        showMsg($('init-result'), message, Boolean(data.add?.error));
        setStatus(data.add?.error ? 'warn' : 'ok', message);
    } catch (e) {
        showMsg($('init-result'), e.message, true);
        setStatus('error', e.message);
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
        li.textContent = '(không có thư mục con)';
        list.appendChild(li);
    }
    for (const entry of listing.entries) {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = '📁 ' + entry.name + (entry.isRepository ? '  (repo)' : '');
        btn.addEventListener('click', () => browse(entry.path).catch((e) => showMsg($('browse-error'), e.message, true)));
        li.appendChild(btn);
        list.appendChild(li);
    }
    if (listing.truncated) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = '… còn nữa, chỉ hiện 1000 thư mục đầu.';
        list.appendChild(li);
    }
}

async function openWebBrowser(start) {
    browser.showModal();
    try {
        await browse(start);
    } catch {
        await browse(null).catch((e) => showMsg($('browse-error'), e.message, true));
    }
}

$('browse-open').addEventListener('click', async () => {
    const start = $('cwd').value.trim() || $('init').dataset.cwd || '';
    const originalText = $('browse-open').textContent;
    $('browse-open').disabled = true;
    $('check-submit').disabled = true;
    $('browse-open').textContent = 'Đang mở hộp thoại…';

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
            if (res.status === 200 || res.status === 404 || res.status === 405) {
                await openWebBrowser(start);
                return;
            }
            throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
        }
        if (data.ok) {
            if (data.folder) {
                $('cwd').value = data.folder;
                hideMsg($('init-result'));
                await loadCheck();
            }
            return;
        }
        if (data.unsupported || res.status === 404) {
            await openWebBrowser(start);
            return;
        }
        setStatus('error', data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
    } catch (e) {
        setStatus('error', e.message);
    } finally {
        $('browse-open').disabled = false;
        $('check-submit').disabled = false;
        $('browse-open').textContent = originalText;
    }
});

$('browse-up').addEventListener('click', () => browse(browseParent).catch((e) => showMsg($('browse-error'), e.message, true)));
$('browse-close').addEventListener('click', () => browser.close());
$('browse-choose').addEventListener('click', () => {
    if (browseCurrent === null) return;
    $('cwd').value = browseCurrent;
    browser.close();
    hideMsg($('init-result'));
    loadCheck().catch((e) => {
    setStatus('error', e.message);
    if ($('check-error')) showMsg($('check-error'), e.message, true);
});
});

function showIdentity(identity) {
    identityReady = Boolean(identity.configured);
    $('identity-name').value = identity.name ?? '';
    $('identity-email').value = identity.email ?? '';
    $('identity-badge').hidden = identityReady;
    $('identity-status').textContent = identityReady
        ? `Đã cấu hình: ${identity.name} <${identity.email}>`
        : 'Chưa cấu hình tên/email. Phải nhập trước khi commit.';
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
            name: $('identity-name').value,
            email: $('identity-email').value,
        });
        showIdentity(identity);
        if (repoCwd !== null) await loadCommitState();
        setStatus('ok', 'Đã lưu danh tính.');
    } catch (err) {
        showMsg($('identity-error'), err.message, true);
        setStatus('error', err.message);
    }
});

function renderStatusGroup(listId, countId, files, kind, emptyText) {
    const ul = $(listId);
    ul.replaceChildren();
    const countEl = $(countId);
    countEl.textContent = String(files.length);
    countEl.classList.toggle('has-count', files.length > 0);
    if (files.length === 0) {
        const li = document.createElement('li');
        li.className = 'file-row muted';
        li.textContent = emptyText;
        ul.appendChild(li);
        return;
    }
    const tagMap = {
        conflicted: ['!', 'st-conflicted'],
        staged: ['S', 'st-staged'],
        unstaged: ['M', 'st-unstaged'],
        untracked: ['U', 'st-untracked'],
    };
    const [symbol, tagClass] = tagMap[kind];
    for (const path of files.slice(0, STATUS_LIST_CAP)) {
        const li = document.createElement('li');
        li.className = 'file-row' + (selectedFile === path ? ' selected' : '');
        const tag = document.createElement('span');
        tag.className = 'st-tag ' + tagClass;
        tag.textContent = symbol;
        const link = document.createElement('button');
        link.type = 'button';
        link.className = 'file-link';
        link.textContent = path;
        link.addEventListener('click', () => {
            selectedFile = path;
            if (kind === 'untracked') openCodeView(path, 'code');
            else openDiff(kind === 'staged' ? 'staged' : 'worktree', { path });
        });
        li.append(tag, link);
        if (kind === 'unstaged' || kind === 'untracked') {
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'row-act';
            addBtn.textContent = '+';
            addBtn.title = 'Stage tệp này';
            addBtn.addEventListener('click', () => stageFile(path, addBtn));
            li.appendChild(addBtn);
        }
        ul.appendChild(li);
    }
    if (files.length > STATUS_LIST_CAP) {
        const li = document.createElement('li');
        li.className = 'file-row muted';
        li.textContent = `… và ${files.length - STATUS_LIST_CAP} tệp khác`;
        ul.appendChild(li);
    }
}

async function loadCommitState() {
    if (repoCwd === null) return;
    const seq = ++statusSeq;
    const q = '?cwd=' + encodeURIComponent(repoCwd);
    const [{ status }, { identity }] = await Promise.all([api('/api/status' + q), api('/api/identity' + q)]);
    if (seq !== statusSeq) return;
    showIdentity(identity);

    const staged = status.staged ?? [];
    const unstaged = status.unstaged ?? [];
    const untracked = status.untracked ?? [];
    const conflicted = status.conflicted ?? status.conflicts ?? [];

    dirtyMap = new Map();
    for (const p of untracked) dirtyMap.set(p, ['U', 'st-untracked']);
    for (const p of staged) dirtyMap.set(p, ['S', 'st-staged']);
    for (const p of unstaged) dirtyMap.set(p, ['M', 'st-unstaged']);
    for (const p of conflicted) dirtyMap.set(p, ['!', 'st-conflicted']);

    stagedCount = staged.length;
    const total = dirtyMap.size;
    const branch = status.branch ?? '(detached HEAD)';

    const badge = $('badge-changes');
    badge.textContent = String(total);
    badge.hidden = total === 0;
    badge.classList.remove('is-danger', 'is-warn', 'is-staged', 'badge-pop');
    if (conflicted.length > 0) badge.classList.add('is-danger');
    else if (unstaged.length + untracked.length > 0) badge.classList.add('is-warn');
    else if (staged.length > 0) badge.classList.add('is-staged');
    if (badge.dataset.lastTotal !== String(total) && total > 0) {
        void badge.offsetWidth;
        badge.classList.add('badge-pop');
    }
    badge.dataset.lastTotal = String(total);

    $('commit-branch').textContent = branch;
    $('status-branch').textContent = branch;
    $('status-changes').textContent = `${total} tệp thay đổi`;
    $('status-staged').textContent = `${staged.length} đã stage`;

    const countsEl = $('commit-counts');
    countsEl.replaceChildren();
    [
        [`${staged.length} staged`, staged.length > 0 ? 'cnt-staged' : 'cnt-zero'],
        [`${unstaged.length} sửa`, unstaged.length > 0 ? 'cnt-unstaged' : 'cnt-zero'],
        [`${untracked.length} mới`, untracked.length > 0 ? 'cnt-untracked' : 'cnt-zero'],
    ].forEach(([label, cls], idx) => {
        if (idx > 0) countsEl.append(' · ');
        const s = document.createElement('span');
        s.className = 'cnt-chip ' + cls;
        s.textContent = label;
        countsEl.appendChild(s);
    });

    const scopeAll = document.querySelector('[data-changes-scope="all"]');
    const scopeUnstaged = document.querySelector('[data-changes-scope="unstaged"]');
    const scopeStaged = document.querySelector('[data-changes-scope="staged"]');
    if (scopeAll) scopeAll.textContent = `Tất cả (${total})`;
    if (scopeUnstaged) scopeUnstaged.textContent = `Chưa stage (${unstaged.length + untracked.length})`;
    if (scopeStaged) scopeStaged.textContent = `Đã stage (${staged.length})`;

    $('group-conflicted').hidden = conflicted.length === 0;
    renderStatusGroup('list-conflicted', 'count-conflicted', conflicted, 'conflicted', '');
    renderStatusGroup('list-staged', 'count-staged', staged, 'staged', 'Chưa có tệp nào được stage.');
    renderStatusGroup('list-unstaged', 'count-unstaged', unstaged, 'unstaged', 'Không có thay đổi chưa stage.');
    renderStatusGroup('list-untracked', 'count-untracked', untracked, 'untracked', 'Không có tệp mới chưa theo dõi.');
    applyChangesScope();

    $('add-all').disabled = (unstaged.length + untracked.length + conflicted.length) === 0;
    $('commit').textContent = status.branch ? `Commit to ${status.branch}` : 'Commit';
    updateCommitButton();
    if (explorerLoadedOnce) renderExplorer();
}

function updateCommitButton() {
    let hint = '';
    if (!identityReady) hint = 'Cần nhập tên và email git (Cấu hình Repo).';
    else if (stagedCount === 0) hint = 'Chưa có tệp nào được stage.';
    else if ($('commit-message').value.trim() === '') hint = 'Nhập nội dung commit.';
    $('commit').disabled = hint !== '';
    $('commit-hint').textContent = hint;
}

async function stageFile(path, triggerBtn) {
    if (!repoCwd || !path) return;
    if (triggerBtn) triggerBtn.disabled = true;
    setStatus('busy', `Đang stage ${path}…`);
    try {
        await api('/api/add', { cwd: repoCwd, [ADD_PATHS_FIELD]: [path] });
        await loadCommitState();
        setStatus('ok', `Đã stage ${path}.`);
    } catch (e) {
        setStatus('error', e.message);
        if (triggerBtn) triggerBtn.disabled = false;
    }
}

$('commit-message').addEventListener('input', updateCommitButton);
$('commit-message').addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && !$('commit').disabled) $('commit').click();
});
$('status-refresh').addEventListener('click', () => {
    loadCommitState()
        .then(() => setStatus('ok', 'Đã làm mới trạng thái.'))
        .catch((e) => setStatus('error', e.message));
});
$('add-all').addEventListener('click', async () => {
    hideMsg($('commit-result'));
    $('add-all').disabled = true;
    try {
        await api('/api/add', { cwd: repoCwd, all: true });
        await loadCommitState();
        setStatus('ok', 'Đã stage tất cả.');
    } catch (e) {
        showMsg($('commit-result'), e.message, true);
        setStatus('error', e.message);
        $('add-all').disabled = false;
    }
});
$('commit').addEventListener('click', async () => {
    hideMsg($('commit-result'));
    $('commit').disabled = true;
    try {
        const { commit } = await api('/api/commit', { cwd: repoCwd, message: $('commit-message').value });
        $('commit-message').value = '';
        showMsg($('commit-result'), `Đã commit ${commit.shortHash}\n${commit.output ?? ''}`.trim(), false);
        await loadCommitState();
        if (logLoadedOnce) await loadLog(true);
        setStatus('ok', `Đã commit ${commit.shortHash}.`);
    } catch (e) {
        showMsg($('commit-result'), e.message, true);
        setStatus('error', e.message);
        updateCommitButton();
    }
});

function syncRestoreCommitSelect() {
    const sel = $('restore-commit-select');
    sel.replaceChildren(new Option('— Chọn commit đã tải —', ''));
    for (const c of historyCommits) sel.appendChild(new Option(`${c.shortHash} — ${c.subject}`, c.hash));
}

async function loadLog(reset) {
    if (!repoCwd) return;
    const seq = ++logSeq;
    hideMsg($('log-error'));
    if (reset) {
        logLoaded = 0;
        historyCommits = [];
        $('log-list').replaceChildren();
    }
    const { commits } = await api(`/api/log?cwd=${encodeURIComponent(repoCwd)}&limit=${LOG_PAGE}&skip=${logLoaded}`);
    if (seq !== logSeq) return;
    logLoadedOnce = true;

    for (const c of commits) {
        historyCommits.push(c);
        const li = document.createElement('li');
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'log-card' + (activeCommit?.hash === c.hash ? ' active' : '');
        card.title = c.body ? `${c.hash}\n${c.body}` : c.hash;

        const top = document.createElement('div');
        top.className = 'log-card-top';
        const hashChip = document.createElement('span');
        hashChip.className = 'hash-chip';
        hashChip.textContent = c.shortHash;
        const subject = document.createElement('strong');
        subject.className = 'log-subject';
        subject.textContent = c.subject;
        top.append(hashChip, subject);

        const meta = document.createElement('div');
        meta.className = 'log-meta muted';
        const dateStr = c.date ? new Date(c.date).toLocaleString('vi-VN') : '';
        meta.textContent = [c.author, dateStr].filter(Boolean).join(' · ');

        card.append(top, meta);
        card.addEventListener('click', () => showCommitDiff(c));
        li.appendChild(card);
        $('log-list').appendChild(li);
    }

    logLoaded += commits.length;
    $('log-empty').hidden = logLoaded !== 0;
    $('log-more').hidden = commits.length < LOG_PAGE;
    syncRestoreCommitSelect();
}

$('history-refresh').addEventListener('click', () => loadLog(true).catch((e) => showMsg($('log-error'), e.message, true)));
$('log-more').addEventListener('click', async () => {
    $('log-more').disabled = true;
    await loadLog(false).catch((e) => showMsg($('log-error'), e.message, true));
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

function hasDirtyInNode(node) {
    for (const f of node.files) if (dirtyMap.has(f.path)) return true;
    for (const sub of node.dirs.values()) if (hasDirtyInNode(sub)) return true;
    return false;
}

function createTreeItem(depth, iconText, nameText, opts = {}) {
    const li = document.createElement('li');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tree-btn' + (opts.selected ? ' selected' : '');
    btn.style.paddingLeft = `${depth}px`;
    if (opts.arrow !== undefined) {
        const arr = document.createElement('span');
        arr.className = 'tree-arrow';
        arr.textContent = opts.arrow;
        btn.appendChild(arr);
    }
    const ico = document.createElement('span');
    ico.className = 'tree-ico';
    ico.textContent = iconText;
    const nm = document.createElement('span');
    nm.className = 'tree-name';
    nm.textContent = nameText;
    btn.append(ico, nm);
    if (opts.dirDot) {
        const dot = document.createElement('span');
        dot.className = 'dir-dot';
        btn.appendChild(dot);
    }
    if (opts.badge) {
        const tag = document.createElement('span');
        tag.className = 'st-tag ' + opts.badge[1];
        tag.textContent = opts.badge[0];
        btn.appendChild(tag);
    }
    li.appendChild(btn);
    return { li, btn };
}

function renderTreeNode(container, node, depth) {
    for (const [name, sub] of [...node.dirs.entries()].sort((a, b) => a[0].localeCompare(b[0], 'vi'))) {
        const isOpen = expandedDirs.has(sub.path);
        const { li, btn } = createTreeItem(6 + depth * 12, 'DIR', name, {
            arrow: isOpen ? '▾' : '▸',
            dirDot: hasDirtyInNode(sub),
        });
        btn.addEventListener('click', () => {
            if (expandedDirs.has(sub.path)) expandedDirs.delete(sub.path);
            else expandedDirs.add(sub.path);
            renderExplorer();
        });
        container.appendChild(li);
        if (isOpen) renderTreeNode(container, sub, depth + 1);
    }

    for (const file of [...node.files].sort((a, b) => a.name.localeCompare(b.name, 'vi'))) {
        const { li, btn } = createTreeItem(18 + depth * 12, fileIconCode(file.path), file.name, {
            selected: selectedFile === file.path,
            badge: dirtyMap.get(file.path) ?? null,
        });
        btn.addEventListener('click', () => {
            selectedFile = file.path;
            renderExplorer();
            openCodeView(file.path, 'code');
        });
        container.appendChild(li);
    }
}

function renderExplorer() {
    const q = $('explorer-filter').value.trim().toLowerCase();
    const ul = $('explorer-tree');
    ul.replaceChildren();
    const list = q ? explorerFiles.filter((p) => p.toLowerCase().includes(q)) : explorerFiles;
    $('explorer-count').textContent = `${list.length} tệp`;
    $('explorer-empty').hidden = list.length !== 0;
    if (q) {
        for (const path of list.slice(0, 300)) {
            const { li, btn } = createTreeItem(8, fileIconCode(path), path, {
                selected: selectedFile === path,
                badge: dirtyMap.get(path) ?? null,
            });
            btn.addEventListener('click', () => { selectedFile = path; openCodeView(path, 'code'); });
            ul.appendChild(li);
        }
        return;
    }
    renderTreeNode(ul, buildFileTree(explorerFiles), 0);
}

async function loadExplorerList() {
    if (!repoCwd) return;
    const seq = ++explorerSeq;
    hideMsg($('explorer-error'));
    const { files } = await api('/api/explorer?cwd=' + encodeURIComponent(repoCwd));
    if (seq !== explorerSeq) return;
    explorerLoadedOnce = true;
    explorerFiles = Array.isArray(files) ? files : [];
    renderExplorer();
}

$('explorer-filter').addEventListener('input', renderExplorer);
$('explorer-refresh').addEventListener('click', () => loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true)));

function syncDiffInputs() {
    const mode = $('diff-mode').value;
    $('diff-from-wrap').hidden = mode !== 'commits';
    $('diff-to-wrap').hidden = mode !== 'commit' && mode !== 'commits';
}

function renderDiff(diff) {
    const files = diff.files ?? [];
    const adds = files.reduce((n, f) => n + (f.additions ?? 0), 0);
    const dels = files.reduce((n, f) => n + (f.deletions ?? 0), 0);
    $('diff-summary').textContent = files.length === 0
        ? 'Không có thay đổi nào.'
        : `${files.length} tệp thay đổi, +${adds} dòng, -${dels} dòng`;

    $('diff-files').replaceChildren();
    for (const file of files) {
        const li = document.createElement('li');
        li.className = 'file-row';
        const name = document.createElement('span');
        name.className = 'file-link';
        name.textContent = file.path;
        const addSpan = document.createElement('span');
        addSpan.className = 'stat-add';
        addSpan.textContent = `+${file.additions}`;
        const delSpan = document.createElement('span');
        delSpan.className = 'stat-del';
        delSpan.textContent = `-${file.deletions}`;
        const blameBtn = document.createElement('button');
        blameBtn.type = 'button';
        blameBtn.className = 'row-act';
        blameBtn.textContent = 'Blame';
        blameBtn.disabled = file.newPath === null;
        blameBtn.addEventListener('click', () => openCodeView(file.newPath, 'blame'));
        li.append(name, addSpan, delSpan, blameBtn);
        $('diff-files').appendChild(li);
    }

    const out = $('diff-output');
    out.replaceChildren();
    const raw = diff.raw ?? '';
    for (const line of raw.split('\n')) {
        const span = document.createElement('span');
        const cls = DIFF_COLORS.find(([prefix]) => line.startsWith(prefix))?.[1] ?? '';
        span.className = 'diff-line' + (cls ? ' ' + cls : '');
        span.textContent = line === '' ? ' ' : line;
        out.appendChild(span);
    }
    out.hidden = files.length === 0 && raw === '';
}

async function loadDiff() {
    if (!repoCwd) return;
    hideMsg($('diff-error'));
    const seq = ++diffSeq;
    const mode = $('diff-mode').value;
    if (mode === 'commit') {
        await showCommitDiffByHash($('diff-to').value.trim());
        return;
    }
    const params = new URLSearchParams({ cwd: repoCwd, mode });
    if (mode === 'commits') {
        params.set('from', $('diff-from').value.trim());
        params.set('to', $('diff-to').value.trim());
    }
    if ($('diff-path').value.trim()) params.set('path', $('diff-path').value.trim());
    const { diff } = await api('/api/diff?' + params);
    if (seq !== diffSeq) return;
    renderDiff(diff);
}

async function showCommitDiffByHash(hash) {
    if (!repoCwd || !hash) return;
    hideMsg($('diff-error'));
    const short = hash.slice(0, 7);
    $('diff-mode').value = 'commits';
    const _notRepo = $('not-repo-card');
const _ws = $('workspace');
if (_notRepo && _ws && _ws.contains(_notRepo)) { _ws.after(_notRepo); }
syncDiffInputs();
    $('diff-to').value = short;
    $('diff-path').value = '';
    $('diff-from').value = short + '^';
    try {
        await loadDiff();
    } catch {
        $('diff-from').value = EMPTY_TREE;
        await loadDiff().catch((e) => showMsg($('diff-error'), e.message, true));
    }
}

function showCommitDiff(commit) {
    activeCommit = commit;
    switchMainTab('diff');
    $('diff-commit-meta').textContent = `${commit.shortHash} — ${commit.subject}`;
    $('diff-commit-bar').hidden = false;
    document.querySelectorAll('.log-card').forEach((el) => {
        el.classList.toggle('active', el.title === commit.hash || el.title.startsWith(commit.hash + '\n'));
    });
    showCommitDiffByHash(commit.hash);
}

function openDiff(mode, opts = {}) {
    switchMainTab('diff');
    $('diff-commit-bar').hidden = true;
    $('diff-mode').value = mode;
    if (opts.from !== undefined) $('diff-from').value = opts.from;
    if (opts.to !== undefined) $('diff-to').value = opts.to;
    if (opts.path !== undefined) $('diff-path').value = opts.path;
    const _notRepo = $('not-repo-card');
const _ws = $('workspace');
if (_notRepo && _ws && _ws.contains(_notRepo)) { _ws.after(_notRepo); }
syncDiffInputs();
    loadDiff().catch((e) => showMsg($('diff-error'), e.message, true));
}

$('diff-mode').addEventListener('change', syncDiffInputs);
$('diff-form').addEventListener('submit', (e) => {
    e.preventDefault();
    loadDiff().catch((err) => showMsg($('diff-error'), err.message, true));
});
$('diff-set-a').addEventListener('click', () => {
    if (!activeCommit) return;
    $('diff-mode').value = 'commits';
    $('diff-from').value = activeCommit.shortHash;
    const _notRepo = $('not-repo-card');
const _ws = $('workspace');
if (_notRepo && _ws && _ws.contains(_notRepo)) { _ws.after(_notRepo); }
syncDiffInputs();
});
$('diff-set-b').addEventListener('click', () => {
    if (!activeCommit) return;
    $('diff-mode').value = 'commits';
    $('diff-to').value = activeCommit.shortHash;
    const _notRepo = $('not-repo-card');
const _ws = $('workspace');
if (_notRepo && _ws && _ws.contains(_notRepo)) { _ws.after(_notRepo); }
syncDiffInputs();
});
$('diff-restore-commit').addEventListener('click', () => {
    if (!activeCommit) return;
    $('restore-scope').value = 'repo';
    $('restore-hash').value = activeCommit.hash;
    $('restore-file-wrap').hidden = true;
    switchMainTab('restore');
});

function setCodeMode(mode) {
    codeMode = mode;
    $('code-mode-code').classList.toggle('active', mode === 'code');
    $('code-mode-blame').classList.toggle('active', mode === 'blame');
    $('blame-range').hidden = mode !== 'blame';
}

async function loadCode() {
    if (!repoCwd) return;
    const seq = ++codeSeq;
    hideMsg($('code-error'));
    const file = $('code-file').value.trim();
    if (!file) return;
    $('blame-table').hidden = true;
    const { code } = await api(`/api/explorer?cwd=${encodeURIComponent(repoCwd)}&file=${encodeURIComponent(file)}`);
    if (seq !== codeSeq) return;
    const tbody = $('code-body');
    tbody.replaceChildren();
    String(code ?? '').split('\n').forEach((line, i) => {
        const tr = tbody.insertRow();
        const ln = tr.insertCell(); ln.className = 'ln'; ln.textContent = String(i + 1);
        const src = tr.insertCell(); src.textContent = line;
    });
    $('code-meta').textContent = file;
    $('code-output').hidden = false;
    $('restore-file').value = file;
}

async function loadBlame() {
    if (!repoCwd) return;
    const seq = ++codeSeq;
    hideMsg($('code-error'));
    const file = $('code-file').value.trim();
    if (!file) return;
    $('code-output').hidden = true;
    $('blame-table').hidden = true;
    const params = new URLSearchParams({ cwd: repoCwd, file });
    if ($('blame-start').value) params.set('lineStart', $('blame-start').value);
    if ($('blame-end').value) params.set('lineEnd', $('blame-end').value);
    const { lines } = await api('/api/blame?' + params);
    if (seq !== codeSeq) return;

    const tbody = $('blame-body');
    tbody.replaceChildren();
    let prev = null;
    for (const line of lines) {
        const tr = tbody.insertRow();
        const same = line.hash === prev;
        prev = line.hash;
        const uncommitted = NOT_COMMITTED_RE.test(line.hash);

        const cLine = tr.insertCell();
        cLine.className = 'ln';
        cLine.textContent = String(line.finalLine);

        const cHash = tr.insertCell();
        const cAuthor = tr.insertCell();
        const cDate = tr.insertCell();
        if (!same) {
            cHash.textContent = uncommitted ? '(chưa commit)' : line.shortHash;
            cHash.title = uncommitted ? '' : `${line.hash}\n${line.summary ?? ''}`;
            cAuthor.textContent = uncommitted ? '' : (line.author ?? '');
            cDate.textContent = uncommitted || !line.authorDate ? '' : new Date(line.authorDate).toLocaleString('vi-VN');
        }
        const cContent = tr.insertCell();
        cContent.textContent = line.content ?? '';
        if (uncommitted) tr.style.background = 'rgba(234, 179, 8, 0.12)';
    }
    if (lines.length === 0) {
        showMsg($('code-error'), 'File rỗng.', true);
        return;
    }
    $('code-meta').textContent = `Blame: ${file}`;
    $('blame-table').hidden = false;
    $('restore-file').value = file;
}

function openCodeView(path, mode = 'code') {
    selectedFile = path;
    switchMainTab('code');
    $('code-file').value = path;
    setCodeMode(mode);
    (mode === 'blame' ? loadBlame : loadCode)().catch((e) => showMsg($('code-error'), e.message, true));
}

$('code-mode-code').addEventListener('click', () => { setCodeMode('code'); loadCode().catch((e) => showMsg($('code-error'), e.message, true)); });
$('code-mode-blame').addEventListener('click', () => { setCodeMode('blame'); loadBlame().catch((e) => showMsg($('code-error'), e.message, true)); });
$('code-form').addEventListener('submit', (e) => {
    e.preventDefault();
    (codeMode === 'blame' ? loadBlame : loadCode)().catch((err) => showMsg($('code-error'), err.message, true));
});
$('code-stage-btn').addEventListener('click', () => stageFile($('code-file').value.trim(), $('code-stage-btn')));
$('code-restore-btn').addEventListener('click', () => { $('restore-file').value = $('code-file').value.trim(); switchMainTab('restore'); });
$('code-copy-btn').addEventListener('click', () => navigator.clipboard?.writeText($('code-file').value.trim()).catch(() => {}));

$('restore-scope').addEventListener('change', () => {
    $('restore-file-wrap').hidden = $('restore-scope').value !== 'file';
});
$('restore-commit-select').addEventListener('change', () => {
    if ($('restore-commit-select').value) $('restore-hash').value = $('restore-commit-select').value;
});
$('restore-form').addEventListener('submit', (e) => {
    e.preventDefault();
    hideMsg($('restore-error'));
    hideMsg($('restore-result'));
    const scope = $('restore-scope').value;
    const hash = $('restore-hash').value.trim();
    const file = $('restore-file').value.trim();
    if (!FULL_HASH_RE.test(hash)) {
        showMsg($('restore-error'), 'Hash commit đầy đủ không hợp lệ (cần 40 hoặc 64 ký tự hex).', true);
        return;
    }
    if (scope === 'file' && !file) {
        showMsg($('restore-error'), 'Nhập đường dẫn tệp cần khôi phục.', true);
        return;
    }
    pendingRestore = scope === 'file' ? { cwd: repoCwd, scope, hash, file } : { cwd: repoCwd, scope, hash };
    $('rd-cwd').textContent = repoCwd;
    $('rd-scope').textContent = scope;
    $('rd-hash').textContent = hash;
    $('rd-file-row').hidden = scope !== 'file';
    $('rd-file').textContent = file;
    $('restore-dialog').showModal();
});
$('rd-cancel').addEventListener('click', () => { pendingRestore = null; $('restore-dialog').close(); });
$('rd-confirm').addEventListener('click', async () => {
    if (!pendingRestore) return;
    $('rd-confirm').disabled = true;
    try {
        await api('/api/restore', pendingRestore);
        pendingRestore = null;
        $('restore-dialog').close();
        showMsg($('restore-result'), 'Đã khôi phục thành công.', false);
        await loadCommitState();
        setStatus('ok', 'Đã khôi phục.');
    } catch (e) {
        $('restore-dialog').close();
        showMsg($('restore-error'), e.message, true);
        setStatus('error', e.message);
    } finally {
        $('rd-confirm').disabled = false;
    }
});

const _notRepo = $('not-repo-card');
const _ws = $('workspace');
if (_notRepo && _ws && _ws.contains(_notRepo)) { _ws.after(_notRepo); }
syncDiffInputs();
loadCheck().catch((e) => {
    setStatus('error', e.message);
    if ($('check-error')) showMsg($('check-error'), e.message, true);
});
loadIdentity().catch((e) => showMsg($('identity-error'), e.message, true));