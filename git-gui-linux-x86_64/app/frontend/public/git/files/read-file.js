'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/files/read-file.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Hiển thị nội dung mã nguồn của tệp đang chọn ở tab "Code & Blame" (có đánh
 *   số dòng, tô màu cú pháp, xem `git blame` theo từng dòng) và hỗ trợ chuyển
 *   sang chế độ chỉnh sửa trực tiếp, lưu xuống đĩa qua `/api/file/save` (hỗ trợ
 *   Ctrl+S / Cmd+S), rồi cập nhật lại bảng mã, blame và trạng thái Git.
 * ============================================================================
 */

const NOT_COMMITTED_RE = /^0+$/;

let currentCodeFile = null;
let currentCodeContent = '';
let codeEditing = false;
let codeSaving = false;

function isCodeDirty() {
    const editor = $('code-editor');
    return codeEditing && currentCodeFile !== null && editor !== null && editor.value !== currentCodeContent;
}

function confirmDiscardCodeChanges() {
    if (!isCodeDirty()) return true;
    return typeof confirm === 'function'
        ? confirm('Tệp đang có thay đổi chưa lưu. Bạn có chắc muốn bỏ các thay đổi này không?')
        : true;
}

function syncCodeEditorControls() {
    const hasFile = currentCodeFile !== null;
    const editBtn = $('code-edit-btn');
    const saveBtn = $('code-save-btn');
    const cancelBtn = $('code-cancel-btn');
    const output = $('code-output');
    const editorWrap = $('code-editor-wrap');
    const editor = $('code-editor');
    const meta = $('code-meta');

    if (editBtn) {
        editBtn.hidden = !hasFile || codeEditing;
        editBtn.disabled = codeSaving;
    }
    if (saveBtn) {
        saveBtn.hidden = !hasFile || !codeEditing;
        saveBtn.disabled = codeSaving || !isCodeDirty();
        saveBtn.textContent = codeSaving ? 'Đang lưu…' : 'Lưu';
    }
    if (cancelBtn) {
        cancelBtn.hidden = !hasFile || !codeEditing;
        cancelBtn.disabled = codeSaving;
    }
    if (output) output.hidden = !hasFile || codeEditing;
    if (editorWrap) editorWrap.hidden = !hasFile || !codeEditing;
    if (editor) editor.readOnly = codeSaving;

    if (meta && hasFile) {
        meta.textContent = codeEditing
            ? `${currentCodeFile}${isCodeDirty() ? ' · Chưa lưu (Ctrl+S để lưu)' : ' · Đang chỉnh sửa'}`
            : currentCodeFile;
    }
}

function resetCodeEditorState() {
    currentCodeFile = null;
    currentCodeContent = '';
    codeEditing = false;
    codeSaving = false;
    const editor = $('code-editor');
    if (editor) editor.value = '';
    const result = $('code-result');
    if (result) hideMsg(result);
    syncCodeEditorControls();
}

