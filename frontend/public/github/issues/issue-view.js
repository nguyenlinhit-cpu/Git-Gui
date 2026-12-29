'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (issues/issue-view.js)
 * ============================================================================
 * - Là bộ điều phối trung tâm của toàn bộ khu vực "GitHub Issues & Labels":
 *   quản lý ngữ cảnh `ghIssueContext`, chuyển đổi qua lại giữa 4 màn hình con
 *   (`list` - danh sách issue, `editor` - tạo/sửa issue, `detail` - chi tiết
 *   issue, `labels` - quản lý nhãn), tải tùy chọn lọc, tải danh sách issue có
 *   tìm kiếm/lọc/sắp xếp/phân trang, mở chi tiết issue và đóng/mở lại issue.
 * - Hình dung đơn giản: Giống thanh điều hướng chính của mục "Issues" trên
 *   GitHub — nắm giữ trạng thái chung và điều khiển việc chuyển qua lại giữa
 *   danh sách, trình soạn thảo, chi tiết thảo luận và trang quản lý nhãn.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi hàm `resetGitHubIssues()` từ `manage-github.js`,
 *   `manage-branches.js`, `push-commits.js`, `collaborators/manage-collaborators.js`,
 *   `forks/create-fork.js`.
 * - Cung cấp `ghIssueContext`, `showIssuePane()`, `loadIssueOptions()`,
 *   `loadIssueList()`, `renderIssueDetail()`, `openIssueDetail()`,
 *   `updateCurrentIssueState()` cho `issue-detail.js`, `issue-editor.js` và
 *   `labels/manage-labels.js`.
 * - Gọi `renderIssueEditorChoices()`, `openIssueEditor()` (từ `issue-editor.js`),
 *   `renderIssueDiscussion()`, `syncIssueCommentControls()` (từ `issue-detail.js`),
 *   `issueLabelPill()`, `loadIssueMarkdown()` (từ `markdown.js`),
 *   `loadGitHubLabels()` (từ `labels/manage-labels.js`), `openGitHubRepo()`
 *   (từ `manage-github.js`).
 * - Gọi API backend:
 *   + `GET /api/github/issues/options`
 *   + `GET /api/github/issues`
 *   + `GET /api/github/issue`
 *   + `POST /api/github/issues/update`
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Bấm nút "Issues" (`#github-issue-btn`) khi đang xem repo -> khởi tạo
 *    `ghIssueContext`, mở pane `'list'`, chạy song song `loadIssueOptions()` và
 *    `loadIssueList()`.
 * 2. Bấm tiêu đề 1 issue -> gọi `openIssueDetail(number)` tải dữ liệu từ server
 *    rồi gọi `renderIssueDetail(issue)` để hiển thị đầy đủ nội dung + thảo luận.
 * 3. Bấm "Close issue" / "Reopen issue" -> gọi `updateCurrentIssueState()` gửi
 *    thay đổi trạng thái lên GitHub và vẽ lại chi tiết issue mới nhất.
 * ============================================================================
 */

// Ngữ cảnh toàn cục dùng chung cho Issues và Labels của repository đang mở.
let ghIssueContext = null;

/**
 * Chức năng: Dọn sạch trạng thái và ẩn toàn bộ khu vực Issues & Labels (bao gồm đóng các hộp thoại tạo/xóa label nếu đang mở).
 * Đầu vào / Đầu ra: Không nhận tham số; đặt `ghIssueContext = null` và ẩn `#gh-issues-panel`.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Đặt `ghIssueContext = null` (làm mất hiệu lực mọi request mạng cũ).
 *   - Bước 2: Ẩn bảng `#gh-issues-panel` và đóng hai modal `#gh-label-editor`, `#gh-label-delete-dialog` nếu đang mở.
 */
function resetGitHubIssues() {
    ghIssueContext = null;
    $('gh-issues-panel').hidden = true;
    for (const id of ['gh-label-editor', 'gh-label-delete-dialog']) if ($(id).open) $(id).close();
}

