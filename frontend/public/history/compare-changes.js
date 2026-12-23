'use strict';

const DIFF_COLORS = [
    ['+++', 'diff-line-file'],
    ['---', 'diff-line-file'],
    ['diff --git', 'diff-line-meta'],
    ['@@', 'diff-line-hunk'],
    ['+', 'diff-line-add'],
    ['-', 'diff-line-del'],
];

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
    const params = new URLSearchParams({ cwd: repoCwd, mode });
    if (mode === 'commits') {
        params.set('from', $('diff-from').value.trim());
    }
    if (mode === 'commit' || mode === 'commits') {
        params.set('to', $('diff-to').value.trim());
    }
    if ($('diff-path').value.trim()) params.set('path', $('diff-path').value.trim());
    const { diff } = await api('/api/diff?' + params);
    if (seq !== diffSeq) return;
    renderDiff(diff);
}

function showCommitDiff(commit) {
    activeCommit = commit;
    switchMainTab('diff');
    $('diff-commit-meta').textContent = `${commit.shortHash} — ${commit.subject}`;
    $('diff-commit-bar').hidden = false;
    document.querySelectorAll('.log-card').forEach((el) => {
        el.classList.toggle('active', el.title === commit.hash || el.title.startsWith(commit.hash + '\n'));
    });
    $('diff-mode').value = 'commit';
    $('diff-to').value = commit.hash;
    $('diff-path').value = '';
    syncDiffInputs();
    loadDiff().catch((e) => showMsg($('diff-error'), e.message, true));
}

function openDiff(mode, opts = {}) {
    switchMainTab('diff');
    $('diff-commit-bar').hidden = true;
    $('diff-mode').value = mode;
    if (opts.from !== undefined) $('diff-from').value = opts.from;
    if (opts.to !== undefined) $('diff-to').value = opts.to;
    if (opts.path !== undefined) $('diff-path').value = opts.path;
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
    syncDiffInputs();
});
$('diff-set-b').addEventListener('click', () => {
    if (!activeCommit) return;
    $('diff-mode').value = 'commits';
    $('diff-to').value = activeCommit.shortHash;
    syncDiffInputs();
});
$('diff-restore-commit').addEventListener('click', () => {
    if (!activeCommit) return;
    $('restore-scope').value = 'repo';
    $('restore-hash').value = activeCommit.hash;
    $('restore-file-wrap').hidden = true;
    switchMainTab('restore');
});