function renderCodeTable(file, content) {
    const tbody = $('code-body');
    tbody.replaceChildren();
    const params = new URLSearchParams({ cwd: repoCwd, file });
    let blameRequest;
    const text = String(content ?? '');
    const highlightedLines = highlightCodeLines(text, file);
    const lines = text.match(/[^\n]*\n|[^\n]+$/g) ?? [];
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
                blameRequest ??= api('/api/blame?' + params).then(({ lines: blameLines }) =>
                    new Map(blameLines.map((entry) => [entry.finalLine, entry]))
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
}

async function loadCode() {
    if (!repoCwd) return;
    const file = $('code-file').value.trim();
    if (!file) return;
    if (file !== currentCodeFile && !confirmDiscardCodeChanges()) {
        if (currentCodeFile) $('code-file').value = currentCodeFile;
        return;
    }
    const seq = ++codeSeq;
    hideMsg($('code-error'));
    if ($('code-result')) hideMsg($('code-result'));
    codeEditing = false;
    codeSaving = false;
    $('code-output').hidden = true;
    if ($('code-editor-wrap')) $('code-editor-wrap').hidden = true;

    let code;
    try {
        ({ code } = await api(`/api/explorer?cwd=${encodeURIComponent(repoCwd)}&file=${encodeURIComponent(file)}`));
    } catch (error) {
        if (seq === codeSeq) resetCodeEditorState();
        throw error;
    }
    if (seq !== codeSeq) return;

    currentCodeFile = file;
    currentCodeContent = String(code ?? '');
    if ($('code-editor')) $('code-editor').value = currentCodeContent;
    renderCodeTable(file, currentCodeContent);
    syncCodeEditorControls();
    $('restore-file').value = file;
}

function enterCodeEditMode() {
    if (!currentCodeFile || codeSaving) return;
    hideMsg($('code-error'));
    if ($('code-result')) hideMsg($('code-result'));
    const editor = $('code-editor');
    if (editor) editor.value = currentCodeContent;
    codeEditing = true;
    syncCodeEditorControls();
    if (editor) editor.focus();
}

function cancelCodeEditMode() {
    if (!codeEditing || codeSaving) return;
    if (!confirmDiscardCodeChanges()) return;
    hideMsg($('code-error'));
    if ($('code-result')) hideMsg($('code-result'));
    codeEditing = false;
    if ($('code-editor')) $('code-editor').value = currentCodeContent;
    syncCodeEditorControls();
}

async function saveCodeFile() {
    if (!repoCwd || !currentCodeFile || !codeEditing || codeSaving) return;
    const editor = $('code-editor');
    if (!editor) return;
    const targetCwd = repoCwd;
    const targetFile = currentCodeFile;
    const nextContent = editor.value;
    if (nextContent === currentCodeContent) return;

    const seq = codeSeq;
    codeSaving = true;
    hideMsg($('code-error'));
    if ($('code-result')) hideMsg($('code-result'));
    syncCodeEditorControls();
    if (typeof setStatus === 'function') setStatus('busy', `Đang lưu ${targetFile}…`);

    try {
        await api('/api/file/save', { cwd: targetCwd, file: targetFile, content: nextContent });
        if (seq !== codeSeq || repoCwd !== targetCwd) return;
        currentCodeContent = nextContent;
        codeEditing = false;
        renderCodeTable(targetFile, currentCodeContent);
        if ($('code-result')) showMsg($('code-result'), `Đã lưu ${targetFile}.`);
        if (typeof setStatus === 'function') setStatus('ok', `Đã lưu ${targetFile}`);
        if (typeof loadCommitState === 'function') {
            loadCommitState().catch(() => {});
        }
    } catch (error) {
        if (seq !== codeSeq || repoCwd !== targetCwd) return;
        showMsg($('code-error'), error.message, true);
        if (typeof setStatus === 'function') setStatus('error', error.message);
    } finally {
        if (seq === codeSeq) {
            codeSaving = false;
            syncCodeEditorControls();
        }
    }
}

function openCodeView(path) {
    if (path !== currentCodeFile && !confirmDiscardCodeChanges()) return;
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
if ($('code-edit-btn')) $('code-edit-btn').addEventListener('click', enterCodeEditMode);
if ($('code-save-btn')) $('code-save-btn').addEventListener('click', () => { saveCodeFile(); });
if ($('code-cancel-btn')) $('code-cancel-btn').addEventListener('click', cancelCodeEditMode);
if ($('code-editor')) {
    $('code-editor').addEventListener('input', () => {
        if ($('code-result')) hideMsg($('code-result'));
        syncCodeEditorControls();
    });
    $('code-editor').addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 's') {
            event.preventDefault();
            saveCodeFile();
            return;
        }
        if (event.key === 'Tab' && !event.shiftKey && !event.ctrlKey && !event.metaKey && !event.altKey) {
            const el = event.currentTarget;
            if (typeof el.selectionStart === 'number' && typeof el.selectionEnd === 'number') {
                event.preventDefault();
                const start = el.selectionStart;
                const end = el.selectionEnd;
                el.value = el.value.slice(0, start) + '    ' + el.value.slice(end);
                el.selectionStart = el.selectionEnd = start + 4;
                syncCodeEditorControls();
            }
        }
    });
}