/**
 * Chức năng: Chuyển đổi hiển thị giữa 4 màn hình con bên trong khu vực Issues (`'list'`, `'editor'`, `'detail'`, `'labels'`).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `name` (tên màn hình con cần mở).
 *   - Đầu ra: Cập nhật `ghIssueContext.pane`, ẩn các pane còn lại, đánh dấu nút tab điều hướng Issues/Labels đang bật và ẩn thông báo lỗi cũ.
 * Gọi đến đâu: Gọi `hideMsg()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu rời khỏi pane `'detail'`, tăng `detailSeq` để hủy mọi request tải chi tiết issue đang chạy.
 *   - Bước 2: Ẩn/hiện đúng pane tương ứng, cập nhật `aria-pressed` cho hai nút điều hướng `#gh-issues-nav` và `#gh-labels-nav`.
 */
function showIssuePane(name) {
    if (!ghIssueContext) return;
    ghIssueContext.pane = name;
    if (name !== 'detail') ghIssueContext.detailSeq++;
    for (const value of ['list', 'editor', 'detail']) $('gh-issue-' + value + '-pane').hidden = name !== value;
    $('gh-label-list-pane').hidden = name !== 'labels';
    $('gh-issues-nav').setAttribute('aria-pressed', String(name !== 'labels'));
    $('gh-labels-nav').setAttribute('aria-pressed', String(name === 'labels'));
    hideMsg($('gh-issues-error'));
}

/**
 * Chức năng: Tải các tùy chọn cấu hình của Issues trên repository (danh sách labels, assignees, issue types, trạng thái hỗ trợ và quyền tạo/cấu hình) để điền cho bộ lọc lẫn trình soạn thảo.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi lưu `context.options` và cập nhật các thẻ `<select>` lọc cùng giao diện editor/detail.
 * Gọi đến đâu: Gọi API `GET /api/github/issues/options` qua `api()`, gọi `renderIssueEditorChoices()`, `syncIssueCommentControls()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `context.optionsSeq` để chống ghi đè nếu tải nhiều lần.
 *   - Bước 2: Gọi `/api/github/issues/options`; khi về thì lưu vào `context.options` và bật/tắt nút "New issue" theo `data.canCreate`.
 *   - Bước 3: Điền danh sách lựa chọn cho các bộ lọc Label, Assignee và Type (giữ nguyên giá trị đang chọn nếu còn tồn tại), rồi cập nhật trình soạn thảo và khung chi tiết.
 */
async function loadIssueOptions() {
    const context = ghIssueContext;
    if (!context) return;
    const seq = ++context.optionsSeq;
    $('gh-issue-options-status').textContent = 'Đang tải các lựa chọn…';
    try {
        const data = await api('/api/github/issues/options?' + new URLSearchParams({owner: context.owner, repo: context.repo}));
        if (context !== ghIssueContext || seq !== context.optionsSeq) return;
        context.options = data;
        $('gh-issue-new').disabled = context.busy || !data.canCreate;
        const selected = $('gh-issue-label-filter').value;
        $('gh-issue-label-filter').replaceChildren(new Option('Tất cả label', ''), ...data.labels.map(label => new Option(label.name, label.name)));
        $('gh-issue-label-filter').value = data.labels.some(label => label.name === selected) ? selected : '';
        const assignee = $('gh-issue-assignee-filter').value;
        $('gh-issue-assignee-filter').replaceChildren(new Option('Assignees: tất cả', ''), new Option('Chưa giao', 'none'), ...data.assignees.map(name => new Option(name, name)));
        $('gh-issue-assignee-filter').value = assignee === 'none' || data.assignees.includes(assignee) ? assignee : '';
        const type = $('gh-issue-type-filter').value;
        $('gh-issue-type-filter').replaceChildren(new Option('Types: tất cả', ''), ...data.types.map(item => new Option(item.name, item.name)));
        $('gh-issue-type-filter').value = data.types.some(item => item.name === type) ? type : '';
        $('gh-issue-type-filter').hidden = !data.typesSupported;
        renderIssueEditorChoices();
        if(context.pane==='detail')syncIssueCommentControls();
    } catch (error) {
        if (context !== ghIssueContext || seq !== context.optionsSeq) return;
        $('gh-issue-options-status').textContent = error.message;
        $('gh-issue-new').disabled = true;
        showMsg($('gh-issues-error'), error.message, true);
    }
}

