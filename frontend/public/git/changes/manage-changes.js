/**
 * Làm gì: Hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/git/history/read-history.js: hiển thị lịch sử bản lưu Git và tải thêm khi người dùng yêu cầu.
 * - frontend/public/git/repository/open-repository.js: mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/WorkingTreeController.php: nhận yêu cầu xem thay đổi, chọn tệp và tạo bản lưu bằng Git.
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
'use strict';



const ADD_PATHS_FIELD = 'paths'; // Tên trường JSON gửi danh sách đường dẫn tệp lên `/api/add`

const STATUS_LIST_CAP = 100;     // Giới hạn tối đa số tệp vẽ ra ở mỗi nhóm để giao diện không bị chậm

/*
 * Chức năng: Gắn sự kiện click cho các nút lọc phạm vi thay đổi ("Tất cả", "Chưa stage", "Đã stage").
 * Đầu vào / Đầu ra: Sự kiện click trên `[data-changes-scope]`; cập nhật biến `changesScope` và ẩn/hiện các nhóm tệp tương ứng.
 * Gọi đến đâu: Gọi `applyChangesScope()`.
 * Cách hoạt động:
 *   Bước 1: Lưu giá trị `data-changes-scope` của nút vừa bấm vào biến toàn cục `changesScope`.
 *   Bước 2: Tô sáng nút đang chọn và gọi `applyChangesScope()` để cập nhật hiển thị.
 */
document.querySelectorAll('[data-changes-scope]').forEach((btn) => {
    btn.addEventListener('click', () => {
        changesScope = btn.dataset.changesScope;
        document.querySelectorAll('[data-changes-scope]').forEach((b) => b.classList.toggle('active', b === btn));
        applyChangesScope();
    });
});

/**
 * Làm gì: Hiện nhóm tệp thay đổi mà người dùng đang chọn xem.
 * Cách làm:
 * 1. Đọc phạm vi lọc hiện tại.
 * 2. Ẩn hoặc hiện các nhóm và cập nhật trạng thái nút lọc.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function applyChangesScope() {
    const showStaged = changesScope === 'all' || changesScope === 'staged';
    const showUnstaged = changesScope === 'all' || changesScope === 'unstaged';
    $('group-staged').classList.toggle('is-hidden', !showStaged);
    $('group-unstaged').classList.toggle('is-hidden', !showUnstaged);
    $('group-untracked').classList.toggle('is-hidden', !showUnstaged);
}

/**
 * Làm gì: Dựng danh sách một nhóm tệp thay đổi.
 * Cách làm:
 * 1. Xóa danh sách cũ và cập nhật số tệp.
 * 2. Tạo hàng cho từng tệp với trạng thái và các thao tác phù hợp.
 * Dùng đến:
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderStatusGroup(listId, countId, files, kind, emptyText) {
    const ul = $(listId);
    ul.replaceChildren();
    const countEl = $(countId);
    countEl.textContent = String(files.length);
    countEl.classList.toggle('has-count', files.length > 0);
    if (files.length === 0) {
        const li = document.createElement('li');
        li.className = 'file-row muted';
        li.textContent = emptyText;
        ul.appendChild(li);
        return;
    }
    const tagMap = {
        conflicted: ['!', 'st-conflicted'],
        staged: ['S', 'st-staged'],
        unstaged: ['M', 'st-unstaged'],
        untracked: ['U', 'st-untracked'],
    };
    const [symbol, tagClass] = tagMap[kind];
    for (const path of files.slice(0, STATUS_LIST_CAP)) {
        const li = document.createElement('li');
        li.className = 'file-row' + (selectedFile === path ? ' selected' : '');
        const tag = document.createElement('span');
        tag.className = 'st-tag ' + tagClass;
        tag.textContent = symbol;
        const link = document.createElement('button');
        link.type = 'button';
        link.className = 'file-link';
        link.textContent = path;
        link.addEventListener('click', () => {
            selectedFile = path;
            if (kind === 'untracked') openCodeView(path);
            else openDiff(kind === 'staged' ? 'staged' : 'worktree', { onlySelected: true });
        });
        li.append(tag, link);
        if (kind === 'unstaged' || kind === 'untracked') {
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'row-act';
            addBtn.textContent = '+';
            addBtn.title = 'Stage tệp này';
            addBtn.addEventListener('click', () => stageFile(path, addBtn));
            li.appendChild(addBtn);
        }
        ul.appendChild(li);
    }
    if (files.length > STATUS_LIST_CAP) {
        const li = document.createElement('li');
        li.className = 'file-row muted';
        li.textContent = `… và ${files.length - STATUS_LIST_CAP} tệp khác`;
        ul.appendChild(li);
    }
}

/**
 * Làm gì: Tải trạng thái các tệp thay đổi của kho đang mở.
 * Cách làm:
 * 1. Gửi yêu cầu đọc trạng thái và bỏ kết quả của lần tải đã cũ.
 * 2. Cập nhật các nhóm tệp, số đếm và khả năng tạo bản lưu.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/git/repository/open-repository.js: mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/WorkingTreeController.php: nhận yêu cầu xem thay đổi, chọn tệp và tạo bản lưu bằng Git.
 * - backend/src/Http/Git/EnvironmentController.php: nhận yêu cầu kiểm tra Git, tạo kho mới và đọc hoặc lưu tên người tạo bản lưu.
 */
