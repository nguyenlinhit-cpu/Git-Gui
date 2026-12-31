'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/files/restore-files.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Điều khiển tab "Khôi phục (Restore)" giúp người dùng đưa 1 tệp, nhiều tệp
 *   được tích chọn trên cây thư mục, hoặc toàn bộ kho Git quay về đúng trạng
 *   thái tại một commit cũ trong lịch sử. Trước khi thực thi, luôn bật hộp
 *   thoại xác nhận rõ ràng để tránh khôi phục nhầm gây mất dữ liệu đang làm dở.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nạp bởi `frontend/public/index.php` và gắn với vùng `#view-restore`
 *     (`workspace.php`) cùng hộp thoại xác nhận `#restore-dialog` (`dialogs.php`).
 *   - Được `open-repository.js` gọi `syncRestoreScope()` khi reset kho.
 *   - Gọi các API backend: `/api/explorer?cwd=...&tracked=1` (lấy cây tệp đang
 *     được Git theo dõi) và `/api/restore` (thực hiện lệnh khôi phục).
 *   - Gọi `buildFileTree()` (`browse-files.js`), `loadCommitState()`
 *     (`manage-changes.js`), và các hàm dùng chung từ `app.js` (`$`, `api`,
 *     `showMsg`, `hideMsg`, `setStatus`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: Khi người dùng chọn phạm vi (`file`, `files`, `repo`), `syncRestoreScope()`
 *           ẩn/hiện ô nhập 1 tệp hoặc tải cây tích chọn nhiều tệp (`renderRestoreTree`).
 *   Bước 2: Người dùng chọn commit từ danh sách hoặc dán mã hash đầy đủ (40 hoặc 64 ký tự hex).
 *   Bước 3: Khi bấm "Khôi phục", kiểm tra tính hợp lệ rồi lưu yêu cầu vào `pendingRestore`
 *           và bật hộp thoại `#restore-dialog` để người dùng rà soát lần cuối.
 *   Bước 4: Khi bấm "Xác nhận" trong hộp thoại, gửi POST `/api/restore` rồi tải lại
 *           trạng thái thay đổi của kho.
 * ============================================================================
 */

// Kiểm tra mã commit đầy đủ hợp lệ: 40 ký tự hex (SHA-1) hoặc 64 ký tự hex (SHA-256)
const FULL_HASH_RE = /^[a-f0-9]{40}$|^[a-f0-9]{64}$/i;
let restoreTreeRequest = 0; // Bộ đếm lượt tải cây tệp để tránh dữ liệu cũ ghi đè

/*
 * Chức năng: Tạo một mục chọn dạng `<label><input type="checkbox"> tên</label>` và chèn vào phần tử cha.
 * Đầu vào / Đầu ra: Nhận `parent` (thẻ chứa), `name` (nhãn hiển thị), `path` (đường dẫn tệp nếu là tệp, bỏ trống nếu là thư mục);
 *                   trả về thẻ `<input type="checkbox">` vừa tạo.
 * Gọi đến đâu: Thao tác trực tiếp DOM (`document.createElement`).
 * Cách hoạt động:
 *   Bước 1: Tạo thẻ `<label>` và `<input type="checkbox">`, gắn `data-path` nếu đây là tệp tin.
 *   Bước 2: Ghép checkbox + tên vào `<label>`, gắn vào `parent` rồi trả về checkbox để nơi gọi gắn thêm sự kiện.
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

/*
 * Chức năng: Vẽ đệ quy cây thư mục có ô tích chọn (checkbox) để người dùng chọn nhiều tệp cần khôi phục.
 *            Tích chọn thư mục cha sẽ tự tích/bỏ tích toàn bộ tệp và thư mục con bên trong.
 * Đầu vào / Đầu ra: Nhận `node` (nút cây do `buildFileTree()` tạo ra); trả về thẻ `<ul>` hoàn chỉnh.
 * Gọi đến đâu: Gọi `appendRestoreChoice()` và tự gọi đệ quy `renderRestoreTree(child)`.
 * Cách hoạt động:
 *   Bước 1: Tạo danh sách `<ul>`.
 *   Bước 2: Với từng thư mục con, dựng danh sách con trước, tạo checkbox thư mục kèm 2 quy tắc đồng bộ:
 *           - Đổi trạng thái thư mục cha -> gán trạng thái đó cho toàn bộ checkbox con bên trong.
 *           - Bỏ tích bất kỳ mục con nào -> tự bỏ tích thư mục cha để phản ánh đúng trạng thái.
 *   Bước 3: Sau đó vẽ toàn bộ các tệp nằm trực tiếp trong nút hiện tại (mỗi tệp mang `data-path`).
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

/*
 * Chức năng: Đồng bộ giao diện tab Khôi phục khi người dùng đổi phạm vi (`1 tệp`, `Nhiều tệp`, `Toàn bộ repo`)
 *            và tự tải cây tệp đang được Git theo dõi khi chọn chế độ `Nhiều tệp`.
 * Đầu vào / Đầu ra: Không nhận tham số (đọc `#restore-scope` và `repoCwd`); ẩn/hiện `#restore-file-wrap`, `#restore-tree` và vẽ cây tệp.
 * Gọi đến đâu: Gọi `hideMsg`, `api('/api/explorer?...')`, `buildFileTree` (`browse-files.js`), `renderRestoreTree`, `showMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Tăng `restoreTreeRequest`, ẩn/hiện ô nhập 1 tệp và khung cây nhiều tệp tương ứng với `scope`.
 *   Bước 2: Nếu không phải chế độ `files` hoặc chưa mở kho thì dừng.
 *   Bước 3: Gọi `/api/explorer?tracked=1` để lấy chỉ những tệp đang nằm trong Git; nếu là lượt mới nhất thì dựng cây tích chọn bằng `renderRestoreTree()`.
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
$('rd-cancel').addEventListener('click', () => { pendingRestore = null; $('restore-dialog').close(); });
$('rd-confirm').addEventListener('click', async () => {
    if (!pendingRestore) return;
    $('rd-confirm').disabled = true;
    try {
        await api('/api/restore', pendingRestore);
        pendingRestore = null;
        $('restore-dialog').close();
        showMsg($('restore-result'), 'Đã khôi phục thành công.', false);
        await loadCommitState();
        setStatus('ok', 'Đã khôi phục.');
    } catch (e) {
        $('restore-dialog').close();
        showMsg($('restore-error'), e.message, true);
        setStatus('error', e.message);
    } finally {
        $('rd-confirm').disabled = false;
    }
});