/**
 * Chức năng: Tải một trang danh sách Issue theo trạng thái (`open`/`closed`), từ khóa tìm kiếm, label, tác giả, người phụ trách, loại issue và kiểu sắp xếp hiện tại.
 * Đầu vào / Đầu ra: Không nhận tham số; trả về Promise hoàn tất sau khi dựng lại `#gh-issue-list`, cập nhật số lượng Open/Closed và nút phân trang Trước/Sau.
 * Gọi đến đâu: Gọi API `GET /api/github/issues` qua `api()`, gọi `openIssueDetail()`, `issueLabelPill()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `context.listSeq`, xóa danh sách cũ, hiện chữ "Đang tải Issues…" và khóa tạm nút phân trang.
 *   - Bước 2: Thu thập toàn bộ bộ lọc từ DOM thành query string và gọi `/api/github/issues`.
 *   - Bước 3: Cập nhật bộ đếm Open/Closed, dựng từng dòng `<li>` gồm biểu tượng mở/đóng, nút tiêu đề mở chi tiết, các viên nhãn màu và thông tin `#số · tác giả · số bình luận`.
 *   - Bước 4: Cập nhật số trang, bật/tắt nút Trước/Sau và hiện ghi chú nếu không có kết quả hoặc chạm giới hạn 1.000 kết quả của GitHub Search.
 */
async function loadIssueList() {
    const context = ghIssueContext;
    if (!context) return;
    const seq = ++context.listSeq;
    $('gh-issue-list').replaceChildren();
    $('gh-issue-list-status').hidden = false;
    $('gh-issue-list-status').textContent = 'Đang tải Issues…';
    $('gh-issue-prev').disabled = true;
    $('gh-issue-next').disabled = true;
    hideMsg($('gh-issues-error'));
    const query = new URLSearchParams({owner: context.owner, repo: context.repo, state: context.state,
        q: $('gh-issue-query').value.trim(), label: $('gh-issue-label-filter').value, page: String(context.page), author: $('gh-issue-author-filter').value.trim(),
        assignee: $('gh-issue-assignee-filter').value, type: $('gh-issue-type-filter').value, sort: $('gh-issue-sort').value || 'created-desc'});
    try {
        const data = await api('/api/github/issues?' + query);
        if (context !== ghIssueContext || seq !== context.listSeq) return;
        $('gh-issue-open-count').textContent = String(data.counts.open || 0);
        $('gh-issue-closed-count').textContent = String(data.counts.closed || 0);
        $('gh-issue-open-tab').setAttribute('aria-pressed', String(context.state === 'open'));
        $('gh-issue-closed-tab').setAttribute('aria-pressed', String(context.state === 'closed'));
        for (const issue of data.items) {
            const row = document.createElement('li');
            row.className = 'gh-issue-row';
            const icon = document.createElement('span');
            icon.className = 'gh-issue-symbol ' + issue.state;
            icon.textContent = issue.state === 'open' ? '◉' : '✓';
            const content = document.createElement('div');
            content.className = 'gh-issue-row-content';
            const title = document.createElement('button');
            title.type = 'button';
            title.className = 'gh-issue-title-link';
            title.textContent = issue.title;
            title.addEventListener('click', () => openIssueDetail(issue.number));
            const labels = document.createElement('span');
            labels.className = 'gh-issue-labels';
            for (const label of issue.labels) labels.appendChild(issueLabelPill(label));
            const meta = document.createElement('p');
            meta.className = 'muted';
            meta.textContent = `#${issue.number} · ${issue.author} · ${issue.comments} bình luận`;
            content.append(title, labels, meta);
            row.append(icon, content);
            $('gh-issue-list').appendChild(row);
        }
        $('gh-issue-page').textContent = String(context.page);
        $('gh-issue-prev').disabled = context.page === 1;
        $('gh-issue-next').disabled = !data.hasNext;
        $('gh-issue-new').disabled = context.busy || !data.canCreate;
        $('gh-issue-list-status').hidden = data.items.length > 0 && !data.limited && !data.incomplete;
        $('gh-issue-list-status').textContent = !data.items.length ? 'No results matched your search. Thử đổi bộ lọc hoặc tạo issue mới.'
            : data.incomplete ? 'GitHub chưa trả đủ kết quả. Hãy thử lại.' : data.limited ? 'GitHub trả tối đa 1.000 kết quả. Hãy thêm từ khóa để thu hẹp.' : '';
    } catch (error) {
        if (context !== ghIssueContext || seq !== context.listSeq) return;
        $('gh-issue-list-status').textContent = 'Không tải được Issues.';
        $('gh-issue-new').disabled = true;
        showMsg($('gh-issues-error'), error.message, true);
    }
}