async function loadCommitState() {
    if (repoCwd === null) return;
    const seq = ++statusSeq;
    const q = '?cwd=' + encodeURIComponent(repoCwd);
    const [{ status }, { identity }] = await Promise.all([api('/api/status' + q), api('/api/identity' + q)]);
    // Bỏ qua nếu đã có một lượt tải trạng thái mới hơn
    if (seq !== statusSeq) return;
    if (typeof refreshGitHubPushStatus === 'function') refreshGitHubPushStatus();
    showIdentity(identity);

    const staged = status.staged ?? [];
    const unstaged = status.unstaged ?? [];
    const untracked = status.untracked ?? [];
    const conflicted = status.conflicted ?? status.conflicts ?? [];

    // Ghi đè dần vào dirtyMap theo mức độ ưu tiên tăng dần: U -> S -> M -> !
    dirtyMap = new Map();
    for (const p of untracked) dirtyMap.set(p, ['U', 'st-untracked']);
    for (const p of staged) dirtyMap.set(p, ['S', 'st-staged']);
    for (const p of unstaged) dirtyMap.set(p, ['M', 'st-unstaged']);
    for (const p of conflicted) dirtyMap.set(p, ['!', 'st-conflicted']);

    stagedCount = staged.length;
    const total = dirtyMap.size;
    const branch = status.branch ?? '(detached HEAD)';

    const badge = $('badge-changes');
    badge.textContent = String(total);
    badge.hidden = total === 0;
    badge.classList.remove('is-danger', 'is-warn', 'is-staged', 'badge-pop');
    if (conflicted.length > 0) badge.classList.add('is-danger');
    else if (unstaged.length + untracked.length > 0) badge.classList.add('is-warn');
    else if (staged.length > 0) badge.classList.add('is-staged');
    if (badge.dataset.lastTotal !== String(total) && total > 0) {
        // Ép trình duyệt tính lại bố cục để hiệu ứng CSS animation badgePop chạy lại từ đầu
        void badge.offsetWidth;
        badge.classList.add('badge-pop');
    }
    badge.dataset.lastTotal = String(total);

    $('commit-branch').textContent = branch;
    $('status-branch').textContent = branch;
    $('status-changes').textContent = `${total} tệp thay đổi`;
    $('status-staged').textContent = `${staged.length} đã stage`;

    const countsEl = $('commit-counts');
    countsEl.replaceChildren();
    [
        [`${staged.length} staged`, staged.length > 0 ? 'cnt-staged' : 'cnt-zero'],
        [`${unstaged.length} sửa`, unstaged.length > 0 ? 'cnt-unstaged' : 'cnt-zero'],
        [`${untracked.length} mới`, untracked.length > 0 ? 'cnt-untracked' : 'cnt-zero'],
    ].forEach(([label, cls], idx) => {
        if (idx > 0) countsEl.append(' · ');
        const s = document.createElement('span');
        s.className = 'cnt-chip ' + cls;
        s.textContent = label;
        countsEl.appendChild(s);
    });

    const scopeAll = document.querySelector('[data-changes-scope="all"]');
    const scopeUnstaged = document.querySelector('[data-changes-scope="unstaged"]');
    const scopeStaged = document.querySelector('[data-changes-scope="staged"]');
    if (scopeAll) scopeAll.textContent = `Tất cả (${total})`;
    if (scopeUnstaged) scopeUnstaged.textContent = `Chưa stage (${unstaged.length + untracked.length})`;
    if (scopeStaged) scopeStaged.textContent = `Đã stage (${staged.length})`;

    $('group-conflicted').hidden = conflicted.length === 0;
    renderStatusGroup('list-conflicted', 'count-conflicted', conflicted, 'conflicted', '');
    renderStatusGroup('list-staged', 'count-staged', staged, 'staged', 'Chưa có tệp nào được stage.');
    renderStatusGroup('list-unstaged', 'count-unstaged', unstaged, 'unstaged', 'Không có thay đổi chưa stage.');
    renderStatusGroup('list-untracked', 'count-untracked', untracked, 'untracked', 'Không có tệp mới chưa theo dõi.');
    applyChangesScope();

    $('add-all').disabled = (unstaged.length + untracked.length + conflicted.length) === 0;
    $('commit').textContent = 'Commit';
    updateCommitButton();
    if (explorerLoadedOnce) renderExplorer();
}

