/**
 * Làm gì: Mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * Dùng đến:
 * - frontend/public/code-analysis/host.js: mở sơ đồ từ ứng dụng chính và đồng bộ khi người dùng chuyển kho Git.
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * - frontend/public/git/files/restore-files.js: cho người dùng chọn tệp, xem lại và xác nhận khôi phục từ một bản lưu Git.
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
'use strict';



/**
 * Làm gì: Xóa nội dung của kho trước khi chuyển kho.
 * Cách làm:
 * 1. Dọn tệp đang mở, trạng thái thay đổi và lịch sử.
 * 2. Đặt lại so sánh, khôi phục và thông tin các màn hình liên quan.
 * Dùng đến:
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * - frontend/public/git/files/restore-files.js: cho người dùng chọn tệp, xem lại và xác nhận khôi phục từ một bản lưu Git.
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function resetRepoViews() {
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('restore-scope').value = 'file';
    $('restore-hash').value = '';
    $('restore-file').value = '';
    syncRestoreScope();
    pendingRestore = null;
    // Tăng số thứ tự để mọi request cũ đang chạy cho kho trước bị bỏ qua khi trả về
    codeSeq++;
    diffSeq++;
    logSeq++;
    stagedCount = 0;
    dirtyMap.clear();
    historyCommits = [];
    logLoaded = 0;
    logLoadedOnce = false;
    explorerFiles = [];
    explorerLoadedOnce = false;
    expandedDirs.clear();
    selectedFile = null;
    activeCommit = null;
    $('log-list').replaceChildren();
    $('explorer-tree').replaceChildren();
    $('explorer-count').textContent = '';
    $('diff-output').replaceChildren();
    $('diff-output').hidden = true;
    $('diff-summary').textContent = '';
    $('diff-commit-bar').hidden = true;
    $('diff-from').value = '';
    $('diff-to').value = '';
    $('diff-from-choice').value = '';
    $('diff-to-choice').value = '';
    $('diff-selected-only').checked = false;
    $('diff-selected-only').disabled = true;
    syncDiffCommitOptions();
    $('code-body').replaceChildren();
    $('code-output').hidden = true;
    $('code-meta').textContent = 'Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.';
    if (typeof resetCodeEditorState === 'function') resetCodeEditorState();
    ['explorer-error', 'log-error', 'diff-error', 'code-error', 'code-result', 'restore-error', 'restore-result', 'commit-result'].forEach((id) => {
        const el = $(id);
        if (el) hideMsg(el);
    });
    syncRestoreCommitSelect();
}

/**
 * Làm gì: Đặt lại thông tin kho và các vùng phụ thuộc vào kho.
 * Cách làm:
 * 1. Xóa thông tin kiểm tra cùng lựa chọn tệp hiện tại.
 * 2. Làm sạch các màn hình và trạng thái trên thanh dưới.
 * Dùng đến:
 * - frontend/public/code-analysis/host.js: mở sơ đồ từ ứng dụng chính và đồng bộ khi người dùng chuyển kho Git.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function clearRepoPanelState() {
    repoCwd = null;
    resetRepoViews();
    const _b = $('badge-changes');
    _b.textContent = '0';
    _b.hidden = true;
    _b.classList.remove('is-danger', 'is-warn', 'is-staged', 'badge-pop');
    _b.dataset.lastTotal = '0';
    const _sAll = document.querySelector('[data-changes-scope="all"]');
    const _sUn = document.querySelector('[data-changes-scope="unstaged"]');
    const _sSt = document.querySelector('[data-changes-scope="staged"]');
    if (_sAll) _sAll.textContent = 'Tất cả';
    if (_sUn) _sUn.textContent = 'Chưa stage';
    if (_sSt) _sSt.textContent = 'Đã stage';
    $('commit-branch').textContent = '—';
    $('commit-counts').textContent = '';
    $('status-repo').textContent = '';
    $('status-branch').textContent = '';
    $('status-changes').textContent = '0 tệp thay đổi';
    $('status-staged').textContent = '0 đã stage';
    $('group-conflicted').hidden = true;
    ['list-conflicted', 'list-staged', 'list-unstaged', 'list-untracked'].forEach((id) => $(id).replaceChildren());
    ['count-conflicted', 'count-staged', 'count-unstaged', 'count-untracked'].forEach((id) => { $(id).textContent = '0'; });
    $('add-all').disabled = true;
    $('commit').disabled = true;
    $('commit').textContent = 'Commit';
    $('commit-hint').textContent = '';
    if (typeof lastAnalysisDir !== 'undefined') lastAnalysisDir = null;
    if (typeof syncAnalysisState === 'function') syncAnalysisState();
}

/**
 * Làm gì: Kiểm tra thư mục đang mở và cập nhật thông tin Git.
 * Cách làm:
 * 1. Gửi đường dẫn cho máy chủ kiểm tra Git và kho.
 * 2. Cập nhật thông tin, nút thao tác và nội dung kho; hiện lỗi nếu kiểm tra thất bại.
 * Dùng đến:
 * - frontend/public/code-analysis/host.js: mở sơ đồ từ ứng dụng chính và đồng bộ khi người dùng chuyển kho Git.
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
async function loadCheck() {
    const seq = ++repoSeq;
    hideMsg($('init-result'));
    if ($('check-error')) hideMsg($('check-error'));
    setStatus('busy', 'Đang kiểm tra repository…');

    const cwd = $('cwd').value.trim();
    const res = await fetch('/api/check' + (cwd ? '?cwd=' + encodeURIComponent(cwd) : ''));
    let data;
    try {
        data = await res.json();
    } catch {
        clearRepoPanelState();
        setStatus('error', `Phản hồi không hợp lệ từ /api/check (HTTP ${res.status}).`);
        throw new Error(`Phản hồi không hợp lệ từ /api/check (HTTP ${res.status}).`);
    }
    // Bỏ qua nếu trong lúc chờ mạng, người dùng đã mở một thư mục khác
    if (seq !== repoSeq) return;

    if (data.allowedRoots) $('roots').textContent = 'Thư mục được phép: ' + data.allowedRoots.join(', ');
    if (!data.ok) {
        clearRepoPanelState();
        $('workspace').classList.remove('is-hidden');
        $('not-repo-card').hidden = true;
        if ($('check-error')) showMsg($('check-error'), data.error || 'Không kiểm tra được thư mục.', true);
        setStatus('error', data.error || 'Không kiểm tra được thư mục.', data.stderr || '');
        throw new Error(data.error || 'Không kiểm tra được thư mục.');
    }

    const infoTable = $('info');
    infoTable.replaceChildren();
    const rows = {
        'Đường dẫn git': data.gitPath,
        'Phiên bản': data.version,
        'Thư mục': data.cwd,
        'Là repo git?': data.isRepository ? 'Có' : 'Không',
    };
    for (const [label, value] of Object.entries(rows)) {
        const tr = infoTable.insertRow();
        const th = document.createElement('th');
        th.align = 'left';
        th.textContent = label;
        tr.appendChild(th);
        tr.insertCell().textContent = value;
    }
    infoTable.hidden = false;

    $('cwd').value = data.cwd;
    $('init').dataset.cwd = data.cwd;
    $('status-repo').textContent = data.cwd;
    $('modal-init-hint').hidden = data.isRepository;

    if (!data.isRepository) {
        clearRepoPanelState();
        $('status-repo').textContent = data.cwd;
        $('workspace').classList.add('is-hidden');
        $('not-repo-card').hidden = false;
        $('not-repo-path').textContent = data.cwd;
        await loadIdentity().catch((e) => showMsg($('identity-error'), e.message, true));
        setStatus('warn', `Thư mục chưa phải git repo: ${data.cwd}`);
        return;
    }

    const changedRepo = repoCwd !== data.cwd;
    repoCwd = data.cwd;
    $('workspace').classList.remove('is-hidden');
    $('not-repo-card').hidden = true;
    if (changedRepo) resetRepoViews();
    await loadCommitState();
    const activeSide = document.querySelector('.act-btn.active')?.dataset.sideTab || 'explorer';
    if (typeof syncAnalysisState === 'function') syncAnalysisState();
    if (activeSide === 'explorer' || explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
    if (activeSide === 'history' || logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    if (activeSide === 'analysis' && typeof openAnalysisView === 'function') openAnalysisView(false);
    setStatus('ok', `Đã mở repo: ${data.cwd}`);
}

/*
 * Chức năng: Xử lý khi người dùng nhấn Enter hoặc bấm nút "Mở" trên form nhập đường dẫn `#pick`.
 * Đầu vào / Đầu ra: Sự kiện `submit` của `#pick`; tạm khóa nút "Mở" và gọi `loadCheck()`.
 * Gọi đến đâu: Gọi `loadCheck`, `setStatus`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Chặn tải lại trang (`e.preventDefault()`), khóa nút và đổi chữ thành "Đang kiểm tra…".
 *   Bước 2: Gọi `loadCheck()`; nếu lỗi thì hiển thị lên thanh trạng thái và hộp thoại lỗi.
 *   Bước 3: Mở khóa lại nút và trả về nhãn ban đầu trong `finally`.
 */