/**
 * Chức năng: Hiển thị toàn bộ phần tiêu đề, huy hiệu trạng thái, thông tin tóm tắt, metadata, nội dung Markdown gốc và phần thảo luận của một issue đã tải xong.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `issue` (đối tượng chi tiết issue do backend trả về).
 *   - Đầu ra: Lưu `context.issue = issue`, chuyển sang pane `'detail'`, điền đầy đủ dữ liệu và tải Markdown mô tả.
 * Gọi đến đâu: Gọi `showIssuePane()`, `issueLabelPill()`, `renderIssueDiscussion()` (từ `issue-detail.js`) và `loadIssueMarkdown()` (từ `markdown.js`).
 * Cách hoạt động:
 *   - Bước 1: Lưu `issue` vào ngữ cảnh, mở pane `'detail'` và hiện khung nội dung chính.
 *   - Bước 2: Điền tiêu đề + `#số`, huy hiệu Open/Closed/PlanningStatus, tác giả, số bình luận, assignees, type, labels và bật/tắt nút Edit / Close-Reopen.
 *   - Bước 3: Gọi `renderIssueDiscussion(issue)` (tải dòng sự kiện/bình luận) và `loadIssueMarkdown()` (render nội dung mô tả chính của issue).
 */
function renderIssueDetail(issue) {
    const context = ghIssueContext;
    if (!context) return;
    context.issue = issue;
    showIssuePane('detail');
    $('gh-issue-detail-columns').hidden=false;
    $('gh-issue-detail-loading').hidden=true;
    $('gh-issue-detail-retry').hidden=true;
    $('gh-issue-detail-state').hidden=false;
    $('gh-issue-detail-meta').hidden=false;
    $('gh-issue-detail-title').textContent = issue.title;
    const number=document.createElement('span');number.className='muted';number.textContent=' #'+issue.number;
    $('gh-issue-detail-title').appendChild(number);
    $('gh-issue-detail-state').textContent = issue.state === 'open' ? '◉ '+(issue.planningStatus||'Open') : '✓ '+(issue.planningStatus||'Closed');
    $('gh-issue-detail-state').className = 'gh-issue-state ' + issue.state;
    $('gh-issue-detail-meta').textContent = `${issue.author} · ${issue.comments} bình luận`;
    $('gh-issue-detail-assignees').textContent = issue.assignees.join(', ') || 'No one';
    $('gh-issue-detail-type').textContent = issue.type || 'No type';
    $('gh-issue-detail-labels').replaceChildren(...issue.labels.map(issueLabelPill));
    $('gh-issue-edit').disabled = context.busy || !issue.canEdit;
    $('gh-issue-state-toggle').disabled = context.busy || !issue.canEdit;
    $('gh-issue-state-toggle').textContent = issue.state === 'open' ? 'Close issue' : 'Reopen issue';
    renderIssueDiscussion(issue);
    loadIssueMarkdown(context, issue.body || '_No description provided._', $('gh-issue-detail-frame'), $('gh-issue-detail-status'));
}

