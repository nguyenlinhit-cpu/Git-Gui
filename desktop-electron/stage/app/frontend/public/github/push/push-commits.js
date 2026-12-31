'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (push-commits.js)
 * ============================================================================
 * - Điều khiển màn hình "Push commit lên GitHub": cho phép người dùng chọn một
 *   thư mục Git trên máy tính, xem trước các tệp đã commit, chọn gửi tất cả tệp,
 *   chỉ 1 tệp hay nhiều tệp theo cây thư mục, kiểm tra xung đột với remote rồi
 *   đẩy (push) lên nhánh đích trên GitHub.
 * - Hình dung đơn giản: Giống một "bàn kiểm hàng trước khi giao" — bạn chọn kho
 *   hàng trên máy, chọn chi nhánh nhận trên GitHub, tích chọn món nào muốn gửi
 *   (hệ thống tự cảnh báo nếu món đó đã bị ai sửa trên GitHub), rồi bấm gửi.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi hàm `resetGitHubPush()` và `refreshGitHubPushStatus()` từ
 *   `manage-github.js`, `manage-branches.js`, `collaborators/manage-collaborators.js`,
 *   `history/read-history.js`, `issues/issue-view.js`.
 * - Gọi API backend:
 *   + `POST /api/github/push-preview` để so sánh repo trên máy với nhánh đích trên GitHub.
 *   + `POST /api/github/push` để thực sự đẩy các tệp đã chọn lên GitHub.
 * - Gọi hàm dùng chung: `buildFileTree()`, `renderRestoreTree()`, `pickDirectoryPath()`,
 *   `syncGitHubBranchPickers()` (từ `branch-picker.js`), `api()`, `$()`, `showMsg()`,
 *   `hideMsg()`, `setStatus()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khi người dùng mở một repo GitHub có quyền ghi (`canPush`), nút Push sẽ sáng lên.
 * 2. Bấm Push -> mở màn hình `#gh-push-panel`, tự điền thư mục Git đang mở (`repoCwd`)
 *    và tải bản xem trước (`loadGitHubPushPreview`) để biết danh sách tệp, thông điệp
 *    commit và các tệp xung đột (nếu có).
 * 3. Người dùng chọn chế độ tệp (Tất cả / 1 tệp / Nhiều tệp), có thể chỉnh nội dung
 *    thông điệp commit rồi bấm Push; trong lúc gửi có bộ đếm giây chạy trực tiếp.
 * ============================================================================
 */

// Số thứ tự phiên làm việc để loại bỏ kết quả trả về muộn khi người dùng đổi nhánh/thư mục.
let ghPushSeq = 0;
// Đường dẫn thư mục Git trên máy đang được chọn làm nguồn push.
let ghPushCwd = null;
// Ảnh chụp dữ liệu xem trước mới nhất từ backend ({ cwd, owner, repo, branch, head, target, files, conflicts, canPush, diverged, ... }).
let ghPushSnapshot = null;
// Cờ khóa giao diện trong lúc đang thực hiện đẩy dữ liệu lên GitHub.
let ghPushBusy = false;
// Chế độ chọn tệp hiện tại: 'all' (tất cả), 'single' (1 tệp), hoặc 'multiple' (chọn nhiều tệp theo cây).
let ghPushFileScope = 'all';
// Cờ đánh dấu cây chọn nhiều tệp đã được dựng DOM hay chưa (dựng lười khi cần để tránh giật).
let ghPushTreeReady = false;

