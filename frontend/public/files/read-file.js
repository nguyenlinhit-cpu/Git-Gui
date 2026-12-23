'use strict';

const NOT_COMMITTED_RE = /^0+$/;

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