/**
 * Chức năng: Chuyển sang màn hình chi tiết, hiện trạng thái đang tải và gọi API lấy dữ liệu đầy đủ của issue theo số thứ tự `#number`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `number` (số thứ tự của issue cần mở).
 *   - Đầu ra: Promise hoàn tất sau khi gọi `renderIssueDetail(issue)` (hoặc hiện thông báo lỗi kèm nút "Thử lại").
 * Gọi đến đâu: Gọi `showIssuePane()`, API `GET /api/github/issue` qua `api()`, `renderIssueDetail()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `context.detailSeq` và `context.activitySeq` để hủy toàn bộ request của issue trước, ẩn nội dung cũ và hiện "Đang tải issue…".
 *   - Bước 2: Gọi `/api/github/issue?owner=...&repo=...&number=...`.
 *   - Bước 3: Nếu phiên vẫn hợp lệ thì gọi `renderIssueDetail(issue)`; nếu lỗi thì hiện nút thử lại và báo lỗi.
 */
async function openIssueDetail(number) {
    const context = ghIssueContext;
    if (!context) return;
    const seq = ++context.detailSeq;
    showIssuePane('detail');
    context.issue = null;
    context.detailNumber=number;
    context.activitySeq=(context.activitySeq||0)+1;
    $('gh-issue-detail-columns').hidden=true;
    $('gh-issue-detail-sidebar').hidden=true;
    $('gh-issue-detail-loading').hidden=false;
    $('gh-issue-detail-loading').textContent='Đang tải issue…';
    $('gh-issue-detail-retry').hidden=true;
    $('gh-issue-detail-state').hidden=true;
    $('gh-issue-detail-meta').hidden=true;
    $('gh-issue-comment-submit').disabled=true;
    $('gh-issue-detail-title').textContent = `Issue #${number}`;
    $('gh-issue-edit').disabled = true;
    $('gh-issue-state-toggle').disabled = true;
    $('gh-issue-detail-frame').srcdoc = '';
    $('gh-issue-detail-status').hidden = false;
    $('gh-issue-detail-status').textContent = 'Đang tải issue…';
    try {
        const {issue} = await api('/api/github/issue?' + new URLSearchParams({owner: context.owner, repo: context.repo, number: String(number)}));
        if (context === ghIssueContext && seq === context.detailSeq) renderIssueDetail(issue);
    } catch (error) {
        if (context === ghIssueContext && seq === context.detailSeq) {
            $('gh-issue-detail-loading').textContent='Không tải được issue.';
            $('gh-issue-detail-retry').hidden=false;
            showMsg($('gh-issues-error'), error.message, true);
        }
    }
}

/**
 * Chức năng: Mở toàn bộ khu vực Issues & Labels cho repository hiện tại khi người dùng bấm nút "Issues" ở thanh thao tác bên trái.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-issue-btn`; khởi tạo `ghIssueContext`, đặt lại mọi bộ lọc và tải tùy chọn + danh sách issue trang 1.
 * Gọi đến đâu: Gọi các hàm reset của các module khác (`resetGitHubFork`, `resetGitHubCollaborators`, `resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`, `resetGitHubPush`), `showIssuePane()`, `loadIssueOptions()`, `loadIssueList()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa đăng nhập hoặc chưa mở repository.
 *   - Bước 2: Reset và ẩn tất cả các màn hình con khác, hiện `#gh-issues-panel`.
 *   - Bước 3: Khởi tạo `ghIssueContext` mới, đặt lại các ô lọc về mặc định, mở pane `'list'` và gọi song song `loadIssueOptions()` cùng `loadIssueList()`.
 */