/**
 * Chức năng: Lấy danh sách đường dẫn các tệp đang được người dùng chọn để push tùy theo chế độ ('all', 'single', 'multiple').
 * Đầu vào / Đầu ra:
 *   - Đầu vào: Không có tham số (đọc từ `ghPushSnapshot`, `ghPushFileScope` và DOM).
 *   - Đầu ra: Mảng chuỗi đường dẫn tệp sẽ gửi lên GitHub (rỗng nếu chưa có bản xem trước).
 * Gọi đến đâu: Đọc DOM `#gh-push-single` và các ô checkbox đã tích trong `#gh-push-tree` qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu chưa có bản xem trước (`ghPushSnapshot`), trả về mảng rỗng.
 *   - Bước 2: Nếu chế độ là `'all'`, trả về toàn bộ danh sách tệp có trong bản xem trước.
 *   - Bước 3: Nếu chế độ là `'single'`, chỉ lọc lấy đúng tệp đang chọn ở dropdown `#gh-push-single`.
 *   - Bước 4: Nếu chế độ là `'multiple'`, lấy thuộc tính `data-path` của mọi checkbox đang được tích trong cây `#gh-push-tree`.
 */
function selectedGitHubPushFiles() {
    if (!ghPushSnapshot) return [];
    if (ghPushFileScope === 'all') return ghPushSnapshot.files;
    if (ghPushFileScope === 'single') return ghPushSnapshot.files.filter(path => path === $('gh-push-single').value);
    return [...$('gh-push-tree').querySelectorAll('input[data-path]:checked')].map(input => input.dataset.path);
}

/**
 * Chức năng: Cập nhật giao diện chọn tệp, đếm số tệp đã chọn, phát hiện tệp bị xung đột trên remote và khóa/mở nút "Push".
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật DOM của `#gh-push-single-wrap`, `#gh-push-tree`, `#gh-push-selection-count` và `#gh-push-send`.
 * Gọi đến đâu: Gọi `buildFileTree()`, `renderRestoreTree()`, `selectedGitHubPushFiles()` và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Chỉ khi người dùng thực sự chuyển sang chế độ `'multiple'` hoặc `'single'` mới dựng DOM cây/dropdown (tải lười để tăng tốc độ).
 *   - Bước 2: Lấy danh sách tệp đang chọn, ẩn/hiện đúng khung điều khiển theo chế độ.
 *   - Bước 3: Hiển thị số lượng tệp đã chọn và kiểm tra xem trong các tệp đã chọn có tệp nào nằm trong `ghPushSnapshot.conflicts` không.
 *   - Bước 4: Khóa nút "Push" nếu đang bận, không thể push, chưa chọn tệp nào hoặc có tệp bị xung đột (kèm câu cảnh báo rõ ràng).
 */
function updateGitHubPushSelection() {
    // Dựng lười cây thư mục checkbox để tránh treo giao diện nếu người dùng chỉ push tất cả tệp.
    if (ghPushSnapshot && ghPushFileScope === 'multiple' && !ghPushTreeReady) {
        $('gh-push-tree').replaceChildren(renderRestoreTree(buildFileTree(ghPushSnapshot.files)));
        ghPushTreeReady = true;
    }
    if (ghPushSnapshot && ghPushFileScope === 'single' && !$('gh-push-single').options.length) {
        $('gh-push-single').replaceChildren(...ghPushSnapshot.files.map(path => new Option(path, path)));
    }
    const files = selectedGitHubPushFiles();
    $('gh-push-single-wrap').hidden = ghPushFileScope !== 'single';
    $('gh-push-tree').hidden = ghPushFileScope !== 'multiple';
    $('gh-push-selection-count').textContent = `Đã chọn ${files.length} / ${ghPushSnapshot?.files.length || 0} tệp`;
    const conflict = files.some(path => ghPushSnapshot?.conflicts?.includes(path));
    $('gh-push-send').disabled = ghPushBusy || !ghPushSnapshot?.canPush || !files.length || conflict;
    if (conflict) $('gh-push-selection-count').textContent += ' · Có tệp đã thay đổi trên remote; hãy đồng bộ hoặc bỏ chọn tệp đó.';
}

