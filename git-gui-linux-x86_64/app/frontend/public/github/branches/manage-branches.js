'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (manage-branches.js)
 * ============================================================================
 * - Quản lý toàn bộ nhánh (branch) của một repository ngay trên GitHub: xem
 *   danh sách nhánh, lọc theo tên, tạo nhánh mới, đổi tên nhánh, xóa nhánh,
 *   gộp nhánh (merge) và đặt nhánh mặc định.
 * - Hình dung đơn giản: Giống trang "Branches" trên web GitHub, kèm hộp thoại
 *   xác nhận rõ ràng trước mọi thao tác nhạy cảm (xóa, đổi tên, gộp, đổi mặc định)
 *   và tự động khóa các nút không đủ quyền (nhánh được bảo vệ, nhánh mặc định).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi hàm `resetGitHubBranches()` từ `manage-github.js`, `push-commits.js`,
 *   `collaborators/manage-collaborators.js`, `history/read-history.js`, `issues/issue-view.js`
 *   khi người dùng chuyển sang màn hình khác.
 * - Gọi API backend:
 *   + `GET /api/github/branches?owner=...&repo=...` để lấy danh sách nhánh và quyền ghi/quản trị.
 *   + `POST /api/github/branches/{create|rename|delete|merge|default}` để thực hiện thao tác trên GitHub.
 * - Gọi hàm dùng chung: `branchSearchText()` và `syncGitHubBranchPickers()` (từ `branch-picker.js`),
 *   `openGitHubRepo()` (từ `manage-github.js`), `api()`, `$()`, `showMsg()`, `hideMsg()`, `setStatus()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Người dùng bấm nút "Quản lý nhánh" (`#github-branch-btn`) khi đang xem repo thuộc quyền sở hữu.
 * 2. File tạo ngữ cảnh `ghBranchContext` rồi gọi `loadGitHubBranches()` để lấy danh sách nhánh
 *    từ GitHub, đồng bộ luôn cho các hộp chọn nhánh khác trên toàn giao diện.
 * 3. Khi người dùng tạo/đổi tên/xóa/gộp/đặt mặc định, thao tác đi qua hộp thoại xác nhận (nếu cần),
 *    gửi API qua `mutateGitHubBranch()`, sau đó tự động tải lại danh sách nhánh mới nhất.
 * ============================================================================
 */

// Ngữ cảnh repository đang mở trong màn hình quản lý nhánh ({ owner, repo, branch, branches, defaultBranch, canWrite, canAdmin, loaded }).
let ghBranchContext = null;
// Số thứ tự yêu cầu tải nhánh để bỏ qua kết quả đến muộn của yêu cầu cũ (chống race condition).
let ghBranchRequest = 0;
// Cờ báo đang có thao tác thay đổi nhánh chạy ngầm, dùng để khóa toàn bộ nút tránh bấm chồng.
let ghBranchBusy = false;
// Lưu tạm hành động đang chờ người dùng bấm xác nhận trong hộp thoại modal (#gh-branch-dialog).
let ghBranchPending = null;

/**
 * Chức năng: Đặt lại toàn bộ trạng thái và ẩn màn hình quản lý nhánh (kể cả hộp thoại xác nhận nếu đang mở).
 * Đầu vào / Đầu ra: Không nhận tham số; xóa `ghBranchContext`, `ghBranchPending`, tăng `ghBranchRequest` và ẩn `#gh-branches-panel`.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `ghBranchRequest` để hủy hiệu lực các request đang bay trên mạng.
 *   - Bước 2: Xóa ngữ cảnh hiện tại và thao tác chờ xác nhận.
 *   - Bước 3: Ẩn bảng quản lý nhánh và đóng hộp thoại `<dialog>` nếu đang mở.
 */
function resetGitHubBranches() {
    ghBranchRequest++;
    ghBranchContext = null;
    ghBranchPending = null;
    $('gh-branches-panel').hidden = true;
    if ($('gh-branch-dialog').open) $('gh-branch-dialog').close();
}

