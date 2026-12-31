/**
 * Làm gì: Quản lý danh sách công việc GitHub và chuyển giữa màn hình danh sách, chỉnh sửa và chi tiết.
 * Dùng đến:
 * - frontend/public/github/branches/manage-branches.js: hiển thị danh sách nhánh và xử lý thao tác tạo, gộp, đổi tên hoặc xóa nhánh GitHub.
 * - frontend/public/github/collaborators/manage-collaborators.js: hiển thị người cộng tác, lời mời và các thao tác quản lý quyền trong kho GitHub.
 * - frontend/public/github/forks/create-fork.js: hướng dẫn tạo bản sao kho GitHub của người khác và mở kho mới khi đã sẵn sàng.
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/github/issues/issue-detail.js: hiển thị trao đổi, bình luận và thao tác đóng hoặc mở lại công việc GitHub.
 * - frontend/public/github/issues/issue-editor.js: chuẩn bị biểu mẫu tạo hoặc sửa công việc, gồm nội dung, nhãn và người được giao.
 * - frontend/public/github/issues/markdown.js: dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * - frontend/public/github/labels/manage-labels.js: hiển thị và quản lý các nhãn dùng để phân loại công việc GitHub.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/IssuesController.php: nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
 */
'use strict';



// Ngữ cảnh toàn cục dùng chung cho Issues và Labels của repository đang mở.
let ghIssueContext = null;

/**
 * Làm gì: Đóng màn hình công việc và bỏ dữ liệu kho trước.
 * Cách làm:
 * 1. Xóa ngữ cảnh công việc hiện tại.
 * 2. Ẩn màn hình và đóng các hộp thoại nhãn còn mở.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function resetGitHubIssues() {
    ghIssueContext = null;
    $('gh-issues-panel').hidden = true;
    for (const id of ['gh-label-editor', 'gh-label-delete-dialog']) if ($(id).open) $(id).close();
}

/**
 * Làm gì: Chuyển giữa danh sách, soạn thảo, chi tiết và nhãn.
 * Cách làm:
 * 1. Ghi nhận màn hình cần mở và làm mất hiệu lực lần tải chi tiết cũ khi cần.
 * 2. Ẩn các phần khác, cập nhật nút điều hướng và dọn lỗi cũ.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Tải các lựa chọn dùng để lọc và soạn công việc.
 * Cách làm:
 * 1. Gửi yêu cầu lấy nhãn, người phụ trách, loại và quyền tạo.
 * 2. Bỏ phản hồi cũ rồi cập nhật bộ lọc, biểu mẫu và trạng thái nút.
 * Dùng đến:
 * - frontend/public/github/issues/issue-detail.js: hiển thị trao đổi, bình luận và thao tác đóng hoặc mở lại công việc GitHub.
 * - frontend/public/github/issues/issue-editor.js: chuẩn bị biểu mẫu tạo hoặc sửa công việc, gồm nội dung, nhãn và người được giao.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/IssuesController.php: nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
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
 * Làm gì: Tải danh sách công việc theo các bộ lọc hiện tại.
 * Cách làm:
 * 1. Đọc trạng thái, từ tìm, nhãn, người phụ trách và trang cần tải.
 * 2. Gửi yêu cầu, bỏ phản hồi cũ rồi hiện danh sách và nút chuyển trang hoặc lỗi.
 * Dùng đến:
 * - frontend/public/github/issues/markdown.js: dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/IssuesController.php: nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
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
 * Làm gì: Hiển thị toàn bộ phần tiêu đề, huy hiệu trạng thái, thông tin tóm tắt, thông tin đi kèm, nội dung Markdown gốc và phần thảo luận của một issue đã tải xong.
 * Cách làm:
 * 1. Lưu issue vào ngữ cảnh, mở pane 'detail' và hiện khung nội dung chính.
 * 2. Điền tiêu đề + #số, huy hiệu Open/Closed/PlanningStatus, tác giả, số bình luận, assignees, type, labels và bật/tắt nút Edit / Close-Reopen.
 * 3. Gọi (tải dòng sự kiện/bình luận) và (render nội dung mô tả chính của issue).
 * Dùng đến:
 * - frontend/public/github/issues/issue-detail.js: hiển thị trao đổi, bình luận và thao tác đóng hoặc mở lại công việc GitHub.
 * - frontend/public/github/issues/markdown.js: dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Mở và tải công việc được chọn.
 * Cách làm:
 * 1. Chuyển sang chi tiết, dọn nội dung trước và hiện trạng thái tải.
 * 2. Yêu cầu công việc rồi hiển thị kết quả nếu vẫn đang xem mục đó.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/IssuesController.php: nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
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
 * Làm gì: Cập nhật trạng thái của công việc đang xem.
 * Cách làm:
 * 1. Kiểm tra quyền, khóa thao tác lặp và gửi thay đổi.
 * 2. Chỉ cập nhật đúng công việc còn đang mở; báo lỗi và mở lại các nút khi xong.
 * Dùng đến:
 * - frontend/public/github/issues/issue-detail.js: hiển thị trao đổi, bình luận và thao tác đóng hoặc mở lại công việc GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/IssuesController.php: nhận yêu cầu xem, tạo hoặc sửa các việc cần giải quyết trên GitHub.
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