$('pick').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = $('check-submit');
    const orig = btn ? btn.textContent : '';
    if (btn) { btn.disabled = true; btn.textContent = 'Đang kiểm tra…'; }
    try {
        await loadCheck();
    } catch (err) {
        setStatus('error', err.message);
        if ($('check-error')) showMsg($('check-error'), err.message, true);
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = orig; }
    }
});

/*
 * Chức năng: Xử lý khi người dùng bấm nút "Khởi tạo kho Git (`git init`)" trên thẻ `#not-repo-card`.
 * Đầu vào / Đầu ra: Sự kiện click trên `#init`; gửi yêu cầu tạo kho Git mới (và tùy chọn `git add -A` nếu tích chọn `#init-add`).
 * Gọi đến đâu: Gọi `fetch('/api/init')`, `loadCheck`, `showMsg`, `hideMsg`, `setStatus`.
 * Cách hoạt động:
 *   Bước 1: Ẩn thông báo cũ và tạm khóa nút `#init`.
 *   Bước 2: Gửi POST tới `/api/init` kèm đường dẫn `cwd` và cờ `addAll`.
 *   Bước 3: Nếu thành công, gọi lại `loadCheck()` để mở ngay kho vừa tạo vào màn hình làm việc.
 *   Bước 4: Tạo câu thông báo tóm tắt kết quả (kèm số lượng tệp đã được stage nếu có bật `addAll`) và hiện cho người dùng.
 */