/**
 * Chức năng: Đồng bộ trạng thái khóa/mở (disabled) của toàn bộ nút bấm, ô nhập và hộp chọn nhánh theo quyền ghi và trạng thái bận hiện tại.
 * Đầu vào / Đầu ra: Không có tham số; cập nhật thuộc tính `disabled` cho các điều khiển trong màn hình quản lý nhánh.
 * Gọi đến đâu: Gọi `syncGitHubBranchPickers()` (từ `branch-picker.js`) và `updateGitHubMergeDirection()`.
 * Cách hoạt động:
 *   - Bước 1: Xác định xem repo hiện tại có cho phép ghi và đã có ít nhất 1 nhánh hay chưa (`writable`).
 *   - Bước 2: Bật/tắt các nút mở form tạo/gộp, nút gửi, các hộp chọn nhánh nguồn/đích và nút trong hộp thoại xác nhận dựa trên `ghBranchBusy` và `writable`.
 *   - Bước 3: Đồng bộ lại giao diện các bộ chọn nhánh tùy chỉnh và cập nhật dòng hướng gộp nhánh.
 */
function syncGitHubBranchControls() {
    const context = ghBranchContext;
    const writable = Boolean(context?.canWrite && context.branches.length);
    $('github-branch-btn').disabled = ghBranchBusy || !ghActiveRepo;
    $('gh-branches-refresh').disabled = ghBranchBusy;
    $('gh-branch-show-create').disabled = ghBranchBusy || !writable;
    $('gh-branch-show-merge').disabled = ghBranchBusy || !writable;
    $('gh-branch-create-submit').disabled = ghBranchBusy || !writable;
    for (const id of ['gh-branch-create-source', 'gh-branch-merge-source', 'gh-branch-merge-target']) $(id).disabled = ghBranchBusy || !writable;
    $('gh-branch-new-name').disabled = ghBranchBusy;
    $('gh-branch-dialog-confirm').disabled = ghBranchBusy;
    $('gh-branch-dialog-cancel').disabled = ghBranchBusy;
    $('gh-branch-rename-name').disabled = ghBranchBusy;
    syncGitHubBranchPickers();
    updateGitHubMergeDirection();
}

/**
 * Chức năng: Hiển thị câu mô tả chiều gộp nhánh (`nhánh nguồn → nhánh đích`) và chỉ cho phép bấm nút gộp khi hai nhánh khác nhau.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật `#gh-branch-merge-direction` và trạng thái `disabled` của `#gh-branch-merge-submit`.
 * Gọi đến đâu: Đọc giá trị từ `#gh-branch-merge-source`, `#gh-branch-merge-target` qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Đọc tên nhánh nguồn và nhánh đích đang chọn.
 *   - Bước 2: Hiển thị chuỗi "Gộp A → B" hoặc nhắc chọn đủ cả hai nhánh.
 *   - Bước 3: Khóa nút gửi gộp nếu đang bận, không có quyền ghi, thiếu nhánh hoặc nhánh nguồn trùng với nhánh đích.
 */
function updateGitHubMergeDirection() {
    const source = $('gh-branch-merge-source').value;
    const target = $('gh-branch-merge-target').value;
    $('gh-branch-merge-direction').textContent = source && target ? `Gộp ${source} → ${target}` : 'Chọn nhánh nguồn và nhánh đích.';
    $('gh-branch-merge-submit').disabled = ghBranchBusy || !ghBranchContext?.canWrite || !source || !target || source === target;
}

/**
 * Chức năng: Vẽ danh sách các nhánh của repository (kèm nhãn "Mặc định", "Được bảo vệ" và các nút Đổi tên / Xóa / Đặt làm mặc định).
 * Đầu vào / Đầu ra: Không nhận tham số; dựng lại toàn bộ thẻ `<li>` bên trong `#gh-branches-list` và cập nhật bộ đếm `#gh-branches-summary`.
 * Gọi đến đâu: Gọi `branchSearchText()` (từ `branch-picker.js`) và `confirmGitHubBranchAction()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra có `ghBranchContext` và đã tải xong dữ liệu (`context.loaded`) chưa; xóa danh sách cũ.
 *   - Bước 2: Lọc danh sách nhánh theo từ khóa trong ô `#gh-branches-filter` (không phân biệt hoa/thường và dấu tiếng Việt).
 *   - Bước 3: Với từng nhánh khớp, tạo dòng hiển thị tên nhánh, các huy hiệu ("Mặc định", "Được bảo vệ") và 3 nút thao tác.
 *   - Bước 4: Tính toán ràng buộc quyền cho từng nút (không được xóa nhánh mặc định/bảo vệ; cần quyền admin để đổi mặc định hoặc đổi tên nhánh nhạy cảm) và gán tooltip giải thích lý do khi bị khóa.
 *   - Bước 5: Nếu kết quả lọc rỗng, hiển thị thông báo phù hợp (không khớp từ khóa hoặc repo chưa có nhánh nào).
 */
