'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/repository/open-repository.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Quản lý toàn bộ vòng đời "mở kho Git", "khởi tạo kho Git mới (`git init`)"
 *   và "cấu hình danh tính người dùng Git (tên & email)".
 *   Nếu coi ứng dụng như một bàn làm việc, file này chịu trách nhiệm dọn sạch
 *   bàn khi đổi dự án, kiểm tra thư mục người dùng chọn có phải kho Git hợp lệ
 *   không, tạo kho mới nếu chưa có, và nạp lại thông tin tác giả để sẵn sàng commit.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi lúc khởi động từ `app.js` (`loadCheck`, `loadIdentity`) và sau khi
 *     chọn thư mục từ `choose-folder.js`.
 *   - Gọi các API backend: `/api/check` (kiểm tra thư mục & git), `/api/init`
 *     (tạo kho Git mới), `/api/identity` (đọc và lưu tên/email Git).
 *   - Gọi sang các hàm ở module khác: `syncRestoreScope`, `syncRestoreCommitSelect`
 *     (`restore-files.js`), `syncDiffCommitOptions` (`compare-changes.js`),
 *     `loadCommitState`, `updateCommitButton` (`manage-changes.js`),
 *     `loadExplorerList` (`browse-files.js`), `loadLog` (`read-history.js`),
 *     `syncAnalysisState`, `openAnalysisView` (`app.js`), `resetGitHubPush` (`github/push-commits.js`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: Khi người dùng nhập đường dẫn và bấm "Mở" (hoặc khởi động trang),
 *           `loadCheck()` hỏi `/api/check`.
 *   Bước 2: Nếu thư mục chưa phải kho Git, xóa trắng giao diện làm việc và hiện
 *           thẻ `#not-repo-card` kèm nút "Khởi tạo kho Git (`git init`)".
 *   Bước 3: Nếu là kho Git hợp lệ, dọn dữ liệu cũ (nếu vừa đổi kho), cập nhật
 *           `repoCwd` và nạp trạng thái thay đổi, cây tệp, lịch sử, phân tích.
 *   Bước 4: Quản lý hiển thị và lưu tên/email Git qua `loadIdentity()` và form `#identity`.
 * ============================================================================
 */

/*
 * Chức năng: Xóa sạch toàn bộ dữ liệu hiển thị của kho Git cũ (lịch sử, cây tệp, diff, mã nguồn, khôi phục)
 *            để chuẩn bị nạp một kho Git mới mà không bị lẫn dữ liệu cũ.
 * Đầu vào / Đầu ra: Không nhận tham số; đặt lại hàng loạt biến toàn cục trong `app.js` và dọn sạch các vùng DOM liên quan.
 * Gọi đến đâu: Gọi `resetGitHubPush`, `syncRestoreScope`, `syncDiffCommitOptions`, `hideMsg`, `syncRestoreCommitSelect`, `$`.
 * Cách hoạt động:
 *   Bước 1: Đặt lại trạng thái tab Push GitHub (nếu có) và các ô chọn của tab Khôi phục.
 *   Bước 2: Tăng các bộ đếm tuần tự (`codeSeq`, `diffSeq`, `logSeq`) để hủy mọi phản hồi mạng cũ còn đang về trễ.
 *   Bước 3: Làm rỗng danh sách commit, danh sách tệp Explorer, vùng Diff, vùng xem mã nguồn và ẩn toàn bộ thông báo cũ.
 *   Bước 4: Đồng bộ lại các ô `<select>` chọn commit của tab Diff và tab Khôi phục.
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

/*
 * Chức năng: Đặt toàn bộ bảng điều khiển kho Git về trạng thái "chưa mở kho nào"
 *            (xóa cả huy hiệu số lượng thay đổi, nhánh hiện tại, thanh trạng thái và danh sách tệp thay đổi).
 * Đầu vào / Đầu ra: Không nhận tham số; đặt `repoCwd = null` và làm sạch toàn bộ bộ đếm, nút bấm và thanh trạng thái.
 * Gọi đến đâu: Gọi `resetRepoViews`, `syncAnalysisState`, `$`, `document.querySelector`.
 * Cách hoạt động:
 *   Bước 1: Đặt `repoCwd = null` và gọi `resetRepoViews()` để xóa các vùng nội dung chính.
 *   Bước 2: Ẩn huy hiệu đếm thay đổi (`#badge-changes`) và đưa nhãn các nút lọc phạm vi về mặc định.
 *   Bước 3: Xóa tên nhánh, bộ đếm ở thanh dưới cùng, các danh sách conflicted/staged/unstaged/untracked và khóa nút Stage/Commit.
 *   Bước 4: Đặt lại thư mục phân tích (`lastAnalysisDir = null`) và gọi `syncAnalysisState()`.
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

/*
 * Chức năng: Kiểm tra thư mục người dùng nhập (hoặc thư mục mặc định) xem có hợp lệ và có phải là kho Git không,
 *            sau đó tự động nạp toàn bộ dữ liệu cho màn hình làm việc.
 * Đầu vào / Đầu ra: Đọc đường dẫn từ `#cwd`; cập nhật bảng thông tin Git, chuyển giao diện giữa "đã là repo" và "chưa phải repo",
 *                   và tải trạng thái thay đổi/cây tệp/lịch sử/phân tích.
 * Gọi đến đâu: Gọi `fetch('/api/check')`, `clearRepoPanelState`, `resetRepoViews`, `loadIdentity`, `loadCommitState`,
 *              `loadExplorerList`, `loadLog`, `syncAnalysisState`, `openAnalysisView`, `setStatus`, `showMsg`, `hideMsg`.
 * Cách hoạt động:
 *   Bước 1: Tăng `repoSeq` để đánh dấu lượt kiểm tra mới nhất; ẩn lỗi cũ và báo trạng thái "Đang kiểm tra repository…".
 *   Bước 2: Gọi `/api/check?cwd=...` và đọc JSON; nếu có lượt kiểm tra mới hơn đã chạy (`seq !== repoSeq`) thì bỏ qua kết quả cũ.
 *   Bước 3: Nếu server báo lỗi (`!data.ok`), xóa trắng bảng điều khiển và báo lỗi.
 *   Bước 4: Đổ thông tin Git (đường dẫn git, phiên bản, thư mục, là repo hay chưa) vào bảng `#info` trong hộp thoại thông tin.
 *   Bước 5: Nếu thư mục chưa phải kho Git (`!data.isRepository`), ẩn `#workspace`, hiện thẻ `#not-repo-card` để mời bấm `git init`, rồi dừng.
 *   Bước 6: Nếu là kho Git hợp lệ, cập nhật `repoCwd`, dọn dữ liệu nếu đổi kho, nạp `loadCommitState()` và nạp dữ liệu cho tab đang mở.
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

/*
 * Chức năng: Hiển thị thông tin danh tính Git (tên & email) lên hộp thoại cấu hình và cập nhật trạng thái sẵn sàng commit.
 * Đầu vào / Đầu ra: Nhận đối tượng `identity` (`{ configured, name, email }`); cập nhật biến `identityReady` và giao diện form `#identity`.
 * Gọi đến đâu: Gọi `$` và `updateCommitButton` (`manage-changes.js`).
 * Cách hoạt động:
 *   Bước 1: Lưu `identityReady = Boolean(identity.configured)` và điền tên/email vào 2 ô nhập.
 *   Bước 2: Ẩn chấm cảnh báo `#identity-badge` trên thanh trên cùng nếu đã cấu hình đủ; ngược lại hiện chấm cảnh báo.
 *   Bước 3: Cập nhật dòng mô tả trạng thái và gọi `updateCommitButton()` để bật/tắt nút Commit tương ứng.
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

/*
 * Chức năng: Đọc cấu hình tên và email Git hiện tại từ máy chủ backend.
 * Đầu vào / Đầu ra: Không nhận tham số; gọi API và hiển thị danh tính bằng `showIdentity()`.
 * Gọi đến đâu: Gọi `hideMsg`, `api('/api/identity')`, `showIdentity`.
 * Cách hoạt động:
 *   Bước 1: Ẩn lỗi cũ và ghi nhớ `requestedCwd = repoCwd` tại thời điểm gửi yêu cầu.
 *   Bước 2: Gọi `/api/identity` (kèm `?cwd=...` nếu đang mở repo).
 *   Bước 3: Tránh ghi đè danh tính riêng của repo nếu khi gọi chưa có repo nhưng lúc phản hồi về đã mở xong một repo.
 *   Bước 4: Gọi `showIdentity(identity)` để hiển thị kết quả.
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
