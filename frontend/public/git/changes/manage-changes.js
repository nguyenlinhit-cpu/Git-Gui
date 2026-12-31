'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/changes/manage-changes.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Quản lý toàn bộ màn hình "Thay đổi (Changes / Commit)" ở cột bên trái.
 *   Hãy tưởng tượng khu vực này giống như giỏ hàng trước khi thanh toán:
 *   nó liệt kê những tệp bạn vừa sửa, tệp mới tạo, tệp bị xung đột (conflict)
 *   và những tệp đã sẵn sàng đóng gói (staged), cho phép bạn đưa từng tệp hoặc
 *   tất cả tệp vào khu vực chờ (`git add`), rồi viết mô tả và bấm `Commit`.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nạp bởi `frontend/public/index.php` và điều khiển khung `#side-changes`
 *     trong `frontend/views/shared/workspace.php`.
 *   - Gọi các API backend: `/api/status` (xem trạng thái tệp thay đổi),
 *     `/api/identity` (kiểm tra tên/email), `/api/add` (stage tệp),
 *     `/api/commit` (tạo commit mới).
 *   - Gọi các hàm ở file khác: `showIdentity` (`open-repository.js`),
 *     `openCodeView` (`read-file.js`), `openDiff` (`compare-changes.js`),
 *     `renderExplorer` (`browse-files.js`), `loadLog` (`read-history.js`),
 *     `refreshGitHubPushStatus` (`github/push-commits.js`), và các hàm dùng
 *     chung từ `app.js` (`$`, `api`, `setStatus`, `showMsg`, `hideMsg`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `loadCommitState()` gọi `/api/status` và `/api/identity` cùng lúc
 *           để lấy danh sách tệp thay đổi, tên nhánh hiện tại và danh tính Git.
 *   Bước 2: Cập nhật bản đồ `dirtyMap` (dùng chung cho cây Explorer), huy hiệu
 *           đếm số lượng trên thanh biểu tượng, thanh trạng thái dưới cùng và
 *           4 nhóm tệp (Xung đột, Đã stage, Chưa stage, Mới chưa theo dõi).
 *   Bước 3: Cho phép lọc hiển thị (Tất cả / Chưa stage / Đã stage), bấm vào tệp
 *           để xem diff hoặc xem mã nguồn, bấm `+` để stage từng tệp hoặc "Stage tất cả".
 *   Bước 4: Kiểm tra điều kiện bật nút Commit (đã có danh tính, có tệp staged,
 *           có nhập nội dung) và gửi `/api/commit` khi bấm Commit hoặc Ctrl+Enter.
 * ============================================================================
 */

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

/*
 * Chức năng: Ẩn hoặc hiện 3 nhóm danh sách tệp (Đã stage, Chưa stage, Mới) theo bộ lọc `changesScope` đang chọn.
 * Đầu vào / Đầu ra: Không nhận tham số (đọc biến toàn cục `changesScope`); bật/tắt lớp `is-hidden` trên các nhóm DOM.
 * Gọi đến đâu: Gọi `$` (`app.js`) để lấy `#group-staged`, `#group-unstaged`, `#group-untracked`.
 * Cách hoạt động:
 *   Bước 1: Nếu chọn `'all'` hoặc `'staged'` thì hiện nhóm Đã stage.
 *   Bước 2: Nếu chọn `'all'` hoặc `'unstaged'` thì hiện nhóm Chưa stage và nhóm Tệp mới chưa theo dõi.
 */
function applyChangesScope() {
    const showStaged = changesScope === 'all' || changesScope === 'staged';
    const showUnstaged = changesScope === 'all' || changesScope === 'unstaged';
    $('group-staged').classList.toggle('is-hidden', !showStaged);
    $('group-unstaged').classList.toggle('is-hidden', !showUnstaged);
    $('group-untracked').classList.toggle('is-hidden', !showUnstaged);
}

/*
 * Chức năng: Vẽ danh sách các tệp thuộc một nhóm trạng thái (Xung đột, Đã stage, Chưa stage, hoặc Mới) lên giao diện.
 * Đầu vào / Đầu ra: Nhận `listId` (ID thẻ `<ul>`), `countId` (ID thẻ hiện số lượng), `files` (mảng đường dẫn tệp),
 *                   `kind` ('conflicted' | 'staged' | 'unstaged' | 'untracked'), `emptyText` (chữ hiện khi rỗng);
 *                   vẽ trực tiếp các dòng `<li>` vào `<ul>`.
 * Gọi đến đâu: Gọi `openCodeView` (`read-file.js`), `openDiff` (`compare-changes.js`), `stageFile`, `$`.
 * Cách hoạt động:
 *   Bước 1: Xóa danh sách cũ, cập nhật số lượng tệp lên `countId` và gắn lớp `has-count` nếu có ít nhất 1 tệp.
 *   Bước 2: Nếu mảng `files` rỗng thì chèn một dòng thông báo `emptyText` rồi dừng.
 *   Bước 3: Tra ký hiệu và màu thẻ trạng thái (`!`, `S`, `M`, `U`), rồi duyệt tối đa `STATUS_LIST_CAP` (100) tệp để tạo từng dòng:
 *           - Bấm vào tên tệp: nếu là tệp mới (`untracked`) thì mở xem mã nguồn, ngược lại mở bảng so sánh Diff.
 *           - Nếu tệp thuộc nhóm `unstaged` hoặc `untracked`, gắn thêm nút `+` để gọi `stageFile()`.
 *   Bước 4: Nếu còn nhiều hơn 100 tệp, hiển thị dòng tóm tắt số tệp còn lại.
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

/*
 * Chức năng: Tải trạng thái thay đổi mới nhất (`git status`) và danh tính Git của kho hiện tại,
 *            sau đó đồng bộ toàn bộ giao diện (huy hiệu, thanh dưới, 4 nhóm tệp, nút Commit và cây Explorer).
 * Đầu vào / Đầu ra: Không nhận tham số (dùng `repoCwd`); cập nhật `dirtyMap`, `stagedCount` và toàn bộ bảng Changes.
 * Gọi đến đâu: Gọi `api('/api/status')`, `api('/api/identity')`, `refreshGitHubPushStatus`, `showIdentity`,
 *              `renderStatusGroup`, `applyChangesScope`, `updateCommitButton`, `renderExplorer`.
 * Cách hoạt động:
 *   Bước 1: Nếu chưa mở kho (`repoCwd === null`) thì dừng; tăng `statusSeq` và gọi song song `/api/status` và `/api/identity`.
 *   Bước 2: Kiểm tra `seq === statusSeq` để bỏ qua phản hồi cũ; đồng bộ trạng thái Push GitHub và danh tính Git.
 *   Bước 3: Xây lại `dirtyMap` theo thứ tự ưu tiên (mới < staged < sửa < xung đột để trạng thái nghiêm trọng nhất hiện lên cây tệp).
 *   Bước 4: Cập nhật màu sắc và hiệu ứng nảy (`badge-pop`) cho huy hiệu đếm thay đổi `#badge-changes`, tên nhánh và các chip thống kê.
 *   Bước 5: Vẽ 4 nhóm tệp bằng `renderStatusGroup()`, áp bộ lọc `applyChangesScope()`, cập nhật nút `Stage tất cả`/`Commit` và vẽ lại Explorer nếu đã mở.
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

/*
 * Chức năng: Kiểm tra đủ 3 điều kiện để bật nút Commit (đã có tên/email, có tệp đã stage, đã nhập nội dung commit)
 *            và hiển thị lời nhắc rõ ràng nếu còn thiếu điều kiện nào.
 * Đầu vào / Đầu ra: Không nhận tham số; bật/tắt nút `#commit` và cập nhật dòng gợi ý `#commit-hint`.
 * Gọi đến đâu: Gọi `$` (`app.js`) để đọc `#commit-message` và cập nhật `#commit`, `#commit-hint`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra lần lượt `identityReady`, `stagedCount === 0`, và ô `#commit-message` có bị bỏ trống không.
 *   Bước 2: Nếu có lý do thiếu (`hint !== ''`), khóa nút `#commit` và hiện lý do ra `#commit-hint`; ngược lại mở khóa nút.
 */
function updateCommitButton() {
    let hint = '';
    if (!identityReady) hint = 'Cần nhập tên và email git (Cấu hình Repo).';
    else if (stagedCount === 0) hint = 'Chưa có tệp nào được stage.';
    else if ($('commit-message').value.trim() === '') hint = 'Nhập nội dung commit.';
    $('commit').disabled = hint !== '';
    $('commit-hint').textContent = hint;
}

/*
 * Chức năng: Đưa một tệp đơn lẻ vào khu vực chờ commit (`git add <path>`).
 * Đầu vào / Đầu ra: Nhận `path` (đường dẫn tệp) và `triggerBtn` (nút `+` vừa bấm để tạm khóa tránh bấm đúp);
 *                   gửi lệnh lên backend và làm mới danh sách thay đổi.
 * Gọi đến đâu: Gọi `api('/api/add', ...)`, `loadCommitState()`, `setStatus`.
 * Cách hoạt động:
 *   Bước 1: Khóa tạm nút `+` và báo trạng thái "Đang stage <path>…".
 *   Bước 2: Gửi POST tới `/api/add` kèm đường dẫn kho và mảng chứa `path`.
 *   Bước 3: Gọi `loadCommitState()` để tệp nhảy sang nhóm "Đã stage" và báo thành công; nếu lỗi thì mở khóa lại nút.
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