function renderGitHubBranchList() {
    const context = ghBranchContext;
    if (!context) return;
    const list = $('gh-branches-list');
    list.replaceChildren();
    if (!context.loaded) return;
    const query = branchSearchText($('gh-branches-filter').value.trim());
    const filtered = context.branches.filter(branch => branchSearchText(branch.name).includes(query));
    $('gh-branches-summary').textContent = `${filtered.length} / ${context.branches.length} nhánh`;
    for (const branch of filtered) {
        const row = document.createElement('li');
        row.className = 'gh-branch-row';
        const name = document.createElement('strong');
        name.className = 'gh-branch-name';
        name.textContent = branch.name;
        row.appendChild(name);
        for (const label of [branch.name === context.defaultBranch ? 'Mặc định' : '', branch.protected ? 'Được bảo vệ' : '']) {
            if (!label) continue;
            const badge = document.createElement('span');
            badge.className = 'gh-branch-badge';
            badge.textContent = label;
            row.appendChild(badge);
        }
        const actions = document.createElement('div');
        actions.className = 'gh-branch-row-actions';
        for (const [action, text] of [['rename', 'Đổi tên'], ['delete', 'Xóa'], ['default', 'Đặt làm mặc định']]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = action === 'delete' ? 'btn btn-danger' : 'btn';
            button.textContent = text;
            button.setAttribute('aria-label', `${text} nhánh ${branch.name}`);
            // Kiểm tra điều kiện bảo vệ an toàn theo từng loại thao tác và quyền quản trị của tài khoản.
            const restricted = action === 'delete' ? branch.protected || branch.name === context.defaultBranch
                : action === 'default' ? !context.canAdmin || branch.name === context.defaultBranch
                : (branch.protected || branch.name === context.defaultBranch) && !context.canAdmin;
            button.disabled = ghBranchBusy || !context.canWrite || restricted;
            if (restricted) button.title = action === 'delete' ? 'Không xóa nhánh mặc định hoặc nhánh được bảo vệ.'
                : action === 'default' ? branch.name === context.defaultBranch ? 'Nhánh này đang là mặc định.' : 'Cần quyền quản trị để đổi nhánh mặc định.'
                : 'Cần quyền quản trị để đổi tên nhánh này.';
            button.addEventListener('click', () => confirmGitHubBranchAction(action, {name: branch.name}));
            actions.appendChild(button);
        }
        row.appendChild(actions);
        list.appendChild(row);
    }
    if (!filtered.length) {
        const empty = document.createElement('li');
        empty.className = 'gh-branch-row muted';
        empty.textContent = context.branches.length ? 'Không tìm thấy nhánh phù hợp.' : 'Repo chưa có nhánh. Hãy tạo commit đầu tiên trước.';
        list.appendChild(empty);
    }
}

/**
 * Chức năng: Gọi API tải danh sách nhánh mới nhất của repository từ GitHub và đồng bộ danh sách này cho mọi hộp chọn nhánh liên quan.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi cập nhật `ghBranchContext`, các thẻ `<select>` và giao diện danh sách nhánh.
 * Gọi đến đâu: Gọi API `GET /api/github/branches` qua `api()`, gọi `syncGitHubBranchControls()`, `renderGitHubBranchList()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra ngữ cảnh tồn tại và không đang bận; tăng `ghBranchRequest` để đánh dấu phiên tải hiện tại.
 *   - Bước 2: Tạm tắt quyền ghi trong lúc tải, hiển thị dòng "Đang tải nhánh từ GitHub…".
 *   - Bước 3: Gọi `/api/github/branches`; nếu người dùng đã chuyển repo hoặc có yêu cầu mới hơn thì bỏ qua kết quả cũ.
 *   - Bước 4: Cập nhật `ghBranchContext` và `ghActiveRepo.branch` (nếu nhánh cũ không còn tồn tại thì rơi về nhánh mặc định hoặc nhánh đầu tiên).
 *   - Bước 5: Cập nhật tùy chọn cho cả 5 thẻ `<select>` nhánh trên giao diện, tự động chọn nhánh nguồn khác nhánh đích nếu repo có từ 2 nhánh trở lên.
 *   - Bước 6: Vẽ danh sách nhánh; nếu tài khoản chỉ có quyền xem (hoặc repo bị archive) thì hiện cảnh báo; nếu lỗi thì hiện thông báo lỗi.
 */