/**
 * Chức năng: Gắn sự kiện cho các nút chuyển chế độ chọn tệp (Tất cả / Một tệp / Nhiều tệp).
 * Đầu vào / Đầu ra: Lắng nghe `click` trên các nút `[data-push-file-scope]`; cập nhật `ghPushFileScope`, trạng thái nút đang bật và gọi `updateGitHubPushSelection()`.
 * Gọi đến đâu: Gọi `updateGitHubPushSelection()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu đang trong quá trình push.
 *   - Bước 2: Lưu phạm vi mới từ `data-push-file-scope`, bật lớp `.active` và `aria-pressed` cho đúng nút vừa bấm.
 *   - Bước 3: Gọi `updateGitHubPushSelection()` để vẽ khung chọn tương ứng và tính lại số tệp.
 */
$('gh-push-file-modes').querySelectorAll('[data-push-file-scope]').forEach(button => {
    button.addEventListener('click', () => {
        if (ghPushBusy) return;
        ghPushFileScope = button.dataset.pushFileScope;
        $('gh-push-file-modes').querySelectorAll('[data-push-file-scope]').forEach(item => {
            item.classList.toggle('active', item === button);
            item.setAttribute('aria-pressed', String(item === button));
        });
        updateGitHubPushSelection();
    });
});
// Khi người dùng đổi tệp trong dropdown hoặc tích/bỏ tích checkbox trong cây, cập nhật lại số lượng và kiểm tra xung đột.
$('gh-push-files-controls').addEventListener('change', updateGitHubPushSelection);

/**
 * Chức năng: Dọn sạch cây checkbox và dropdown chọn tệp cũ theo từng lô nhỏ để tránh làm đơ trình duyệt (đặc biệt là WebKit/Tauri khi repo có hàng nghìn tệp).
 * Đầu vào / Đầu ra: Không có tham số / đầu ra; thay thế `#gh-push-tree` và `#gh-push-single` bằng bản sao rỗng rồi giải phóng các nút cũ dần dần.
 * Gọi đến đâu: Dùng `cloneNode(false)`, `replaceWith()`, `setTimeout()`.
 * Cách hoạt động:
 *   - Bước 1: Đặt lại cờ `ghPushTreeReady = false`.
 *   - Bước 2: Tách ngay hai khung DOM cũ khỏi trang bằng cách thay bằng phần tử rỗng giống hệt, gom các nút con cũ vào mảng `retired`.
 *   - Bước 3: Xóa dần từng lô 100 nút bằng `setTimeout(..., 0)` để nhường luồng chính cho giao diện vẽ mượt mà.
 */
function clearGitHubPushChoices() {
    ghPushTreeReady = false;
    const retired = [];
    for (const id of ['gh-push-tree', 'gh-push-single']) {
        const output = $(id);
        output.replaceWith(output.cloneNode(false));
        for (const node of output.querySelectorAll('*')) retired.push(node);
    }
    // Detach first so WebKit can show the repository before disposing thousands of controls.
    const clearBatch = () => {
        for (let count = 0; count < 100 && retired.length; count++) retired.pop().remove();
        if (retired.length) setTimeout(clearBatch, 0);
    };
    if (retired.length) setTimeout(clearBatch, 0);
}

/**
 * Chức năng: Đặt lại toàn bộ trạng thái của màn hình Push khi thoát hoặc chuyển sang repo/màn hình khác.
 * Đầu vào / Đầu ra: Không nhận tham số; xóa `ghPushCwd`, `ghPushSnapshot`, tăng `ghPushSeq`, khóa nút Push và dọn danh sách chọn tệp.
 * Gọi đến đâu: Gọi `clearGitHubPushChoices()` và `updateGitHubPushSelection()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `ghPushSeq` để hủy hiệu lực mọi yêu cầu mạng cũ.
 *   - Bước 2: Xóa thư mục nguồn, bản xem trước và giải phóng danh sách tệp cũ.
 *   - Bước 3: Khóa các nút Push và cập nhật lại bộ đếm về 0.
 */
