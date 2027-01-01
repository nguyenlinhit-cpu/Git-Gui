/**
 * Làm gì: Cho người dùng chọn tệp, xem lại và xác nhận khôi phục từ một bản lưu Git.
 * Dùng đến:
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
'use strict';



// Kiểm tra mã commit đầy đủ hợp lệ: 40 ký tự hex (SHA-1) hoặc 64 ký tự hex (SHA-256)
const FULL_HASH_RE = /^[a-f0-9]{40}$|^[a-f0-9]{64}$/i;
let restoreTreeRequest = 0; // Bộ đếm lượt tải cây tệp để tránh dữ liệu cũ ghi đè

/**
 * Làm gì: Tạo một mục chọn dạng <label><input type="checkbox"> tên</label> và chèn vào phần tử cha.
 * Cách làm:
 * 1. Tạo thẻ <label> và <input type="checkbox">, gắn dữ liệu-đường dẫn nếu đây là tệp tin.
 * 2. Ghép checkbox + tên vào <label>, gắn vào parent rồi đưa ra kết quả checkbox để nơi gọi gắn thêm sự kiện.
 */
function appendRestoreChoice(parent, name, path) {
    const label = document.createElement('label');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    if (path !== undefined) checkbox.dataset.path = path;
    label.append(checkbox, name);
    parent.appendChild(label);
    return checkbox;
}

/**
 * Làm gì: Vẽ đi tiếp lần lượt vào các phần con cây thư mục có ô tích chọn (checkbox) để người dùng chọn nhiều tệp cần khôi phục.
 * Cách làm:
 * 1. Tạo danh sách <ul>.
 * 2. Với từng thư mục con, dựng danh sách con trước, tạo checkbox thư mục kèm 2 quy tắc đồng bộ: - Đổi trạng thái thư mục cha -> gán trạng thái đó cho toàn bộ checkbox con bên trong. - Bỏ tích bất kỳ mục con nào -> tự bỏ tích thư mục cha để phản ánh đúng trạng thái.
 * 3. Sau đó vẽ toàn bộ các tệp nằm trực tiếp trong nút hiện tại (mỗi tệp mang dữ liệu-đường dẫn).
 */
function renderRestoreTree(node) {
    const list = document.createElement('ul');
    for (const [name, child] of node.dirs) {
        const item = document.createElement('li');
        const children = renderRestoreTree(child);
        const folder = appendRestoreChoice(item, name + '/');
        folder.addEventListener('change', () => {
            for (const checkbox of children.querySelectorAll('input')) {
                checkbox.checked = folder.checked;
            }
        });
        item.addEventListener('change', (event) => {
            if (event.target !== folder && !event.target.checked) {
                folder.checked = false;
            }
        });
        item.appendChild(children);
        list.appendChild(item);
    }
    for (const file of node.files) {
        const item = document.createElement('li');
        appendRestoreChoice(item, file.name, file.path);
        list.appendChild(item);
    }
    return list;
}

/**
 * Làm gì: Cập nhật biểu mẫu theo phạm vi khôi phục đã chọn.
 * Cách làm:
 * 1. Đánh dấu lần đổi lựa chọn để bỏ các kết quả tải cũ.
 * 2. Hiện ô nhập một tệp hoặc cây chọn nhiều tệp rồi tải dữ liệu cần thiết.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
async function syncRestoreScope() {
    const request = ++restoreTreeRequest;
    const scope = $('restore-scope').value;
    const tree = $('restore-tree');
    $('restore-file-wrap').hidden = scope !== 'file';
    tree.hidden = scope !== 'files';
    tree.replaceChildren();
    if (tree.hidden || !repoCwd) return;
    hideMsg($('restore-error'));
    tree.textContent = 'Đang tải danh sách tệp…';
    try {
        const { files } = await api('/api/explorer?' + new URLSearchParams({ cwd: repoCwd, tracked: '1' }));
        if (request !== restoreTreeRequest) return;
        if (files.length) tree.replaceChildren(renderRestoreTree(buildFileTree(files)));
        else tree.textContent = 'Repo chưa có tệp được Git theo dõi.';
    } catch (error) {
        if (request !== restoreTreeRequest) return;
        tree.replaceChildren();
        showMsg($('restore-error'), error.message, true);
    }
}

/*
 * Chức năng: Gắn sự kiện cho form Khôi phục và hộp thoại xác nhận khôi phục (`#restore-dialog`).
 * Đầu vào / Đầu ra: Sự kiện `change` trên `#restore-scope` & `#restore-commit-select`, `submit` trên `#restore-form`,
 *                   và `click` trên `#rd-cancel` & `#rd-confirm`.
 * Gọi đến đâu: Gọi `syncRestoreScope`, `hideMsg`, `showMsg`, `api('/api/restore', ...)`, `loadCommitState`, `setStatus`.
 * Cách hoạt động:
 *   Bước 1: Đổi phạm vi -> gọi `syncRestoreScope()`; chọn commit từ danh sách -> tự điền mã hash đầy đủ vào `#restore-hash`.
 *   Bước 2: Khi submit `#restore-form`: kiểm tra mã hash 40/64 ký tự hex và đường dẫn tệp (hoặc ít nhất 1 tệp đã tích chọn),
 *           lưu yêu cầu vào `pendingRestore`, hiển thị danh sách rà soát trong `#restore-dialog` và mở hộp thoại xác nhận.
 *   Bước 3: Bấm "Huỷ" -> xóa `pendingRestore` và đóng hộp thoại; bấm "Xác nhận" -> gửi POST `/api/restore`, đóng hộp thoại,
 *           hiện thông báo thành công và tải lại trạng thái thay đổi (`loadCommitState`).
 */