async function loadGitHubBranches() {
    const context = ghBranchContext;
    if (!context || ghBranchBusy) return;
    const seq = ++ghBranchRequest;
    context.canWrite = false;
    syncGitHubBranchControls();
    renderGitHubBranchList();
    $('gh-branches-summary').textContent = 'Đang tải nhánh từ GitHub…';
    hideMsg($('gh-branches-error'));
    try {
        const data = await api('/api/github/branches?' + new URLSearchParams({owner: context.owner, repo: context.repo}));
        // Chống race condition: bỏ qua nếu người dùng đã rời màn hình hoặc đã bấm tải lại lần nữa.
        if (context !== ghBranchContext || seq !== ghBranchRequest) return;
        const firstLoad = !context.loaded;
        Object.assign(context, data, {loaded: true});
        const names = data.branches.map(branch => branch.name);
        if (!names.includes(context.branch)) context.branch = names.includes(data.defaultBranch) ? data.defaultBranch : names[0] || '';
        if (ghActiveRepo?.owner === context.owner && ghActiveRepo?.repo === context.repo) ghActiveRepo.branch = context.branch;
        // Đồng bộ danh sách nhánh cho cả màn hình chi tiết repo, màn hình push và các form tạo/gộp nhánh.
        for (const id of ['gh-detail-branch', 'gh-push-branch', 'gh-branch-create-source', 'gh-branch-merge-source', 'gh-branch-merge-target']) {
            const select = $(id);
            const previous = firstLoad ? '' : select.value;
            select.replaceChildren(...names.map(name => new Option(name, name)));
            select.value = names.includes(previous) ? previous : context.branch;
        }
        $('gh-detail-branch').value = context.branch;
        $('gh-detail-branches-count').textContent = `${names.length} Branches`;
        // Tránh trường hợp nhánh nguồn và nhánh đích mặc định giống hệt nhau gây không bấm gộp được.
        if ($('gh-branch-merge-source').value === $('gh-branch-merge-target').value && names.length > 1) {
            $('gh-branch-merge-source').value = names.find(name => name !== $('gh-branch-merge-target').value);
        }
        renderGitHubBranchList();
        if (!data.canWrite) showMsg($('gh-branches-error'), 'Bạn chỉ có quyền xem nhánh hoặc repository đang được lưu trữ.', true);
    } catch (error) {
        if (context !== ghBranchContext || seq !== ghBranchRequest) return;
        context.loaded = false;
        context.branches = [];
        $('gh-branches-list').replaceChildren();
        $('gh-branches-summary').textContent = 'Không tải được danh sách nhánh.';
        showMsg($('gh-branches-error'), error.message, true);
    } finally {
        if (context === ghBranchContext && seq === ghBranchRequest) syncGitHubBranchControls();
    }
}

/**
 * Chức năng: Mở hộp thoại modal yêu cầu người dùng xác nhận trước khi đổi tên, xóa, gộp nhánh hoặc đổi nhánh mặc định.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `action` (`'rename' | 'delete' | 'merge' | 'default'`), `payload` (dữ liệu nhánh cần xử lý, ví dụ `{ name }` hoặc `{ source, target }`).
 *   - Đầu ra: Lưu thao tác vào `ghBranchPending` và mở `<dialog id="gh-branch-dialog">`.
 * Gọi đến đâu: Thao tác DOM qua `$()` và gọi `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu không có quyền ghi hoặc đang xử lý một thao tác khác.
 *   - Bước 2: Lưu lại ngữ cảnh, loại hành động và dữ liệu vào `ghBranchPending`.
 *   - Bước 3: Điền tiêu đề, nội dung xác nhận, màu nút xác nhận (đỏ nếu là thao tác xóa) và chỉ hiện ô nhập tên mới khi hành động là `'rename'`.
 *   - Bước 4: Mở hộp thoại modal và tự động đặt con trỏ vào ô nhập tên nếu đang đổi tên nhánh.
 */
