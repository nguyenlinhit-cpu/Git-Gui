/**
 * Làm gì: Hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * Dùng đến:
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
 */
'use strict';



const LOG_PAGE = 20; // Số lượng commit tải mỗi lượt (mỗi trang)

/**
 * Làm gì: Cập nhật danh sách bản lưu có thể chọn để khôi phục.
 * Cách làm:
 * 1. Giữ lựa chọn hiện tại và đọc lịch sử đã tải.
 * 2. Dựng lại các lựa chọn với mã ngắn, ghi chú và mã đầy đủ đi kèm.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function syncRestoreCommitSelect() {
    const sel = $('restore-commit-select');
    sel.replaceChildren(new Option('— Chọn commit đã tải —', ''));
    for (const c of historyCommits) sel.appendChild(new Option(`${c.shortHash} — ${c.subject}`, c.hash));
}

/**
 * Làm gì: Tải thêm hoặc làm mới lịch sử Git của kho.
 * Cách làm:
 * 1. Nếu làm mới thì dọn danh sách và đặt lại số bản đã đọc.
 * 2. Tải đợt tiếp theo, bỏ kết quả cũ rồi bổ sung lịch sử và cập nhật nút tải thêm.
 * 3. Đồng bộ danh sách chọn bản lưu ở màn hình khôi phục và so sánh.
 * Dùng đến:
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/HistoryController.php: nhận yêu cầu xem lịch sử, so sánh thay đổi và tìm người sửa từng dòng.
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