$('github-issue-btn').addEventListener('click', () => {
    if (!ghAuthenticated || !ghActiveRepo) return;
    if (typeof resetGitHubFork === 'function') resetGitHubFork();
    if (typeof resetGitHubCollaborators === 'function') resetGitHubCollaborators();
    if (typeof resetGitHubHistory === 'function') resetGitHubHistory();
    resetGitHubIssues();
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('gh-push-panel').hidden = true;
    $('gh-repo-detail').hidden = true;
    $('gh-create-panel').hidden = true;
    $('gh-issues-panel').hidden = false;
    ghIssueContext = {owner: ghActiveRepo.owner, repo: ghActiveRepo.repo, branch: ghActiveRepo.branch, state: 'open', page: 1,
        listSeq: 0, detailSeq: 0, optionsSeq: 0, markdownSeq: 0, labelSeq: 0, options: null, busy: false, labels: [], labelsWritable: false, issue: null, editorOriginal: null};
    ghIssueContext.labelState = 'active';
    $('gh-issues-repo').textContent = `${ghActiveRepo.owner}/${ghActiveRepo.repo}`;
    $('gh-issue-query').value = '';
    $('gh-issue-author-filter').value = '';
    $('gh-issue-assignee-filter').replaceChildren(new Option('Assignees: tất cả', ''));
    $('gh-issue-type-filter').replaceChildren(new Option('Types: tất cả', ''));
    $('gh-issue-sort').value = 'created-desc';
    $('gh-issue-label-filter').replaceChildren(new Option('Tất cả label', ''));
    hideMsg($('gh-issues-result'));
    showIssuePane('list');
    loadIssueOptions();
    loadIssueList();
});
// Nút "Quay lại repository": mở lại màn hình chi tiết repository ở đúng nhánh đang xem.
$('gh-issues-back-repo').addEventListener('click', () => {
    if (ghIssueContext) openGitHubRepo(ghIssueContext.owner, ghIssueContext.repo, ghIssueContext.branch || null);
});
// Tab điều hướng "Issues": chuyển sang danh sách issue và tải mới.
$('gh-issues-nav').addEventListener('click', () => {
    if (!ghIssueContext || ghIssueContext.busy) return;
    showIssuePane('list');loadIssueList();
});
// Tab điều hướng "Labels": chuyển sang màn hình quản lý nhãn và gọi `loadGitHubLabels()` (từ `labels/manage-labels.js`).
$('gh-labels-nav').addEventListener('click', () => {
    if (!ghIssueContext || ghIssueContext.busy) return;
    showIssuePane('labels');loadGitHubLabels();
});
// Hai tab "Open" và "Closed": đổi bộ lọc trạng thái về trang 1 và tải lại danh sách.
for (const state of ['open', 'closed']) $('gh-issue-' + state + '-tab').addEventListener('click', () => {
    if (!ghIssueContext) return;
    ghIssueContext.state = state;ghIssueContext.page = 1;loadIssueList();
});
// Gửi form tìm kiếm và thay đổi các bộ lọc Label / Assignee / Type / Sort: đặt về trang 1 và tải lại.
$('gh-issue-search-form').addEventListener('submit', event => {event.preventDefault();if (ghIssueContext) {ghIssueContext.page=1;loadIssueList();}});
$('gh-issue-label-filter').addEventListener('change', () => {if (ghIssueContext) {ghIssueContext.page=1;loadIssueList();}});
for (const id of ['gh-issue-assignee-filter', 'gh-issue-type-filter', 'gh-issue-sort']) $(id).addEventListener('change', () => {if(ghIssueContext){ghIssueContext.page=1;loadIssueList();}});
// Nút làm mới danh sách issue và 2 nút phân trang Trước / Sau.
$('gh-issue-refresh').addEventListener('click', loadIssueList);
$('gh-issue-prev').addEventListener('click', () => {if (ghIssueContext?.page > 1) {ghIssueContext.page--;loadIssueList();}});
$('gh-issue-next').addEventListener('click', () => {if (ghIssueContext) {ghIssueContext.page++;loadIssueList();}});
// Nút quay lại danh sách từ trang chi tiết issue và nút mở trình chỉnh sửa issue hiện tại.
$('gh-issue-detail-back').addEventListener('click', () => {if(ghIssueContext?.busy)return;showIssuePane('list');loadIssueList();});
$('gh-issue-edit').addEventListener('click', () => {if (ghIssueContext?.issue?.canEdit) openIssueEditor(ghIssueContext.issue);});