function resetGitHubPush() {
    ghPushSeq++;
    ghPushCwd = null;
    ghPushSnapshot = null;
    clearGitHubPushChoices();
    $('github-push-btn').disabled = true;
    $('gh-push-send').disabled = true;
    updateGitHubPushSelection();
}

/**
 * Chức năng: Cập nhật trạng thái bật/tắt và chú thích (tooltip) cho nút "Push" ở thanh thao tác repository.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật `#github-push-btn`.
 * Gọi đến đâu: Đọc các biến toàn cục `ghPushBusy`, `ghAuthenticated`, `ghActiveRepo`.
 * Cách hoạt động:
 *   - Bước 1: Chỉ bật nút khi không đang bận, đã đăng nhập GitHub và repo đang xem cho phép push (`canPush === true`).
 *   - Bước 2: Đặt nội dung `title` giải thích lý do nếu bị khóa hoặc hướng dẫn ngắn nếu được phép dùng.
 */
function refreshGitHubPushStatus() {
    const button = $('github-push-btn');
    button.disabled = ghPushBusy || !ghAuthenticated || ghActiveRepo?.canPush !== true;
    button.title = button.disabled ? 'Đăng nhập tài khoản có quyền ghi repository để push.' : 'Chọn thư mục nguồn và nhánh đích để push; có thể chọn nhánh khác.';
}

/**
 * Chức năng: Tải bản xem trước (preview) các tệp đã commit từ thư mục Git trên máy so với nhánh đích trên GitHub.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi cập nhật `ghPushSnapshot`, danh sách tệp, thông điệp commit và cảnh báo (nếu nhánh đích bị rẽ nhánh).
 * Gọi đến đâu: Gọi API `POST /api/github/push-preview` qua `api()`, gọi `clearGitHubPushChoices()`, `updateGitHubPushSelection()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu đang bận hoặc chưa mở repo; nếu chưa chọn thư mục Git nguồn (`ghPushCwd`) thì hiển thị lời nhắc chọn thư mục.
 *   - Bước 2: Tăng `ghPushSeq`, xóa sạch bản xem trước cũ và hiển thị trạng thái "Đang kiểm tra nhánh đích…".
 *   - Bước 3: Gửi `cwd`, `owner`, `repo`, `branch` lên `/api/github/push-preview`.
 *   - Bước 4: Kiểm tra lại `seq`, `cwd`, `active` còn khớp không (chống race condition). Nếu khớp thì lưu vào `ghPushSnapshot`, điền tóm tắt, thông điệp commit mặc định và danh sách tệp.
 *   - Bước 5: Gọi `updateGitHubPushSelection()`; báo lỗi nếu nhánh đích đã có commit mới (`preview.diverged`) hoặc ghi chú nếu không có tệp mới để gửi.
 *   - Bước 6: Nếu API báo lỗi thì hiện thông báo lỗi; khối `finally` mở lại nút xem trước.
 */
