/* --- Tham chiếu các nút chuyển tab và biến quản lý khung Phân tích (Analysis) --- */
const sideTabBtns = document.querySelectorAll('[data-side-tab]');
const mainTabBtns = document.querySelectorAll('[data-main-tab]');
const sidebarEl = document.querySelector('.sidebar');
const mainTabsBar = document.querySelector('.main-tabs');
let lastMainTab = 'code';
/*
 * Chức năng: Chuyển đổi khu vực làm việc theo nút được bấm trên thanh biểu tượng ngoài cùng bên trái
 *            (Explorer, Thay đổi, Lịch sử, Phân tích, GitHub).
 * Đầu vào / Đầu ra: Nhận `name` ('explorer' | 'changes' | 'history' | 'analysis' | 'github'); cập nhật hiển thị sidebar, màn hình chính và tải dữ liệu cần thiết.
 * Gọi đến đâu: Gọi `clearDiffView`, `openAnalysisView`, `loadGitHubStatus`, `switchMainTab`, `loadCommitState`, `loadLog`, `loadExplorerList`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Nếu trước đó đang mở tab Diff, dọn giao diện diff và đặt lại tab chính về `'code'`.
 *   Bước 2: Đánh dấu nút đang chọn trên thanh bên trái, ẩn/hiện cột sidebar và đúng panel con (`side-explorer`, `side-changes`, `side-history`, `side-github`).
 *   Bước 3: Nếu chọn `'analysis'` hoặc `'github'`, ẩn thanh tab chính và 3 màn hình code/diff/restore, rồi mở chế độ Phân tích hoặc tải trạng thái GitHub.
 *   Bước 4: Nếu chọn các tab Git cục bộ, hiện lại tab chính trước đó (`lastMainTab`); khi đã mở kho (`repoCwd !== null`) thì tự động tải dữ liệu tương ứng nếu chưa tải.
 */
function switchSideTab(name) {
    if (lastMainTab === 'diff') {
        clearDiffView();
        lastMainTab = 'code';
    }
    sideTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.sideTab === name));
    const isAnalysis = name === 'analysis';
    const isGitHub = name === 'github';
    // Riêng tab Phân tích chiếm toàn bộ chiều ngang nên ẩn cột sidebar
    if (sidebarEl) sidebarEl.classList.toggle('is-hidden', isAnalysis);
    $('side-explorer').classList.toggle('is-hidden', name !== 'explorer');
    $('side-changes').classList.toggle('is-hidden', name !== 'changes');
    $('side-history').classList.toggle('is-hidden', name !== 'history');
    $('side-github').classList.toggle('is-hidden', !isGitHub);

    if (mainTabsBar) mainTabsBar.classList.toggle('is-hidden', isAnalysis || isGitHub);
    $('view-analysis').classList.toggle('is-hidden', !isAnalysis);
    $('view-github').classList.toggle('is-hidden', !isGitHub);
    if (isAnalysis || isGitHub) {
        $('view-code').classList.add('is-hidden');
        $('view-diff').classList.add('is-hidden');
        $('view-restore').classList.add('is-hidden');
        if (isAnalysis) {
            openAnalysisView(false);
        } else if (typeof loadGitHubStatus === 'function') {
            loadGitHubStatus(true).catch((e) => showMsg($('github-error'), e.message, true));
        }
        return;
    }

    switchMainTab(lastMainTab);
    if (repoCwd === null) return;
    if (name === 'changes') loadCommitState().catch((e) => showMsg($('commit-result'), e.message, true));
    if (name === 'history' && !logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    if (name === 'explorer' && !explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
}

/*
 * Chức năng: Chuyển đổi qua lại giữa 3 tab nội dung chính ở khung giữa: Xem mã nguồn (`code`), So sánh (`diff`), và Khôi phục (`restore`).
 * Đầu vào / Đầu ra: Nhận `name` ('code' | 'diff' | 'restore'); cập nhật hiển thị các khung nội dung và tải lịch sử nếu cần.
 * Gọi đến đâu: Gọi `clearDiffView`, `loadLog`, `showMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Nếu rời khỏi tab `'diff'`, gọi `clearDiffView()` để xóa dữ liệu so sánh cũ.
 *   Bước 2: Lưu `lastMainTab = name`, bảo đảm sidebar và thanh tab chính đang hiện, đồng thời ẩn màn hình Analysis/GitHub.
 *   Bước 3: Tô sáng đúng nút tab và chỉ hiện 1 trong 3 vùng `#view-code`, `#view-diff`, `#view-restore`.
 *   Bước 4: Nếu mở tab `'restore'` mà lịch sử commit chưa được nạp lần nào, tự động gọi `loadLog(true)` để đổ danh sách commit vào ô chọn.
 */
function switchMainTab(name) {
    if (lastMainTab === 'diff' && name !== 'diff') clearDiffView();
    lastMainTab = name;
    if (sidebarEl) sidebarEl.classList.remove('is-hidden');
    if (mainTabsBar) mainTabsBar.classList.remove('is-hidden');
    $('view-analysis').classList.add('is-hidden');
    $('view-github').classList.add('is-hidden');
    mainTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.mainTab === name));
    $('view-code').classList.toggle('is-hidden', name !== 'code');
    $('view-diff').classList.toggle('is-hidden', name !== 'diff');
    $('view-restore').classList.toggle('is-hidden', name !== 'restore');
    if (name === 'restore' && repoCwd !== null && !logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    }
}