/**
 * Chức năng: Gửi yêu cầu thay đổi trạng thái (đóng, mở lại, đổi lý do đóng hoặc trạng thái lập kế hoạch) cho issue đang xem và vẽ lại giao diện với kết quả mới nhất từ GitHub.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `changes` (đối tượng các trường thay đổi như `{ state: 'open' }`, `{ state: 'closed', state_reason: 'not_planned' }`, hoặc `{ status: 'Duplicate', duplicateNumber: 12 }`).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật thành công và gọi `renderIssueDetail(issue)` (hoặc hiện thông báo lỗi).
 * Gọi đến đâu: Gọi API `POST /api/github/issues/update` qua `api()`, gọi `syncIssueCommentControls()`, `renderIssueDetail()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra issue có quyền sửa (`current?.canEdit`) và không đang bận; ghi nhớ `seq = context.detailSeq`.
 *   - Bước 2: Bật `context.busy = true`, khóa các nút điều khiển và gửi `{ owner, repo, number, ...changes }` tới `/api/github/issues/update`.
 *   - Bước 3: Nếu người dùng vẫn đang xem đúng issue đó thì vẽ lại bằng `renderIssueDetail(issue)`; khối `finally` luôn tắt `busy` và đồng bộ lại nút.
 */
async function updateCurrentIssueState(changes) {
    const context = ghIssueContext;
    const current = context?.issue;
    const seq=context?.detailSeq;
    if (!current?.canEdit || context.busy) return;
    context.busy=true;
    syncIssueCommentControls();
    $('gh-issue-state-toggle').disabled=true;
    $('gh-issue-edit').disabled=true;
    try {
        const {issue}=await api('/api/github/issues/update',{owner:context.owner,repo:context.repo,number:current.number,...changes});
        if(context===ghIssueContext&&seq===context.detailSeq&&context.pane==='detail'&&context.issue?.number===current.number)renderIssueDetail(issue);
    } catch(error) {if(context===ghIssueContext&&seq===context.detailSeq&&context.pane==='detail')showMsg($('gh-issues-error'),error.message,true);}
    finally {context.busy=false;if(context===ghIssueContext&&context.issue){$('gh-issue-state-toggle').disabled=!context.issue.canEdit;$('gh-issue-edit').disabled=!context.issue.canEdit;syncIssueCommentControls();}}
}

/**
 * Chức năng: Xử lý bấm nút chính "Close issue / Reopen issue" ở cuối trang chi tiết issue (tự áp dụng lý do đóng mà chủ repo đã chọn trong menu tách nếu có).
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-issue-state-toggle`; gọi `updateCurrentIssueState()`.
 * Gọi đến đâu: Gọi `updateCurrentIssueState()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu issue đang đóng (`closed`), gửi `{ state: 'open' }` để mở lại.
 *   - Bước 2: Nếu đang mở và người dùng là chủ repo, gửi theo `context.closeStatus` (`Done` / `Not planned`) tùy theo repo có hỗ trợ `statusesSupported` hay không; nếu không phải chủ repo thì chỉ gửi `{ state: 'closed' }`.
 */
$('gh-issue-state-toggle').addEventListener('click',()=>{
    const context=ghIssueContext;
    const issue=context?.issue;
    if(!issue)return;
    if(issue.state==='closed')return updateCurrentIssueState({state:'open'});
    if(issue.isOwner===true) {
        const status=context.closeStatus||'Done';
        return updateCurrentIssueState(context.options?.statusesSupported?{status}:{state:'closed',state_reason:status==='Not planned'?'not_planned':'completed'});
    }
    return updateCurrentIssueState({state:'closed'});
});