function confirmGitHubBranchAction(action, payload) {
    const context = ghBranchContext;
    if (!context?.canWrite || ghBranchBusy) return;
    ghBranchPending = {context, action, payload};
    const titles = {rename: 'Đổi tên nhánh', delete: 'Xóa nhánh', merge: 'Gộp nhánh', default: 'Đặt làm mặc định'};
    $('gh-branch-dialog-title').textContent = titles[action];
    $('gh-branch-dialog-message').textContent = action === 'merge'
        ? `${context.owner}/${context.repo}\nGộp thay đổi từ “${payload.source}” vào “${payload.target}”?`
        : action === 'default' ? `${context.owner}/${context.repo}\nĐặt “${payload.name}” làm nhánh mặc định thay cho “${context.defaultBranch}”?`
        : `${context.owner}/${context.repo}\n${titles[action]} “${payload.name}” trên GitHub?`;
    $('gh-branch-rename-wrap').hidden = action !== 'rename';
    $('gh-branch-rename-name').required = action === 'rename';
    $('gh-branch-rename-name').value = payload.name || '';
    $('gh-branch-dialog-confirm').textContent = action === 'delete' ? 'Xóa nhánh' : 'Xác nhận';
    $('gh-branch-dialog-confirm').className = action === 'delete' ? 'btn btn-danger' : 'btn btn-primary';
    hideMsg($('gh-branch-dialog-error'));
    $('gh-branch-dialog').showModal();
    if (action === 'rename') $('gh-branch-rename-name').focus();
}

/**
 * Chức năng: Gửi yêu cầu thay đổi nhánh (tạo, đổi tên, xóa, gộp, đặt mặc định) lên API backend rồi tải lại danh sách nhánh mới nhất.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `action` (tên hành động), `payload` (tham số nhánh), `context` (ngữ cảnh repo tại thời điểm bấm), `dialog` (true nếu gọi từ hộp thoại xác nhận).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật trạng thái, hiện thông báo kết quả/lỗi và tải lại danh sách nhánh.
 * Gọi đến đâu: Gọi API `POST /api/github/branches/{action}` qua `api()`, gọi `syncGitHubBranchControls()`, `renderGitHubBranchList()`, `loadGitHubBranches()`, `showMsg()`, `hideMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra không đang bận, đúng ngữ cảnh hiện tại và có quyền ghi; bật cờ `ghBranchBusy = true` để khóa các điều khiển.
 *   - Bước 2: Gửi yêu cầu tới `/api/github/branches/<action>` kèm `owner`, `repo` và `payload`.
 *   - Bước 3: Nếu đổi tên hoặc xóa đúng nhánh đang đứng, cập nhật `context.branch` sang tên mới hoặc nhánh mặc định.
 *   - Bước 4: Tạo thông báo kết quả thân thiện, đóng hộp thoại (nếu `dialog = true`), xóa trắng ô nhập tên mới (nếu là tạo nhánh), rồi gọi `loadGitHubBranches()` để đồng bộ lại.
 *   - Bước 5: Nếu lỗi, hiện lỗi ở hộp thoại (nếu mở từ hộp thoại) hoặc trên bảng chính; khối `finally` luôn mở khóa lại giao diện.
 */
async function mutateGitHubBranch(action, payload, context, dialog = false) {
    if (ghBranchBusy || context !== ghBranchContext || !context.canWrite) return;
    ghBranchBusy = true;
    syncGitHubBranchControls();
    renderGitHubBranchList();
    hideMsg($('gh-branches-error'));
    hideMsg($('gh-branches-result'));
    hideMsg($('gh-branch-dialog-error'));
    try {
        const {branch} = await api('/api/github/branches/' + action, {owner: context.owner, repo: context.repo, ...payload});
        if (context !== ghBranchContext) return;
        if (action === 'rename' && context.branch === branch.oldName) context.branch = branch.name;
        if (action === 'delete' && context.branch === branch.name) context.branch = branch.defaultBranch;
        const message = action === 'create' ? `Đã tạo nhánh ${branch.name}.`
            : action === 'rename' ? `Đã đổi tên ${branch.oldName} → ${branch.name}.`
            : action === 'delete' ? `Đã xóa nhánh ${branch.name}.`
            : action === 'default' ? `Nhánh mặc định: ${branch.name}.`
            : branch.merged ? `Đã gộp ${branch.source} → ${branch.target}.` : `${branch.target} đã có toàn bộ thay đổi của ${branch.source}.`;
        showMsg($('gh-branches-result'), message);
        setStatus('ok', message);
        if (dialog) {
            $('gh-branch-dialog').close();
            ghBranchPending = null;
        }
        if (action === 'create') $('gh-branch-new-name').value = '';
        // Tắt cờ bận trước khi gọi loadGitHubBranches() vì hàm tải nhánh sẽ bỏ qua nếu ghBranchBusy đang là true.
        ghBranchBusy = false;
        await loadGitHubBranches();
    } catch (error) {
        if (context === ghBranchContext) showMsg($(dialog ? 'gh-branch-dialog-error' : 'gh-branches-error'), error.message, true);
    } finally {
        ghBranchBusy = false;
        if (ghBranchContext) {
            syncGitHubBranchControls();
            renderGitHubBranchList();
        } else $('github-branch-btn').disabled = !ghActiveRepo;
    }
}