/**
 * Làm gì: Bật nút tạo bản lưu khi các điều kiện cần đã đủ.
 * Cách làm:
 * 1. Kiểm tra nội dung ghi chú, tệp được chọn và thao tác đang chạy.
 * 2. Cập nhật trạng thái nút để tránh gửi thiếu thông tin hoặc gửi lặp.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function updateCommitButton() {
    let hint = '';
    if (!identityReady) hint = 'Cần nhập tên và email git (Cấu hình Repo).';
    else if (stagedCount === 0) hint = 'Chưa có tệp nào được stage.';
    else if ($('commit-message').value.trim() === '') hint = 'Nhập nội dung commit.';
    $('commit').disabled = hint !== '';
    $('commit-hint').textContent = hint;
}

/**
 * Làm gì: Đưa một tệp đơn lẻ vào khu vực chờ bản lưu (git add <đường dẫn>).
 * Cách làm:
 * 1. Khóa tạm nút + và báo trạng thái "Đang stage <đường dẫn>…".
 * 2. Gửi POST tới /api/add kèm đường dẫn kho và mảng chứa đường dẫn.
 * 3. Gọi để tệp nhảy sang nhóm "Đã stage" và báo thành công; nếu lỗi thì mở khóa lại nút.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/WorkingTreeController.php: nhận yêu cầu xem thay đổi, chọn tệp và tạo bản lưu bằng Git.
 */
async function stageFile(path, triggerBtn) {
    if (!repoCwd || !path) return;
    if (triggerBtn) triggerBtn.disabled = true;
    setStatus('busy', `Đang stage ${path}…`);
    try {
        await api('/api/add', { cwd: repoCwd, [ADD_PATHS_FIELD]: [path] });
        await loadCommitState();
        setStatus('ok', `Đã stage ${path}.`);
    } catch (e) {
        setStatus('error', e.message);
        if (triggerBtn) triggerBtn.disabled = false;
    }
}

