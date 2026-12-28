'use strict';

const ADD_PATHS_FIELD = 'paths';

const STATUS_LIST_CAP = 100;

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
            if (kind === 'untracked') openCodeView(path);
            else openDiff(kind === 'staged' ? 'staged' : 'worktree', { onlySelected: true });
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
    if (typeof refreshGitHubPushStatus === 'function') refreshGitHubPushStatus();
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
    $('commit').textContent = 'Commit';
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
$('commit-message').addEventListener('compositionend', updateCommitButton);
$('commit-message').addEventListener('change', updateCommitButton);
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
    if ($('commit').disabled) return;
    hideMsg($('commit-result'));
    $('commit').disabled = true;
    setStatus('busy', 'Đang tạo commit…');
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