$('restore-scope').addEventListener('change', syncRestoreScope);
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
    const files = Array.from($('restore-tree').querySelectorAll('input[data-path]:checked'), (input) => input.dataset.path);
    if (scope === 'files' && files.length === 0) {
        showMsg($('restore-error'), 'Chọn ít nhất một tệp để khôi phục.', true);
        return;
    }
    pendingRestore = { cwd: repoCwd, scope, hash };
    if (scope === 'file') pendingRestore.file = file;
    if (scope === 'files') pendingRestore.files = files;
    $('rd-cwd').textContent = repoCwd;
    $('rd-scope').textContent = $('restore-scope').selectedOptions[0].textContent;
    $('rd-hash').textContent = hash;
    const review = $('rd-files');
    review.hidden = scope === 'repo';
    review.replaceChildren(...(scope === 'file' ? [file] : files).map((path) => {
        const item = document.createElement('li');
        item.textContent = path;
        return item;
    }));
    $('restore-dialog').showModal();
});
/**
 * Làm gì: Kiểm tra tệp đang mở trong Code & Blame có nằm trong phạm vi vừa khôi phục hay không.
 */
function isRestoredCodeFile(request, file) {
    if (!file) return false;
    if (request.scope === 'repo') return true;
    if (request.scope === 'file') return request.file === file;
    return request.scope === 'files' && Array.isArray(request.files) && request.files.includes(file);
}

/**
 * Làm gì: Đồng bộ lại trạng thái thay đổi, cây tệp Explorer và khung Code & Blame sau khi khôi phục.
 */
async function refreshViewsAfterRestore(request) {
    await loadCommitState();
    if (repoCwd !== request.cwd) return;
    if (typeof loadExplorerList === 'function') {
        await loadExplorerList().catch((err) => {
            if ($('explorer-error')) showMsg($('explorer-error'), err.message, true);
        });
    }
    if (repoCwd !== request.cwd) return;
    const openFile = typeof currentCodeFile === 'string' ? currentCodeFile : null;
    if (!openFile || !isRestoredCodeFile(request, openFile)) return;
    const removedByRepoRestore = request.scope === 'repo'
        && typeof explorerLoadedOnce === 'boolean' && explorerLoadedOnce
        && Array.isArray(explorerFiles) && !explorerFiles.includes(openFile);
    if (removedByRepoRestore) {
        if (selectedFile === openFile) {
            selectedFile = null;
            if (typeof renderExplorer === 'function') renderExplorer();
        }
        if ($('code-file')) $('code-file').value = '';
        if ($('code-body')) $('code-body').replaceChildren();
        if ($('code-meta')) $('code-meta').textContent = 'Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.';
        if (typeof resetCodeEditorState === 'function') resetCodeEditorState();
        return;
    }
    if (typeof loadCode === 'function') {
        $('code-file').value = openFile;
        await loadCode().catch((err) => {
            if ($('code-error')) showMsg($('code-error'), err.message, true);
        });
    }
}

$('rd-cancel').addEventListener('click', () => { pendingRestore = null; $('restore-dialog').close(); });
$('rd-confirm').addEventListener('click', async () => {
    if (!pendingRestore) return;
    const request = pendingRestore;
    $('rd-confirm').disabled = true;
    try {
        await api('/api/restore', request);
        pendingRestore = null;
        $('restore-dialog').close();
        showMsg($('restore-result'), 'Đã khôi phục thành công.', false);
        if (repoCwd === request.cwd) await refreshViewsAfterRestore(request);
        setStatus('ok', 'Đã khôi phục.');
    } catch (e) {
        $('restore-dialog').close();
        showMsg($('restore-error'), e.message, true);
        setStatus('error', e.message);
    } finally {
        $('rd-confirm').disabled = false;
    }
});
