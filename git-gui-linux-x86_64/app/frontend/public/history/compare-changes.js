'use strict';

function syncDiffInputs() {
    const mode = $('diff-mode').value;
    $('diff-from-wrap').hidden = mode !== 'commits';
    $('diff-to-wrap').hidden = mode !== 'commit' && mode !== 'commits';
    $('diff-to-label').textContent = mode === 'commit' ? 'Commit' : 'Commit B';
    $('diff-file-filter').hidden = mode === 'commit';
    $('diff-selected-only').disabled = !selectedFile;
}

function clearDiffView() {
    diffSeq++;
    const output = $('diff-output');
    output.hidden = true;
    output.replaceWith(output.cloneNode(false));
    $('diff-summary').textContent = '';
    hideMsg($('diff-error'));
    const clearBatch = () => {
        for (let count = 0; count < 12 && output.firstChild; count++) output.firstChild.remove();
        if (output.firstChild) setTimeout(clearBatch, 0);
    };
    setTimeout(clearBatch, 0);
}

function syncDiffCommitOptions() {
    for (const id of ['diff-from', 'diff-to']) {
        const input = $(id);
        const choice = $(id + '-choice');
        const hash = input.value.trim();
        const useManual = hash ? !historyCommits.some((commit) => commit.hash === hash) : choice.value === ':manual:';
        choice.replaceChildren(
            new Option('Chọn mã commit', ''),
            ...historyCommits.map((commit) => new Option(`${commit.shortHash} — ${commit.subject}`, commit.hash)),
            new Option('Nhập mã khác…', ':manual:')
        );
        choice.value = useManual ? ':manual:' : hash;
        input.hidden = !useManual;
    }
}

async function loadDiff() {
    if (!repoCwd) return;
    hideMsg($('diff-error'));
    const seq = ++diffSeq;
    const mode = $('diff-mode').value;
    const from = $('diff-from').value.trim();
    const to = $('diff-to').value.trim();
    if ((mode === 'commits' && (!from || !to)) || (mode === 'commit' && !to)) {
        $('diff-summary').textContent = mode === 'commits'
            ? 'Chọn commit A và commit B để so sánh.'
            : 'Chọn commit để xem thay đổi.';
        $('diff-output').hidden = true;
        return;
    }
    const params = new URLSearchParams({ cwd: repoCwd, mode });
    if (mode === 'commits') {
        params.set('from', from);
    }
    if (mode === 'commit' || mode === 'commits') {
        params.set('to', to);
    }
    if (mode !== 'commit' && $('diff-selected-only').checked && selectedFile) params.set('path', selectedFile);
    try {
        const { diff } = await api('/api/diff?' + params);
        if (seq === diffSeq) renderDiff(diff);
    } catch (error) {
        if (seq === diffSeq) {
            $('diff-summary').textContent = '';
            $('diff-output').hidden = true;
            showMsg($('diff-error'), error.message, true);
        }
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
    $('diff-mode').value = 'commit';
    $('diff-to').value = commit.hash;
    $('diff-selected-only').checked = false;
    syncDiffCommitOptions();
    syncDiffInputs();
    loadDiff();
}

function openDiff(mode, opts = {}) {
    switchMainTab('diff');
    $('diff-commit-bar').hidden = true;
    $('diff-mode').value = mode;
    if (opts.onlySelected !== undefined) $('diff-selected-only').checked = opts.onlySelected;
    syncDiffCommitOptions();
    syncDiffInputs();
    if ((mode === 'commit' || mode === 'commits') && !logLoadedOnce) {
        loadLog(true).catch((error) => showMsg($('diff-error'), error.message, true));
    }
    loadDiff();
}

$('diff-mode').addEventListener('change', () => openDiff($('diff-mode').value));
for (const id of ['diff-from', 'diff-to']) {
    $(id + '-choice').addEventListener('change', (event) => {
        const input = $(id);
        const choice = event.currentTarget.value;
        input.hidden = choice !== ':manual:';
        input.value = input.hidden ? choice : '';
        if (!input.hidden) input.focus();
        $('diff-commit-bar').hidden = true;
        loadDiff();
    });
}
$('diff-selected-only').addEventListener('change', loadDiff);
for (const id of ['diff-from', 'diff-to']) {
    $(id).addEventListener('change', () => {
        $('diff-commit-bar').hidden = true;
        loadDiff();
    });
}
$('diff-form').addEventListener('submit', (e) => {
    e.preventDefault();
    loadDiff();
});
