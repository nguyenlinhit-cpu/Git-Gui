/**
 * Làm gì: Chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * Dùng đến:
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/git/history/render-diff.js: dựng bảng nội dung trước và sau khi thay đổi mà không tạo quá nhiều dòng cùng lúc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - frontend/public/shared/navigation.js: chuyển các vùng làm việc và tải đúng nội dung khi người dùng đổi mục đang xem.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 */
'use strict';



/**
 * Làm gì: Ẩn/hiện các ô nhập Bản lưu A, Bản lưu B và hộp kiểm "Chỉ tệp đang chọn" cho khớp với chế độ so sánh hiện tại.
 * Cách làm:
 * 1. Đọc chế độ từ #diff-mode (worktree, staged, bản lưu, hoặc commits).
 * 2. Chỉ hiện Bản lưu A khi so sánh 2 bản lưu (commits), chỉ hiện Bản lưu B khi là bản lưu hoặc commits.
 * 3. Đổi nhãn thành "Bản lưu" (khi xem 1 bản lưu) hoặc "Bản lưu B" (khi so sánh 2 bản lưu), và khóa checkbox lọc tệp nếu chưa chọn tệp nào.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function syncDiffInputs() {
    const mode = $('diff-mode').value;
    $('diff-from-wrap').hidden = mode !== 'commits';
    $('diff-to-wrap').hidden = mode !== 'commit' && mode !== 'commits';
    $('diff-to-label').textContent = mode === 'commit' ? 'Commit' : 'Commit B';
    $('diff-file-filter').hidden = mode === 'commit';
    $('diff-selected-only').disabled = !selectedFile;
}

/**
 * Làm gì: Xóa kết quả so sánh và trạng thái đang chọn trước đó.
 * Cách làm:
 * 1. Hủy hiệu lực lần tải cũ và dọn bộ lọc.
 * 2. Xóa các hàng so sánh, thông tin tệp và lựa chọn đang giữ.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function clearDiffView() {
    diffSeq++;
    const output = $('diff-output');
    output.hidden = true;
    output.replaceWith(output.cloneNode(false));
    $('diff-summary').textContent = '';
    hideMsg($('diff-error'));
    /**
     * Làm gì: Dọn một phần bảng so sánh cũ rồi hẹn phần tiếp theo để giao diện còn phản hồi.
     */
    const clearBatch = () => {
        for (let count = 0; count < 12 && output.firstChild; count++) output.firstChild.remove();
        if (output.firstChild) setTimeout(clearBatch, 0);
    };
    setTimeout(clearBatch, 0);
}

/**
 * Làm gì: Cập nhật các bản lưu có thể chọn để so sánh.
 * Cách làm:
 * 1. Lấy danh sách lịch sử hiện tại và lựa chọn trước đó.
 * 2. Dựng lại các ô chọn, giữ lựa chọn còn hợp lệ và thêm cách nhập mã khác.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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

/**
 * Làm gì: Tải phần khác nhau theo chế độ so sánh đang chọn.
 * Cách làm:
 * 1. Đọc chế độ, bản lưu và phạm vi tệp rồi gửi yêu cầu.
 * 2. Bỏ phản hồi cũ, dựng kết quả hiện tại hoặc hiện lỗi đọc dữ liệu.
 * Dùng đến:
 * - frontend/public/git/history/render-diff.js: dựng bảng nội dung trước và sau khi thay đổi mà không tạo quá nhiều dòng cùng lúc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 */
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

/**
 * Làm gì: Mở phần so sánh của bản lưu vừa chọn.
 * Cách làm:
 * 1. Chuyển sang màn hình so sánh và đặt chế độ xem một bản lưu.
 * 2. Chọn mã bản lưu đó rồi tải nội dung khác nhau.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - frontend/public/shared/navigation.js: chuyển các vùng làm việc và tải đúng nội dung khi người dùng đổi mục đang xem.
 */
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

/**
 * Làm gì: Mở tab So sánh theo một chế độ bất kỳ (worktree, staged, bản lưu, commits) với tùy chọn lọc theo tệp đang chọn.
 * Cách làm:
 * 1. Chuyển sang tab 'diff', ẩn thanh bản lưu đơn lẻ, đặt #diff-mode và checkbox lọc tệp theo thông tin đưa vào.
 * 2. Đồng bộ các ô chọn bản lưu; nếu cần danh sách bản lưu mà lịch sử chưa tải lần nào thì tự.
 * 3. Gọi để hiển thị kết quả so sánh.
 * Dùng đến:
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - frontend/public/shared/navigation.js: chuyển các vùng làm việc và tải đúng nội dung khi người dùng đổi mục đang xem.
 */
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

/*
 * Chức năng: Gắn sự kiện tương tác cho toàn bộ thanh điều khiển So sánh (đổi chế độ, chọn commit từ danh sách,
 *            nhập tay mã commit, bật/tắt lọc 1 tệp, và bấm nút "So sánh").
 * Đầu vào / Đầu ra: Sự kiện `change` và `submit` trên các phần tử của `#diff-form`; tự động tải lại bảng Diff.
 * Gọi đến đâu: Gọi `openDiff`, `loadDiff`, `$`.
 * Cách hoạt động:
 *   Bước 1: Đổi `#diff-mode` -> gọi `openDiff()` với chế độ mới.
 *   Bước 2: Đổi hộp thả xuống Commit A/B -> nếu chọn `:manual:` thì hiện ô gõ tay và đặt con trỏ vào đó, ngược lại gán thẳng hash và tải diff.
 *   Bước 3: Đổi checkbox `#diff-selected-only`, sửa ô mã commit hoặc submit `#diff-form` -> gọi `loadDiff()`.
 */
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