/*
 * Chức năng: Lắng nghe thao tác gõ/nhập tiếng Việt/phím tắt Ctrl+Enter trên ô nội dung commit `#commit-message`.
 * Đầu vào / Đầu ra: Các sự kiện `input`, `compositionend`, `change`, `keydown`; tự bật/tắt nút Commit hoặc gửi commit nhanh.
 * Gọi đến đâu: Gọi `updateCommitButton()` và kích hoạt click trên `#commit`.
 * Cách hoạt động:
 *   Bước 1: Mỗi khi người dùng gõ chữ (kể cả sau khi kết thúc bộ gõ tiếng Việt IME `compositionend`), gọi `updateCommitButton()`.
 *   Bước 2: Nếu nhấn Ctrl+Enter (hoặc Cmd+Enter trên macOS) khi nút Commit đang bật, tự bấm Commit luôn.
 */
$('commit-message').addEventListener('input', updateCommitButton);
$('commit-message').addEventListener('compositionend', updateCommitButton);
$('commit-message').addEventListener('change', updateCommitButton);
$('commit-message').addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && !$('commit').disabled) $('commit').click();
});

/*
 * Chức năng: Gắn sự kiện cho 3 nút thao tác chính ở tab Thay đổi: Làm mới (`#status-refresh`), Stage tất cả (`#add-all`), và Commit (`#commit`).
 * Đầu vào / Đầu ra: Sự kiện click trên từng nút; gọi API backend tương ứng và cập nhật lại toàn bộ giao diện liên quan.
 * Gọi đến đâu: Gọi `loadCommitState`, `api('/api/add', ...)`, `api('/api/commit', ...)`, `loadLog` (`read-history.js`),
 *              `showMsg`, `hideMsg`, `setStatus`, `updateCommitButton`.
 * Cách hoạt động:
 *   Bước 1: Nút `#status-refresh` tải lại `loadCommitState()` và báo "Đã làm mới trạng thái.".
 *   Bước 2: Nút `#add-all` gửi `{ cwd: repoCwd, all: true }` tới `/api/add`, sau đó tải lại trạng thái.
 *   Bước 3: Nút `#commit` gửi nội dung commit lên `/api/commit`; khi xong thì xóa ô nhập, hiện mã hash commit ngắn,
 *           tải lại trạng thái thay đổi và tải lại lịch sử commit nếu tab Lịch sử đã từng mở.
 */
$('status-refresh').addEventListener('click', () => {
    loadCommitState()
        .then(() => setStatus('ok', 'Đã làm mới trạng thái.'))
        .catch((e) => setStatus('error', e.message));
});
$('add-all').addEventListener('click', async () => {
    hideMsg($('commit-result'));
    $('add-all').disabled = true;
    try {
        await api('/api/add', { cwd: repoCwd, all: true });
        await loadCommitState();
        setStatus('ok', 'Đã stage tất cả.');
    } catch (e) {
        showMsg($('commit-result'), e.message, true);
        setStatus('error', e.message);
        $('add-all').disabled = false;
    }
});
$('commit').addEventListener('click', async () => {
    if ($('commit').disabled) return;
    hideMsg($('commit-result'));
    $('commit').disabled = true;
    setStatus('busy', 'Đang tạo commit…');
    try {
        const { commit } = await api('/api/commit', { cwd: repoCwd, message: $('commit-message').value });
        $('commit-message').value = '';
        showMsg($('commit-result'), `Đã commit ${commit.shortHash}\n${commit.output ?? ''}`.trim(), false);
        await loadCommitState();
        if (logLoadedOnce) await loadLog(true);
        setStatus('ok', `Đã commit ${commit.shortHash}.`);
    } catch (e) {
        showMsg($('commit-result'), e.message, true);
        setStatus('error', e.message);
        updateCommitButton();
    }
});