async function loadGitHubPushPreview() {
    if (ghPushBusy || !ghActiveRepo) return;
    if (!ghPushCwd) {
        $('gh-push-summary').textContent = 'Chọn thư mục Git nguồn để tải các tệp đã commit.';
        return;
    }
    const seq = ++ghPushSeq;
    const cwd = ghPushCwd;
    const active = ghActiveRepo;
    ghPushSnapshot = null;
    $('gh-push-send').disabled = true;
    $('gh-push-preview').disabled = true;
    $('gh-push-summary').textContent = 'Đang kiểm tra nhánh đích…';
    clearGitHubPushChoices();
    updateGitHubPushSelection();
    $('gh-push-messages').value = '';
    $('gh-push-files').textContent = '';
    hideMsg($('gh-push-error'));
    hideMsg($('gh-push-result'));
    try {
        const { preview } = await api('/api/github/push-preview', {
            cwd, owner: active.owner, repo: active.repo, branch: $('gh-push-branch').value.trim(),
        });
        // Bỏ qua kết quả nếu người dùng đã đổi thư mục nguồn, đổi nhánh hoặc chuyển sang repo khác.
        if (seq !== ghPushSeq || cwd !== ghPushCwd || active !== ghActiveRepo) return;
        ghPushSnapshot = {cwd, owner: active.owner, repo: active.repo, ...preview};
        $('gh-push-summary').textContent = `${active.owner}/${active.repo} · Nhánh đích: ${preview.branch} · ${preview.files.length} tệp có thể chọn`;
        $('gh-push-messages').value = preview.latestMessage ?? preview.commits.find(commit => commit.hash === preview.head)?.message ?? '';
        $('gh-push-files').textContent = preview.files.join('\n');
        $('gh-push-files-summary').textContent = `${preview.files.length} tệp thay đổi đã commit trên máy`;
        updateGitHubPushSelection();
        if (preview.diverged) showMsg($('gh-push-error'), 'Nhánh đích có commit mới. Hãy đồng bộ lịch sử ở repo trên máy trước khi push.', true);
        else if (!preview.canPush) $('gh-push-summary').textContent += ' · Không có tệp mới để gửi.';
    } catch (error) {
        if (seq === ghPushSeq) {
            $('gh-push-summary').textContent = 'Chưa tải được bản xem trước.';
            showMsg($('gh-push-error'), error.message, true);
        }
    } finally {
        if (seq === ghPushSeq) $('gh-push-preview').disabled = false;
    }
}

/**
 * Chức năng: Mở màn hình Push cho repository đang xem, nạp sẵn danh sách nhánh đích và thư mục Git cục bộ hiện tại.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-push-btn`; ẩn các màn hình con khác, mở `#gh-push-panel` và tự động tải bản xem trước.
 * Gọi đến đâu: Gọi `resetGitHubPush()`, các hàm reset của module khác (`resetGitHubCollaborators`, `resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`), `syncGitHubBranchPickers()`, `refreshGitHubPushStatus()` và `loadGitHubPushPreview()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa đăng nhập, không có quyền push hoặc đang bận.
 *   - Bước 2: Reset trạng thái cũ, mặc định lấy `repoCwd` (repo cục bộ đang mở ở tab Explorer) làm thư mục nguồn.
 *   - Bước 3: Ẩn màn hình chi tiết repo và các màn hình con khác, hiển thị bảng Push.
 *   - Bước 4: Sao chép danh sách nhánh từ `#gh-detail-branch` sang `#gh-push-branch`, đảm bảo nhánh mặc định có trong danh sách rồi đồng bộ bộ chọn nhánh.
 *   - Bước 5: Gọi `loadGitHubPushPreview()` để kiểm tra ngay các tệp có thể gửi.
 */
$('github-push-btn').addEventListener('click', () => {
    if (!ghAuthenticated || !ghActiveRepo || ghActiveRepo.canPush !== true || ghPushBusy) return;
    resetGitHubPush();
    ghPushCwd = repoCwd;
    $('gh-push-source').value = ghPushCwd || '';
    if (typeof resetGitHubCollaborators === 'function') resetGitHubCollaborators();
    if (typeof resetGitHubHistory === 'function') resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    $('gh-repo-detail').hidden = true;
    $('gh-push-panel').hidden = false;
    hideMsg($('gh-push-error'));
    hideMsg($('gh-push-result'));
    $('gh-push-summary').textContent = 'Đang đọc nhánh trên máy…';
    $('gh-push-messages').value = '';
    $('gh-push-files').textContent = '';
    const branches = $('gh-push-branch');
    branches.replaceChildren();
    branches.disabled = true;
    for (const option of $('gh-detail-branch').options) branches.appendChild(new Option(option.textContent, option.value));
    syncGitHubBranchPickers();
    const defaultBranch = ghActiveRepo.branch || 'main';
    if (![...branches.options].some(option => option.value === defaultBranch)) {
        branches.appendChild(new Option(defaultBranch, defaultBranch));
    }
    branches.value = defaultBranch;
    branches.disabled = false;
    $('gh-push-preview').disabled = false;
    refreshGitHubPushStatus();
    syncGitHubBranchPickers();
    loadGitHubPushPreview();
});