/**
 * Chức năng: Mở màn hình quản lý nhánh cho repository đang xem khi người dùng bấm nút "Quản lý nhánh".
 * Đầu vào / Đầu ra: Lắng nghe sự kiện `click` trên `#github-branch-btn`; ẩn các bảng con khác, hiện `#gh-branches-panel` và bắt đầu tải danh sách nhánh.
 * Gọi đến đâu: Gọi các hàm reset của các module GitHub khác (`resetGitHubCollaborators`, `resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`, `resetGitHubPush`) và `loadGitHubBranches()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa đăng nhập, chưa mở repo, không phải chủ repo hoặc đang bận.
 *   - Bước 2: Đóng và dọn sạch trạng thái của các màn hình con khác để tránh hiển thị chồng chéo.
 *   - Bước 3: Khởi tạo `ghBranchContext` mới từ `ghActiveRepo`, đặt lại bộ lọc và thu gọn hai form tạo/gộp nhánh.
 *   - Bước 4: Gọi `loadGitHubBranches()` để lấy dữ liệu nhánh từ GitHub.
 */
$('github-branch-btn').addEventListener('click', () => {
    if (!ghAuthenticated || !ghActiveRepo || ghActiveRepo.isOwner === false || ghBranchBusy) return;
    if (typeof resetGitHubCollaborators === 'function') resetGitHubCollaborators();
    if (typeof resetGitHubHistory === 'function') resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    resetGitHubBranches();
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('gh-push-panel').hidden = true;
    $('gh-repo-detail').hidden = true;
    $('gh-create-panel').hidden = true;
    $('gh-branches-panel').hidden = false;
    ghBranchContext = {owner: ghActiveRepo.owner, repo: ghActiveRepo.repo, branch: ghActiveRepo.branch, branches: [], canWrite: false};
    $('gh-branches-repo').textContent = `${ghActiveRepo.owner}/${ghActiveRepo.repo}`;
    $('gh-branches-filter').value = '';
    hideMsg($('gh-branches-result'));
    $('gh-branch-create-form').hidden = true;
    $('gh-branch-merge-form').hidden = true;
    $('gh-branch-show-create').setAttribute('aria-expanded', 'false');
    $('gh-branch-show-merge').setAttribute('aria-expanded', 'false');
    loadGitHubBranches();
});

// Nút "Quay lại": mở lại màn hình chi tiết repository ở nhánh hiện tại.
$('gh-branches-back').addEventListener('click', () => {
    if (ghBranchContext) openGitHubRepo(ghBranchContext.owner, ghBranchContext.repo, ghBranchContext.branch || null);
});
// Nút "Làm mới": gọi lại API để tải danh sách nhánh mới nhất.
$('gh-branches-refresh').addEventListener('click', loadGitHubBranches);
// Ô tìm kiếm nhánh: lọc và vẽ lại danh sách nhánh theo từng ký tự người dùng gõ.
$('gh-branches-filter').addEventListener('input', renderGitHubBranchList);

/**
 * Chức năng: Gắn sự kiện bật/tắt luân phiên giữa hai biểu mẫu "Tạo nhánh mới" và "Gộp nhánh" (chỉ mở tối đa 1 form cùng lúc).
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-branch-show-create` và `#gh-branch-show-merge`; ẩn/hiện form tương ứng và cập nhật `aria-expanded`.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Khi bấm một nút, đảo trạng thái ẩn/hiện của form tương ứng và luôn ẩn form còn lại.
 *   - Bước 2: Cập nhật thuộc tính `aria-expanded` cho cả hai nút để hỗ trợ trình đọc màn hình.
 *   - Bước 3: Nếu vừa mở form tạo nhánh thì tự động đưa con trỏ vào ô nhập tên nhánh mới.
 */
