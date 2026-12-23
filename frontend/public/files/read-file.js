'use strict';

const NOT_COMMITTED_RE = /^0+$/;

async function loadCode() {
    if (!repoCwd) return;
    const seq = ++codeSeq;
    hideMsg($('code-error'));
    const file = $('code-file').value.trim();
    if (!file) return;
    $('code-output').hidden = true;
    const { code } = await api(`/api/explorer?cwd=${encodeURIComponent(repoCwd)}&file=${encodeURIComponent(file)}`);
    if (seq !== codeSeq) return;
    const tbody = $('code-body');
    tbody.replaceChildren();
    const params = new URLSearchParams({ cwd: repoCwd, file });
    let blameRequest;
    const highlightedLines = highlightCodeLines(String(code ?? ''), file);
    const lines = String(code ?? '').match(/[^\n]*\n|[^\n]+$/g) ?? [];
    lines.forEach((line, index) => {
        const lineNumber = index + 1;
        const row = tbody.insertRow();
        const numberCell = row.insertCell();
        numberCell.className = 'ln';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'code-blame-button';
        button.textContent = String(lineNumber);
        button.setAttribute('aria-label', 'Xem tác giả dòng ' + lineNumber);
        numberCell.appendChild(button);

        const sourceCell = row.insertCell();
        sourceCell.innerHTML = highlightedLines[index];
        const detail = document.createElement('span');
        detail.className = 'code-blame-detail';
        detail.setAttribute('role', 'status');
        sourceCell.appendChild(detail);

        async function showLineBlame() {
            detail.textContent = 'Đang tải blame…';
            try {
                blameRequest ??= api('/api/blame?' + params).then(({ lines }) =>
                    new Map(lines.map((entry) => [entry.finalLine, entry]))
                );
                const entry = (await blameRequest).get(lineNumber);
                if (!entry) detail.textContent = 'Chưa có thông tin blame';
                else if (NOT_COMMITTED_RE.test(entry.hash)) detail.textContent = 'Chưa commit';
                else {
                    detail.textContent = [entry.author, entry.shortHash, entry.summary].filter(Boolean).join(' · ');
                    detail.title = entry.hash;
                }
            } catch (error) {
                detail.textContent = 'Không có thông tin blame';
                detail.title = error.message;
            }
        }

        row.addEventListener('pointerenter', showLineBlame, { once: true });
        button.addEventListener('focus', showLineBlame, { once: true });
        row.addEventListener('click', () => button.focus());
    });
    $('code-meta').textContent = file;
    $('code-output').hidden = false;
    $('restore-file').value = file;
}

function openCodeView(path) {
    selectedFile = path;
    switchMainTab('code');
    $('code-file').value = path;
    loadCode().catch((e) => showMsg($('code-error'), e.message, true));
}

$('code-form').addEventListener('submit', (event) => {
    event.preventDefault();
    loadCode().catch((error) => showMsg($('code-error'), error.message, true));
});
$('code-stage-btn').addEventListener('click', () => stageFile($('code-file').value.trim(), $('code-stage-btn')));