/* --- Gắn sự kiện cho các nút chuyển tab và nút chọn thư mục ở màn hình Phân tích --- */
$('analysis-choose-repo').addEventListener('click', () => $('browse-open')?.click());

sideTabBtns.forEach((btn) => btn.addEventListener('click', () => switchSideTab(btn.dataset.sideTab)));
mainTabBtns.forEach((btn) => btn.addEventListener('click', () => {
    if (btn.dataset.mainTab === 'diff') openDiff('commits');
    else switchMainTab(btn.dataset.mainTab);
}));

/* --- Gắn sự kiện mở/đóng cho các hộp thoại dùng chung (Thông tin repo, Duyệt thư mục, Khôi phục, Chi tiết trạng thái) --- */
['repo-modal', 'browser', 'restore-dialog', 'status-detail-dialog'].forEach((id) => bindBackdropClose($(id)));
$('open-meta').addEventListener('click', () => $('repo-modal').showModal());
$('repo-modal-close').addEventListener('click', () => $('repo-modal').close());
$('status-detail-btn').addEventListener('click', () => {
    $('status-detail-text').textContent = lastStatusDetail;
    $('status-detail-dialog').showModal();
});
$('status-detail-close').addEventListener('click', () => $('status-detail-dialog').close());

/*
 * Chức năng: Khởi động ứng dụng ngay sau khi toàn bộ cấu trúc HTML của trang đã tải xong.
 * Đầu vào / Đầu ra: Sự kiện `DOMContentLoaded`; bố trí lại thẻ báo "Chưa phải repo Git" và nạp dữ liệu ban đầu.
 * Gọi đến đâu: Gọi `syncDiffInputs` (`compare-changes.js`), `loadCheck` & `loadIdentity` (`open-repository.js`),
 *              `loadGitHubStatus` (`github/manage-github.js`), `setStatus`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Nếu thẻ `#not-repo-card` đang nằm trong `#workspace`, đưa nó ra ngay sau `#workspace` để không bị ẩn theo workspace.
 *   Bước 2: Đồng bộ các ô nhập của chế độ so sánh (`syncDiffInputs`).
 *   Bước 3: Chạy song song 3 tác vụ khởi tạo: kiểm tra kho Git mặc định (`loadCheck`), tải danh tính Git (`loadIdentity`),
 *           và kiểm tra trạng thái đăng nhập GitHub (`loadGitHubStatus`).
 */
document.addEventListener('DOMContentLoaded', () => {
    const notRepoCard = $('not-repo-card');
    const workspace = $('workspace');
    if (notRepoCard && workspace && workspace.contains(notRepoCard)) { workspace.after(notRepoCard); }
    syncDiffInputs();
    loadCheck().catch((e) => {
        setStatus('error', e.message);
        if ($('check-error')) showMsg($('check-error'), e.message, true);
    });
    loadIdentity().catch((e) => showMsg($("identity-error"), e.message, true));
    if (typeof loadGitHubStatus === 'function') {
        loadGitHubStatus().catch(() => {});
    }
});
