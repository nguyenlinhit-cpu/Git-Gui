'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/history/read-history.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Tải và hiển thị danh sách lịch sử các lần lưu (`git log`) ở tab "Lịch sử"
 *   bên cột trái. Mỗi commit được trình bày như một tấm thẻ ghi mã ngắn, tiêu đề,
 *   tác giả và ngày giờ; bấm vào thẻ nào sẽ xem ngay chi tiết thay đổi của commit đó.
 *   File cũng tự động đổ danh sách commit vừa tải vào các ô chọn của tab So sánh
 *   và tab Khôi phục.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ `app.js` (khi mở tab Lịch sử hoặc Khôi phục), `open-repository.js`
 *     (khi mở kho mới), `manage-changes.js` (sau khi commit thành công),
 *     `compare-changes.js` (khi cần danh sách commit) và `restore-files.js`.
 *   - Gọi API backend: `/api/log` theo kiểu phân trang (`limit=20`, `skip=...`).
 *   - Gọi `showCommitDiff()` và `syncDiffCommitOptions()` (`compare-changes.js`),
 *     cùng các hàm tiện ích từ `app.js` (`$`, `api`, `showMsg`, `hideMsg`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `loadLog(reset)` gọi `/api/log` lấy 20 commit mỗi lần.
 *   Bước 2: Tạo từng thẻ `.log-card` chèn vào `#log-list` và gắn sự kiện bấm
 *           để mở bảng diff qua `showCommitDiff(c)`.
 *   Bước 3: Hiện/ẩn thông báo trống và nút "Tải thêm", đồng thời đồng bộ danh
 *           sách commit sang ô chọn của tab Khôi phục và tab So sánh.
 * ============================================================================
 */

const LOG_PAGE = 20; // Số lượng commit tải mỗi lượt (mỗi trang)

/*
 * Chức năng: Cập nhật hộp thả xuống `#restore-commit-select` ở tab Khôi phục bằng danh sách commit đã tải.
 * Đầu vào / Đầu ra: Không nhận tham số (đọc mảng toàn cục `historyCommits`); điền lại các thẻ `<option>`.
 * Gọi đến đâu: Gọi `$` (`app.js`).
 * Cách hoạt động:
 *   Bước 1: Xóa các tùy chọn cũ, chèn dòng mặc định "— Chọn commit đã tải —".
 *   Bước 2: Thêm từng commit trong `historyCommits` với nhãn `<shortHash> — <subject>` và giá trị là mã hash đầy đủ.
 */
function syncRestoreCommitSelect() {
    const sel = $('restore-commit-select');
    sel.replaceChildren(new Option('— Chọn commit đã tải —', ''));
    for (const c of historyCommits) sel.appendChild(new Option(`${c.shortHash} — ${c.subject}`, c.hash));
}

/*
 * Chức năng: Tải danh sách lịch sử commit từ máy chủ (làm mới từ đầu hoặc tải thêm trang kế tiếp) và vẽ ra cột Lịch sử.
 * Đầu vào / Đầu ra: Nhận `reset` (true để xóa danh sách cũ tải lại từ commit mới nhất; false để tải thêm 20 commit tiếp theo);
 *                   cập nhật mảng `historyCommits`, biến `logLoaded` và danh sách DOM `#log-list`.
 * Gọi đến đâu: Gọi `api('/api/log?...')`, `showCommitDiff`, `syncRestoreCommitSelect`, `syncDiffCommitOptions`, `hideMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Nếu chưa mở kho thì dừng; tăng `logSeq` để tránh lẫn phản hồi cũ và ẩn lỗi cũ.
 *   Bước 2: Nếu `reset = true`, đặt `logLoaded = 0`, xóa trắng `historyCommits` và `#log-list`.
 *   Bước 3: Gọi `/api/log` với `limit=20` và `skip=logLoaded`; nếu có yêu cầu mới hơn (`seq !== logSeq`) thì bỏ qua.
 *   Bước 4: Duyệt qua từng commit trả về, tạo thẻ nút `.log-card` (gồm mã hash ngắn, tiêu đề, tác giả và ngày giờ định dạng tiếng Việt)
 *           và gắn sự kiện click gọi `showCommitDiff(c)`.
 *   Bước 5: Cập nhật bộ đếm `logLoaded`, ẩn nút "Tải thêm" nếu số commit trả về ít hơn 20, rồi đồng bộ sang tab Khôi phục và So sánh.
 */
async function loadLog(reset) {
    if (!repoCwd) return;
    const seq = ++logSeq;
    hideMsg($('log-error'));
    if (reset) {
        logLoaded = 0;
        historyCommits = [];
        $('log-list').replaceChildren();
    }
    const { commits } = await api(`/api/log?cwd=${encodeURIComponent(repoCwd)}&limit=${LOG_PAGE}&skip=${logLoaded}`);
    if (seq !== logSeq) return;
    logLoadedOnce = true;

    for (const c of commits) {
        historyCommits.push(c);
        const li = document.createElement('li');
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'log-card' + (activeCommit?.hash === c.hash ? ' active' : '');
        card.title = c.body ? `${c.hash}\n${c.body}` : c.hash;

        const top = document.createElement('div');
        top.className = 'log-card-top';
        const hashChip = document.createElement('span');
        hashChip.className = 'hash-chip';
        hashChip.textContent = c.shortHash;
        const subject = document.createElement('strong');
        subject.className = 'log-subject';
        subject.textContent = c.subject;
        top.append(hashChip, subject);

        const meta = document.createElement('div');
        meta.className = 'log-meta muted';
        const dateStr = c.date ? new Date(c.date).toLocaleString('vi-VN') : '';
        meta.textContent = [c.author, dateStr].filter(Boolean).join(' · ');

        card.append(top, meta);
        card.addEventListener('click', () => showCommitDiff(c));
        li.appendChild(card);
        $('log-list').appendChild(li);
    }

    logLoaded += commits.length;
    $('log-empty').hidden = logLoaded !== 0;
    $('log-more').hidden = commits.length < LOG_PAGE;
    syncRestoreCommitSelect();
    syncDiffCommitOptions();
}

/*
 * Chức năng: Gắn sự kiện cho nút "Làm mới" lịch sử (`#history-refresh`) và nút "Tải thêm" (`#log-more`).
 * Đầu vào / Đầu ra: Sự kiện click trên 2 nút; tải lại từ đầu hoặc tải thêm 20 commit cũ hơn.
 * Gọi đến đâu: Gọi `loadLog`, `showMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Bấm `#history-refresh` gọi `loadLog(true)` để nạp lại danh sách commit mới nhất.
 *   Bước 2: Bấm `#log-more` khóa tạm nút, gọi `loadLog(false)` để nối thêm trang kế tiếp, rồi mở khóa lại nút.
 */
$('history-refresh').addEventListener('click', () => loadLog(true).catch((e) => showMsg($('log-error'), e.message, true)));
$('log-more').addEventListener('click', async () => {
    $('log-more').disabled = true;
    await loadLog(false).catch((e) => showMsg($('log-error'), e.message, true));
    $('log-more').disabled = false;
});
