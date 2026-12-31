'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/history/compare-changes.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Điều khiển toàn bộ tab "So sánh (Diff)" ở khu vực nội dung chính.
 *   Người dùng có thể chọn so sánh: thay đổi chưa stage (`worktree`), thay đổi
 *   đã stage (`staged`), thay đổi bên trong 1 commit (`commit`), hoặc so sánh
 *   giữa 2 commit bất kỳ (`commits`), đồng thời có thể lọc chỉ xem riêng 1 tệp
 *   đang chọn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ `app.js` (khi mở tab Diff, chuyển tab, hoặc khởi động),
 *     `manage-changes.js` (khi bấm vào 1 tệp thay đổi), `read-history.js`
 *     (khi bấm vào 1 commit trong lịch sử) và `open-repository.js` (khi reset kho).
 *   - Gọi API backend: `/api/diff` để lấy dữ liệu khác biệt giữa các phiên bản.
 *   - Gọi `renderDiff()` (`render-diff.js`) để vẽ bảng so sánh 2 cột Trước/Sau,
 *     `loadLog()` (`read-history.js`) để nạp danh sách commit vào ô chọn, và
 *     các hàm dùng chung từ `app.js` (`$`, `api`, `switchMainTab`, `showMsg`, `hideMsg`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `syncDiffInputs()` và `syncDiffCommitOptions()` ẩn/hiện đúng các ô
 *           chọn commit tương ứng với chế độ so sánh đang chọn.
 *   Bước 2: `loadDiff()` kiểm tra đủ tham số, ghép query gửi lên `/api/diff`
 *           và chuyển kết quả sang `renderDiff()`.
 *   Bước 3: `showCommitDiff()` và `openDiff()` là hai lối vào nhanh giúp mở
 *           ngay tab So sánh cho 1 commit hoặc 1 chế độ cụ thể.
 *   Bước 4: `clearDiffView()` dọn DOM diff theo từng đợt nhỏ để không làm giật
 *           màn hình khi rời khỏi một bản diff quá lớn.
 * ============================================================================
 */

/*
 * Chức năng: Ẩn/hiện các ô nhập Commit A, Commit B và hộp kiểm "Chỉ tệp đang chọn" cho khớp với chế độ so sánh hiện tại.
 * Đầu vào / Đầu ra: Không nhận tham số (đọc `#diff-mode` và biến `selectedFile`); cập nhật trạng thái ẩn/hiện trên thanh công cụ Diff.
 * Gọi đến đâu: Gọi `$` (`app.js`).
 * Cách hoạt động:
 *   Bước 1: Đọc chế độ từ `#diff-mode` (`worktree`, `staged`, `commit`, hoặc `commits`).
 *   Bước 2: Chỉ hiện Commit A khi so sánh 2 commit (`commits`), chỉ hiện Commit B khi là `commit` hoặc `commits`.
 *   Bước 3: Đổi nhãn thành "Commit" (khi xem 1 commit) hoặc "Commit B" (khi so sánh 2 commit), và khóa checkbox lọc tệp nếu chưa chọn tệp nào.
 */
function syncDiffInputs() {
    const mode = $('diff-mode').value;
    $('diff-from-wrap').hidden = mode !== 'commits';
    $('diff-to-wrap').hidden = mode !== 'commit' && mode !== 'commits';
    $('diff-to-label').textContent = mode === 'commit' ? 'Commit' : 'Commit B';
    $('diff-file-filter').hidden = mode === 'commit';
    $('diff-selected-only').disabled = !selectedFile;
}

/*
 * Chức năng: Xóa sạch vùng hiển thị kết quả so sánh hiện tại một cách êm mượt (tránh đơ trình duyệt với bản diff lớn).
 * Đầu vào / Đầu ra: Không nhận tham số; tăng `diffSeq`, thay thế nhanh thẻ `#diff-output` và gỡ dần các phần tử con cũ ở nền.
 * Gọi đến đâu: Gọi `$`, `hideMsg`, `setTimeout`.
 * Cách hoạt động:
 *   Bước 1: Tăng `diffSeq` để hủy mọi yêu cầu `/api/diff` đang chờ trả về.
 *   Bước 2: Ẩn `#diff-output` và thay nó ngay bằng một bản sao rỗng (`cloneNode(false)`) để giao diện phản hồi tức thì.
 *   Bước 3: Dùng `setTimeout` gỡ dần từng đợt 12 phần tử con khỏi cây DOM cũ đã tách ra, giúp giải phóng bộ nhớ mà không khựng khung hình.
 */
function clearDiffView() {
    diffSeq++;
    const output = $('diff-output');
    output.hidden = true;
    output.replaceWith(output.cloneNode(false));
    $('diff-summary').textContent = '';
    hideMsg($('diff-error'));
    // Gỡ dần các khối DOM cũ theo từng đợt nhỏ 12 phần tử để không làm treo luồng giao diện
    const clearBatch = () => {
        for (let count = 0; count < 12 && output.firstChild; count++) output.firstChild.remove();
        if (output.firstChild) setTimeout(clearBatch, 0);
    };
    setTimeout(clearBatch, 0);
}

/*
 * Chức năng: Đổ danh sách các commit đã tải (`historyCommits`) vào 2 hộp thả xuống Commit A và Commit B,
 *            đồng thời hỗ trợ chế độ "Nhập mã khác…" khi người dùng gõ tay một mã hash chưa nằm trong danh sách.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật `#diff-from-choice`, `#diff-to-choice` và ẩn/hiện ô gõ tay tương ứng.
 * Gọi đến đâu: Gọi `$` và đọc mảng toàn cục `historyCommits`.
 * Cách hoạt động:
 *   Bước 1: Duyệt qua cả 2 ô `'diff-from'` và `'diff-to'`.
 *   Bước 2: Kiểm tra mã hash đang nhập có tồn tại trong `historyCommits` không; nếu không thì bật chế độ `:manual:` (nhập tay).
 *   Bước 3: Xây lại danh sách `<option>` gồm: gợi ý mặc định, tất cả commit đã tải, và mục "Nhập mã khác…", rồi đồng bộ trạng thái hiển thị của ô nhập tay.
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

/*
 * Chức năng: Gửi yêu cầu lấy nội dung so sánh (diff) từ máy chủ theo chế độ và tham số người dùng đang chọn, rồi vẽ ra màn hình.
 * Đầu vào / Đầu ra: Không nhận tham số (đọc từ form `#diff-form`); vẽ kết quả qua `renderDiff()` hoặc hiện thông báo nhắc/lỗi.
 * Gọi đến đâu: Gọi `api('/api/diff?...')`, `renderDiff` (`render-diff.js`), `showMsg`, `hideMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Nếu chưa mở kho thì dừng; ẩn lỗi cũ và tăng `diffSeq`.
 *   Bước 2: Nếu chế độ cần chọn commit mà người dùng chưa điền đủ Commit A/B thì hiện câu hướng dẫn ngắn và ẩn vùng kết quả.
 *   Bước 3: Ghép các tham số `cwd`, `mode`, `from`, `to`, và `path` (nếu bật "Chỉ tệp đang chọn") rồi gọi `/api/diff`.
 *   Bước 4: Nếu vẫn là lượt tải mới nhất (`seq === diffSeq`), gọi `renderDiff(diff)`; nếu lỗi thì hiện lên `#diff-error`.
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

/*
 * Chức năng: Mở ngay tab So sánh để xem toàn bộ thay đổi của một commit cụ thể khi người dùng bấm vào thẻ commit trong tab Lịch sử.
 * Đầu vào / Đầu ra: Nhận đối tượng `commit` (`{ hash, shortHash, subject }`); đánh dấu thẻ commit đang chọn và tải diff của commit đó.
 * Gọi đến đâu: Gọi `switchMainTab('diff')`, `syncDiffCommitOptions()`, `syncDiffInputs()`, `loadDiff()`.
 * Cách hoạt động:
 *   Bước 1: Lưu `activeCommit = commit`, chuyển sang tab chính `'diff'`, hiện thanh thông tin `#diff-commit-bar`.
 *   Bước 2: Tô sáng đúng thẻ `.log-card` tương ứng bên cột Lịch sử.
 *   Bước 3: Chuyển `#diff-mode` sang `'commit'`, điền mã hash vào `#diff-to`, bỏ lọc 1 tệp, đồng bộ giao diện rồi gọi `loadDiff()`.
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

/*
 * Chức năng: Mở tab So sánh theo một chế độ bất kỳ (`worktree`, `staged`, `commit`, `commits`) với tùy chọn lọc theo tệp đang chọn.
 * Đầu vào / Đầu ra: Nhận `mode` (chuỗi chế độ) và `opts` (tùy chọn `{ onlySelected }`); chuyển tab, chuẩn bị danh sách commit và tải diff.
 * Gọi đến đâu: Gọi `switchMainTab('diff')`, `syncDiffCommitOptions()`, `syncDiffInputs()`, `loadLog(true)`, `loadDiff()`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Chuyển sang tab `'diff'`, ẩn thanh commit đơn lẻ, đặt `#diff-mode` và checkbox lọc tệp theo tham số.
 *   Bước 2: Đồng bộ các ô chọn commit; nếu cần danh sách commit mà lịch sử chưa tải lần nào thì tự gọi `loadLog(true)`.
 *   Bước 3: Gọi `loadDiff()` để hiển thị kết quả so sánh.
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
