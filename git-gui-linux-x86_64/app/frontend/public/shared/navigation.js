/**
 * Làm gì: Chuyển các vùng làm việc và tải đúng nội dung khi người dùng đổi mục đang xem.
 * Dùng đến:
 * - frontend/public/code-analysis/host.js: mở sơ đồ từ ứng dụng chính và đồng bộ khi người dùng chuyển kho Git.
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/git/repository/open-repository.js: mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * - frontend/public/github/auth/session.js: đồng bộ tài khoản GitHub đang dùng với giao diện và danh sách kho.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
/* --- Tham chiếu các nút chuyển tab và biến quản lý khung Phân tích (Analysis) --- */
const sideTabBtns = document.querySelectorAll('[data-side-tab]');
const mainTabBtns = document.querySelectorAll('[data-main-tab]');
const sidebarEl = document.querySelector('.sidebar');
const mainTabsBar = document.querySelector('.main-tabs');
let lastMainTab = 'code';
/**
 * Làm gì: Chuyển mục trên thanh bên và tải dữ liệu cần xem.
 * Cách làm:
 * 1. Cập nhật nút đang chọn và vùng nội dung hiện ra.
 * 2. Tải phần tương ứng hoặc đồng bộ màn hình làm việc liên quan.
 * Dùng đến:
 * - frontend/public/code-analysis/host.js: mở sơ đồ từ ứng dụng chính và đồng bộ khi người dùng chuyển kho Git.
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/github/auth/session.js: đồng bộ tài khoản GitHub đang dùng với giao diện và danh sách kho.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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

/**
 * Làm gì: Chuyển màn hình làm việc chính.
 * Cách làm:
 * 1. Cập nhật mục được chọn và ẩn các màn hình khác.
 * 2. Đồng bộ nội dung, biểu mẫu hoặc dữ liệu của màn hình vừa mở.
 * Dùng đến:
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