/**
 * Chức năng: Cho phép người dùng mở hộp thoại chọn một thư mục Git khác trên máy làm nguồn để push.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-push-choose-source`; cập nhật `ghPushCwd` và tải lại bản xem trước.
 * Gọi đến đâu: Gọi `pickDirectoryPath()`, `loadGitHubPushPreview()` và `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu đang bận; ghi nhớ repo và phiên hiện tại (`active`, `seq`).
 *   - Bước 2: Mở hộp thoại chọn thư mục hệ thống qua `pickDirectoryPath()`.
 *   - Bước 3: Nếu người dùng chọn được đường dẫn và ngữ cảnh chưa đổi, cập nhật `ghPushCwd`, hiển thị lên ô `#gh-push-source` và gọi `loadGitHubPushPreview()`.
 */
$('gh-push-choose-source').addEventListener('click', async () => {
    if (ghPushBusy) return;
    const active = ghActiveRepo;
    const seq = ghPushSeq;
    try {
        const path = await pickDirectoryPath(ghPushCwd || '');
        if (!path || active !== ghActiveRepo || seq !== ghPushSeq) return;
        ghPushCwd = path;
        $('gh-push-source').value = path;
        await loadGitHubPushPreview();
    } catch (error) {
        if (active === ghActiveRepo && seq === ghPushSeq) showMsg($('gh-push-error'), error.message, true);
    }
});

// Nút "Quay lại": dọn trạng thái Push, ẩn bảng Push và quay về màn hình chi tiết repository.
$('gh-push-back').addEventListener('click', () => {
    resetGitHubPush();
    $('gh-push-panel').hidden = true;
    $('gh-repo-detail').hidden = false;
    refreshGitHubPushStatus();
});
// Nút "Tải lại xem trước" và sự kiện đổi nhánh đích đều gọi lại `loadGitHubPushPreview()`.
$('gh-push-preview').addEventListener('click', loadGitHubPushPreview);
$('gh-push-branch').addEventListener('change', loadGitHubPushPreview);

/**
 * Chức năng: Gửi các tệp đã chọn từ thư mục Git cục bộ lên nhánh đích trên GitHub, đồng thời hiển thị tiến trình đếm giây trực tiếp.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `event` (sự kiện `submit` của biểu mẫu `#gh-push-form`).
 *   - Đầu ra: Đẩy tệp lên GitHub, hiển thị kết quả thành công (hoặc lỗi nếu thất bại) và vô hiệu hóa bản xem trước cũ để buộc tải lại trước khi push lần tiếp theo.
 * Gọi đến đâu: Gọi API `POST /api/github/push` qua `api()`, gọi `selectedGitHubPushFiles()`, `syncGitHubBranchPickers()`, `refreshGitHubPushStatus()`, `showMsg()`, `hideMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra hàng loạt điều kiện an toàn (không bận, bản xem trước còn hợp lệ, đúng thư mục, đúng repo, đúng nhánh, có ít nhất 1 tệp và không có tệp xung đột).
 *   - Bước 2: Bật cờ `ghPushBusy = true`, khóa toàn bộ điều khiển trên form và khởi chạy bộ đếm giây (`setInterval`) báo tiến độ từng giây.
 *   - Bước 3: Gửi yêu cầu tới `/api/github/push` kèm thông tin commit, nhánh, thông điệp và danh sách tệp.
 *   - Bước 4: Khi thành công, báo trạng thái OK, ghi chú giữ nguyên commit trên máy và đặt `ghPushSnapshot = null`.
 *   - Bước 5: Nếu lỗi, hiện thông báo nhắc tải lại bản xem trước; khối `finally` luôn dừng bộ đếm giây và mở khóa lại các nút điều khiển.
 */
