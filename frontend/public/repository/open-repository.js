'use strict';

function resetRepoViews() {
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('restore-scope').value = 'file';
    $('restore-hash').value = '';
    $('restore-file').value = '';
    syncRestoreScope();
    pendingRestore = null;
    codeSeq++;
    diffSeq++;
    logSeq++;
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
    $('diff-output').replaceChildren();
    $('diff-output').hidden = true;
    $('diff-summary').textContent = '';
    $('diff-commit-bar').hidden = true;
    $('diff-from').value = '';
    $('diff-to').value = '';
    $('diff-from-choice').value = '';
    $('diff-to-choice').value = '';
    $('diff-selected-only').checked = false;
    $('diff-selected-only').disabled = true;
    syncDiffCommitOptions();
    $('code-body').replaceChildren();
    $('code-output').hidden = true;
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
    if (typeof lastAnalysisDir !== 'undefined') lastAnalysisDir = null;
    if (typeof syncAnalysisState === 'function') syncAnalysisState();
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
    if (typeof syncAnalysisState === 'function') syncAnalysisState();
    if (activeSide === 'explorer' || explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
    if (activeSide === 'history' || logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    if (activeSide === 'analysis' && typeof openAnalysisView === 'function') openAnalysisView(false);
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

function showIdentity(identity) {
    identityReady = Boolean(identity.configured);
    $('identity-name').value = identity.name ?? '';
    $('identity-email').value = identity.email ?? '';
    $('identity-badge').hidden = identityReady;
    $('identity-status').textContent = identityReady
        ? `Đã cấu hình: ${identity.name} <${identity.email}>`
        : 'Chưa cấu hình tên/email. Phải nhập trước khi commit.';
    if (typeof updateCommitButton === 'function') updateCommitButton();
}

async function loadIdentity() {
    hideMsg($('identity-error'));
    const requestedCwd = repoCwd;
    const q = requestedCwd ? '?cwd=' + encodeURIComponent(requestedCwd) : '';
    const { identity } = await api('/api/identity' + q);
    if (requestedCwd === null && repoCwd !== null) return;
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
