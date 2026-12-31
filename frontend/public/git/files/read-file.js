/**
 * Làm gì: Hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * Dùng đến:
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - frontend/public/shared/navigation.js: chuyển các vùng làm việc và tải đúng nội dung khi người dùng đổi mục đang xem.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
'use strict';



const NOT_COMMITTED_RE = /^0+$/;

let currentCodeFile = null;
let currentCodeContent = '';
let codeEditing = false;
let codeSaving = false;

/**
 * Làm gì: Nhận biết nội dung đang sửa có khác bản đã lưu chưa.
 */
function isCodeDirty() {
    const editor = $('code-editor');
    return codeEditing && currentCodeFile !== null && editor !== null && editor.value !== currentCodeContent;
}

/**
 * Làm gì: Hỏi người dùng trước khi bỏ nội dung đang sửa chưa lưu.
 * Cách làm:
 * 1. Nếu không có thay đổi thì cho phép tiếp tục.
 * 2. Nếu có thì xin xác nhận bỏ thay đổi, tránh mất phần vừa gõ.
 */
function confirmDiscardCodeChanges() {
    if (!isCodeDirty()) return true;
    return typeof confirm === 'function'
        ? confirm('Tệp đang có thay đổi chưa lưu. Bạn có chắc muốn bỏ các thay đổi này không?')
        : true;
}

/**
 * Làm gì: Cập nhật các nút xem, sửa và lưu theo trạng thái của tệp.
 * Cách làm:
 * 1. Xem đã có tệp, đang sửa hay đang chờ lưu.
 * 2. Ẩn hoặc khóa các nút không dùng được và chọn vùng nội dung phù hợp.
 * 3. Chỉ bật lưu khi có nội dung mới cần ghi.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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

/**
 * Làm gì: Dọn trạng thái chỉnh sửa khi không còn tệp để xem.
 * Cách làm:
 * 1. Xóa tên tệp và nội dung đã giữ.
 * 2. Tắt chế độ sửa, dọn ô nhập và cập nhật lại các nút.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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

/**
 * Làm gì: Dựng các dòng mã có số thứ tự và thông tin người sửa.
 * Cách làm:
 * 1. Tách nội dung theo dòng và tô màu nếu có phần hỗ trợ.
 * 2. Dựng số dòng, nội dung và nút xem người sửa cho mỗi dòng.
 * 3. Chỉ đọc thông tin người sửa khi dòng đó được người dùng quan tâm.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 */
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

        /**
         * Làm gì: Đọc thông tin người sửa của dòng đang được xem.
         * Cách làm:
         * 1. Chỉ tải khi dòng chưa có dữ liệu để tránh gọi lặp.
         * 2. Đọc người sửa và bản lưu tương ứng rồi cập nhật cạnh dòng.
         * 3. Nếu không lấy được thì hiện ghi chú thay vì làm hỏng phần xem mã.
         * Dùng đến:
         * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
         * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
         */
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

/**
 * Làm gì: Đọc tệp được chọn và mở phần xem nội dung.
 * Cách làm:
 * 1. Hỏi trước nếu chuyển tệp sẽ bỏ nội dung chưa lưu.
 * 2. Đọc tệp trong kho và bỏ kết quả của lượt tải đã cũ.
 * 3. Ghi nhớ nội dung hiện tại, vẽ bảng mã và cập nhật thao tác sửa hoặc khôi phục.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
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

/**
 * Làm gì: Chuyển tệp đang xem sang chế độ chỉnh sửa.
 * Cách làm:
 * 1. Chỉ tiếp tục khi đã có tệp và không đang lưu.
 * 2. Đưa nội dung hiện tại vào ô sửa rồi đặt con trỏ để người dùng gõ.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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

/**
 * Làm gì: Thoát chế độ sửa và lấy lại nội dung đã lưu.
 * Cách làm:
 * 1. Nếu đang có phần chưa lưu thì hỏi xác nhận bỏ phần đó.
 * 2. Đóng vùng chỉnh sửa và cập nhật lại các nút xem tệp.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function cancelCodeEditMode() {
    if (!codeEditing || codeSaving) return;
    if (!confirmDiscardCodeChanges()) return;
    hideMsg($('code-error'));
    if ($('code-result')) hideMsg($('code-result'));
    codeEditing = false;
    if ($('code-editor')) $('code-editor').value = currentCodeContent;
    syncCodeEditorControls();
}

/**
 * Làm gì: Lưu nội dung tệp đang chỉnh sửa xuống máy.
 * Cách làm:
 * 1. Kiểm tra có thay đổi cần lưu và chặn gửi lặp trong lúc chờ.
 * 2. Gửi đúng tệp và nội dung mới để phần xử lý kiểm tra, ghi lại.
 * 3. Khi thành công thì dựng lại bảng mã và làm mới thay đổi Git; khi lỗi thì giữ nội dung đang sửa.
 * Dùng đến:
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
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

/**
 * Làm gì: Mở phần xem mã cho tệp vừa được chọn.
 * Cách làm:
 * 1. Xác nhận bỏ thay đổi chưa lưu nếu đang chuyển sang tệp khác.
 * 2. Chọn vùng xem mã và yêu cầu đọc nội dung tệp, báo lỗi nếu không đọc được.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - frontend/public/shared/navigation.js: chuyển các vùng làm việc và tải đúng nội dung khi người dùng đổi mục đang xem.
 */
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