$('gh-push-form').addEventListener('submit', async event => {
    event.preventDefault();
    // Kiểm tra chặt chẽ để đảm bảo bản xem trước (snapshot) khớp hoàn toàn với lựa chọn hiện tại trên màn hình.
    if (ghPushBusy || !ghPushSnapshot?.canPush || ghPushCwd !== ghPushSnapshot.cwd || !ghActiveRepo
        || ghActiveRepo.canPush !== true || !ghAuthenticated
        || ghActiveRepo.owner !== ghPushSnapshot.owner || ghActiveRepo.repo !== ghPushSnapshot.repo
        || $('gh-push-branch').value.trim() !== ghPushSnapshot.branch) return;
    const snapshot = ghPushSnapshot;
    const files = selectedGitHubPushFiles();
    if (!files.length || files.some(path => snapshot.conflicts?.includes(path))) return;
    const seq = ++ghPushSeq;
    ghPushBusy = true;
    $('gh-push-send').disabled = true;
    $('gh-push-preview').disabled = true;
    $('gh-push-choose-source').disabled = true;
    $('gh-push-branch').disabled = true;
    syncGitHubBranchPickers();
    $('gh-push-messages').disabled = true;
    $('gh-push-files-controls').disabled = true;
    $('gh-push-send').textContent = 'Đang push…';
    hideMsg($('gh-push-error'));
    const started = Date.now();
    // Cập nhật số giây đã trôi qua để người dùng biết ứng dụng vẫn đang xử lý với tệp lớn/mạng chậm.
    const showProgress = () => {
        if (seq !== ghPushSeq) return;
        const seconds = Math.floor((Date.now() - started) / 1000);
        showMsg($('gh-push-result'), `Đang xử lý và gửi ${files.length} tệp lên ${snapshot.owner}/${snapshot.repo} · ${seconds} giây. Tệp lớn hoặc mạng chậm có thể mất vài phút.`);
    };
    showProgress();
    setStatus('busy', `Đang push ${files.length} tệp lên ${snapshot.owner}/${snapshot.repo}…`);
    const progressTimer = setInterval(showProgress, 1000);
    try {
        const {push} = await api('/api/github/push', {cwd: snapshot.cwd, owner: snapshot.owner, repo: snapshot.repo,
            branch: snapshot.branch, head: snapshot.head, target: snapshot.target, message: $('gh-push-messages').value, files});
        setStatus('ok', `Đã push lên ${snapshot.owner}/${snapshot.repo}, nhánh ${push.branch}.`);
        if (seq === ghPushSeq) {
            showMsg($('gh-push-result'), 'Push thành công.' + (push.warning ? ' ' + push.warning : ''));
            $('gh-push-summary').textContent = `Đã gửi ${files.length} tệp được chọn. Commit trên máy được giữ nguyên.`;
            ghPushSnapshot = null;
        }
    } catch (error) {
        if (seq === ghPushSeq) {
            ghPushSnapshot = null;
            hideMsg($('gh-push-result'));
            showMsg($('gh-push-error'), error.message + ' Hãy tải lại bản xem trước trước khi thử lại.', true);
            setStatus('error', error.message);
        }
    } finally {
        clearInterval(progressTimer);
        ghPushBusy = false;
        $('gh-push-send').textContent = 'Push';
        $('gh-push-preview').disabled = false;
        $('gh-push-choose-source').disabled = false;
        $('gh-push-branch').disabled = false;
        syncGitHubBranchPickers();
        $('gh-push-messages').disabled = false;
        $('gh-push-files-controls').disabled = false;
        refreshGitHubPushStatus();
    }
});
// Khi người dùng quay lại cửa sổ ứng dụng, đồng bộ lại trạng thái nút Push.
window.addEventListener('focus', refreshGitHubPushStatus);
