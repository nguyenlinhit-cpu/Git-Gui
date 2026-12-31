'use strict';

async function openGitHubFile(owner, repo, branch, filePath) {
    const seq = ++ghDetailSeq;
    hideMsg($('gh-detail-error'));
    $('gh-detail-files-box').hidden = true;
    $('gh-detail-readme-card').hidden = true;
    $('gh-detail-file-viewer').hidden = false;
    $('gh-file-title').textContent = filePath;
    $('gh-file-meta').textContent = 'Đang tải…';
    $('gh-file-content-wrap').replaceChildren();
    renderGitHubBreadcrumb(owner, repo, branch, filePath);

    try {
        const params = new URLSearchParams({ owner, repo, path: filePath, ref: branch });
        const { file } = await api('/api/github/file?' + params);
        if (seq !== ghDetailSeq) return;

        $('gh-file-title').textContent = file.name;
        const wrap = $('gh-file-content-wrap');
        if (file.isBinary) {
            $('gh-file-meta').textContent = `${formatBytes(file.size)} · Tệp nhị phân`;
            const note = document.createElement('div');
            note.className = 'gh-entries-empty muted';
            note.textContent = 'Tệp nhị phân không hỗ trợ hiển thị mã nguồn trực tiếp.';
            wrap.replaceChildren(note);
            return;
        }

        const text = String(file.content ?? '');
        // Tách chuỗi theo từng dòng (giữ nguyên ký tự xuống dòng cuối mỗi dòng, bao gồm dòng cuối không có \n).
        const lines = text === '' ? [] : (text.match(/[^\n]*\n|[^\n]+$/g) ?? []);
        $('gh-file-meta').textContent = `${lines.length} dòng · ${formatBytes(file.size)}`;
        const highlighted = typeof highlightCodeLines === 'function' ? highlightCodeLines(text, file.path) : null;

        const table = document.createElement('table');
        table.className = 'code-table';
        const tbody = document.createElement('tbody');
        lines.forEach((line, idx) => {
            const tr = tbody.insertRow();
            const ln = tr.insertCell();
            ln.className = 'ln';
            ln.textContent = String(idx + 1);
            const codeCell = tr.insertCell();
            if (highlighted) codeCell.innerHTML = highlighted[idx];
            else codeCell.textContent = line;
        });
        table.appendChild(tbody);
        wrap.replaceChildren(table);
    } catch (err) {
        if (seq !== ghDetailSeq) return;
        $('gh-file-meta').textContent = '';
        showMsg($('gh-detail-error'), err.message, true);
    }
}