$('init').addEventListener('click', async () => {
    const btn = $('init');
    hideMsg($('init-result'));
    btn.disabled = true;
    try {
        const res = await fetch('/api/init', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ cwd: btn.dataset.cwd, addAll: $('init-add').checked }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.stderr ? `${data.error}\n${data.stderr}` : data.error);
        await loadCheck();

        let message = `Đã tạo repo tại ${data.init.path}.`;
        if (data.add?.error) {
            message += ` Nhưng git add lỗi: ${data.add.error}${data.add.stderr ? '\n' + data.add.stderr : ''}`;
        } else if (data.add) {
            const files = data.add.staged ?? [];
            message += files.length === 0
                ? ' Thư mục chưa có file nào để add.'
                : ` Đã add ${files.length} file: ${files.slice(0, 10).join(', ')}${files.length > 10 ? ', …' : ''}`;
        }
        showMsg($('init-result'), message, Boolean(data.add?.error));
        setStatus(data.add?.error ? 'warn' : 'ok', message);
    } catch (e) {
        showMsg($('init-result'), e.message, true);
        setStatus('error', e.message);
    } finally {
        btn.disabled = false;
    }
});

/**
 * Làm gì: Hiển thị tên và email dùng khi tạo bản lưu Git.
 * Cách làm:
 * 1. Điền thông tin danh tính vào biểu mẫu.
 * 2. Cập nhật lời nhắc tùy thông tin đã đầy đủ hay chưa.
 * Dùng đến:
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function showIdentity(identity) {
    identityReady = Boolean(identity.configured);
    $('identity-name').value = identity.name ?? '';
    $('identity-email').value = identity.email ?? '';
    $('identity-badge').hidden = identityReady;
    $('identity-status').textContent = identityReady
        ? `Đã cấu hình: ${identity.name} <${identity.email}>`
        : 'Chưa cấu hình tên/email. Phải nhập trước khi commit.';
    if (typeof updateCommitButton === 'function') updateCommitButton();
}

/**
 * Làm gì: Đọc danh tính Git cho thư mục đang mở.
 * Cách làm:
 * 1. Gửi yêu cầu lấy tên và email hiện tại.
 * 2. Bỏ kết quả không còn phù hợp rồi cập nhật biểu mẫu hoặc hiện lỗi.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
async function loadIdentity() {
    hideMsg($('identity-error'));
    const requestedCwd = repoCwd;
    const q = requestedCwd ? '?cwd=' + encodeURIComponent(requestedCwd) : '';
    const { identity } = await api('/api/identity' + q);
    if (requestedCwd === null && repoCwd !== null) return;
    showIdentity(identity);
}

/*
 * Chức năng: Xử lý khi người dùng bấm "Lưu danh tính" trong hộp thoại Thông tin repo.
 * Đầu vào / Đầu ra: Sự kiện `submit` của form `#identity`; gửi tên và email mới lên server để lưu vào cấu hình Git.
 * Gọi đến đâu: Gọi `hideMsg`, `api('/api/identity', ...)`, `showIdentity`, `loadCommitState`, `setStatus`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Chặn tải lại trang và ẩn lỗi cũ.
 *   Bước 2: Gửi POST tới `/api/identity` kèm tên và email người dùng vừa nhập.
 *   Bước 3: Cập nhật giao diện bằng `showIdentity(identity)`, tải lại trạng thái commit nếu đang mở repo và báo "Đã lưu danh tính.".
 */
$('identity').addEventListener('submit', async (e) => {
    e.preventDefault();
    hideMsg($('identity-error'));
    try {
        const { identity } = await api('/api/identity', {
            name: $('identity-name').value,
            email: $('identity-email').value,
        });
        showIdentity(identity);
        if (repoCwd !== null) await loadCommitState();
        setStatus('ok', 'Đã lưu danh tính.');
    } catch (err) {
        showMsg($('identity-error'), err.message, true);
        setStatus('error', err.message);
    }
});