for (const action of ['create', 'merge']) {
    $('gh-branch-show-' + action).addEventListener('click', () => {
        for (const name of ['create', 'merge']) {
            const form = $('gh-branch-' + name + '-form');
            form.hidden = name === action ? !form.hidden : true;
            $('gh-branch-show-' + name).setAttribute('aria-expanded', String(!form.hidden));
        }
        if (action === 'create' && !$('gh-branch-create-form').hidden) $('gh-branch-new-name').focus();
    });
}

// Khi đổi nhánh nguồn hoặc nhánh đích trong form gộp, cập nhật lại câu hướng gộp và nút gửi.
for (const id of ['gh-branch-merge-source', 'gh-branch-merge-target']) $(id).addEventListener('change', updateGitHubMergeDirection);

/**
 * Chức năng: Xử lý gửi form tạo nhánh mới trực tiếp lên GitHub.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-branch-create-form`; gọi `mutateGitHubBranch('create', ...)`.
 * Gọi đến đâu: Gọi `mutateGitHubBranch()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn gửi form mặc định của trình duyệt.
 *   - Bước 2: Lấy tên nhánh mới (đã bỏ khoảng trắng đầu/cuối) cùng nhánh nguồn và gọi `mutateGitHubBranch('create', ...)`.
 */
$('gh-branch-create-form').addEventListener('submit', event => {
    event.preventDefault();
    if (ghBranchContext) mutateGitHubBranch('create', {name: $('gh-branch-new-name').value.trim(), source: $('gh-branch-create-source').value}, ghBranchContext);
});

/**
 * Chức năng: Xử lý gửi form gộp nhánh bằng cách mở hộp thoại xác nhận thay vì gộp ngay lập tức.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-branch-merge-form`; mở modal xác nhận gộp nhánh.
 * Gọi đến đâu: Gọi `confirmGitHubBranchAction('merge', ...)`.
 * Cách hoạt động:
 *   - Bước 1: Chặn gửi form mặc định và đọc nhánh nguồn + nhánh đích.
 *   - Bước 2: Nếu hợp lệ và hai nhánh khác nhau, gọi `confirmGitHubBranchAction('merge', { source, target })`.
 */
$('gh-branch-merge-form').addEventListener('submit', event => {
    event.preventDefault();
    const source = $('gh-branch-merge-source').value;
    const target = $('gh-branch-merge-target').value;
    if (!source || !target || source === target) return;
    confirmGitHubBranchAction('merge', {source, target});
});

/**
 * Chức năng: Thực thi thao tác đã được người dùng đồng ý trong hộp thoại xác nhận (đổi tên, xóa, gộp hoặc đặt mặc định).
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-branch-confirm-form`; gửi yêu cầu thay đổi nhánh qua `mutateGitHubBranch()`.
 * Gọi đến đâu: Gọi `mutateGitHubBranch(..., dialog = true)`.
 * Cách hoạt động:
 *   - Bước 1: Chặn hành vi submit mặc định; bỏ qua nếu không có thao tác chờ hoặc đang bận.
 *   - Bước 2: Nếu là hành động đổi tên (`rename`), bổ sung `newName` lấy từ ô nhập trong modal.
 *   - Bước 3: Gọi `mutateGitHubBranch()` với cờ `dialog = true` để tự đóng hộp thoại khi thành công hoặc báo lỗi ngay trong hộp thoại nếu thất bại.
 */
$('gh-branch-confirm-form').addEventListener('submit', event => {
    event.preventDefault();
    if (!ghBranchPending || ghBranchBusy) return;
    const {context, action, payload} = ghBranchPending;
    const values = action === 'rename' ? {...payload, newName: $('gh-branch-rename-name').value.trim()} : payload;
    mutateGitHubBranch(action, values, context, true);
});

// Nút "Hủy" trên hộp thoại xác nhận: chỉ cho đóng khi không có yêu cầu nào đang chạy.
$('gh-branch-dialog-cancel').addEventListener('click', () => {
    if (!ghBranchBusy) { ghBranchPending = null; $('gh-branch-dialog').close(); }
});
// Sự kiện nhấn Escape trên `<dialog>`: ngăn đóng hộp thoại giữa chừng khi đang gọi API.
$('gh-branch-dialog').addEventListener('cancel', event => {
    if (ghBranchBusy) event.preventDefault(); else ghBranchPending = null;
});
