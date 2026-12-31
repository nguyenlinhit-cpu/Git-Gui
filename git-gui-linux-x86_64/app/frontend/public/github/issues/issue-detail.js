'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (issues/issue-detail.js)
 * ============================================================================
 * - Phụ trách phần thảo luận và thao tác tương tác bên trong màn hình "Chi tiết
 *   Issue": hiển thị dòng thời gian sự kiện + bình luận Markdown, danh sách
 *   người tham gia, khung viết bình luận mới (kèm tab Write/Preview và thanh
 *   công cụ định dạng), nút chỉnh sửa nhanh Assignees/Labels/Type ở cột bên
 *   phải và menu tách Đóng / Mở lại Issue kèm chọn trạng thái chi tiết (Done,
 *   Not planned, Duplicate kèm số issue gốc, Draft/Backlog/Todo/In progress/In review).
 * - Hình dung đơn giản: Nếu `issue-view.js` dựng phần "vỏ" và tiêu đề của một
 *   Issue, thì `issue-detail.js` thổi sự sống vào cuộc trò chuyện — tải từng
 *   bình luận/sự kiện, cho phép viết phản hồi mới và đổi trạng thái đóng/mở.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `issues/issue-view.js`: `renderIssueDiscussion(issue)` và
 *   `syncIssueCommentControls()`.
 * - Gọi lại `issues/issue-view.js`: `openIssueDetail()`, `updateCurrentIssueState()`,
 *   biến toàn cục `ghIssueContext`.
 * - Gọi `issues/issue-editor.js`: `openIssueEditor()`.
 * - Gọi `issues/markdown.js`: `loadIssueMarkdown()`, `formatIssueText()`.
 * - Gọi API backend:
 *   + `GET /api/github/issues/activity?owner=...&repo=...&number=...&page=...`
 *   + `POST /api/github/issues/comment`
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khi mở 1 issue, `renderIssueDiscussion()` vẽ thông tin người mở, danh sách
 *    người được giao, dọn khung bình luận (nếu sang issue khác) rồi gọi
 *    `loadIssueActivity(true)` để tải dòng sự kiện + bình luận.
 * 2. Mỗi mục hoạt động được `appendIssueActivity()` vẽ thành hộp bình luận
 *    (render Markdown trong `iframe` sandbox) hoặc dòng sự kiện (gán nhãn, đóng, mở…).
 * 3. Người dùng gửi bình luận qua `#gh-issue-comment-form` hoặc chọn trạng thái
 *    đóng/mở mới qua menu `#gh-issue-close-menu`.
 * ============================================================================
 */

/**
 * Chức năng: Định dạng chuỗi thời gian ISO sang ngày giờ dễ đọc theo chuẩn tiếng Việt.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `value` (chuỗi thời gian từ GitHub API).
 *   - Đầu ra: Chuỗi ngày giờ `vi-VN`, hoặc chuỗi rỗng nếu không hợp lệ.
 * Gọi đến đâu: Dùng `Date.prototype.toLocaleString('vi-VN')`.
 * Cách hoạt động:
 *   - Bước 1: Tạo đối tượng `Date`, kiểm tra `Number.isNaN(date.getTime())` và trả chuỗi định dạng tương ứng.
 */
function issueDisplayDate(value) {
    const date=new Date(value);
    return Number.isNaN(date.getTime())?'':date.toLocaleString('vi-VN');
}

/**
 * Chức năng: Tạo phần tử ảnh đại diện nhỏ hình tròn cho tài khoản GitHub theo `login` (hiển thị chữ cái đầu làm nền dự phòng nếu ảnh không tải được).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `login` (tên tài khoản GitHub, có thể có đuôi `[bot]`).
 *   - Đầu ra: Phần tử `<span class="gh-issue-avatar">` chứa chữ cái đầu và thẻ `<img>` tải từ `https://github.com/<login>.png?size=40`.
 * Gọi đến đâu: Dùng `document.createElement()` và `encodeURIComponent()`.
 * Cách hoạt động:
 *   - Bước 1: Tạo `<span>` đặt `title = login` và chữ cái đầu viết hoa.
 *   - Bước 2: Chỉ gắn ảnh `<img>` nếu `login` khớp đúng định dạng username GitHub hợp lệ (`^[a-z0-9-]+(?:\[bot\])?$`); nếu lỗi ảnh thì ẩn `<img>`.
 */
function issueUserAvatar(login) {
    const avatar=document.createElement('span');
    avatar.className='gh-issue-avatar';avatar.title=login;avatar.textContent=(login||'?').slice(0,1).toUpperCase();
    // Kiểm tra chặt cú pháp tên tài khoản GitHub để tạo URL ảnh đại diện an toàn.
    if(/^[a-z0-9-]+(?:\[bot\])?$/i.test(login||'')) {
        const image=document.createElement('img');image.alt='';image.loading='lazy';image.referrerPolicy='no-referrer';
        image.src='https://github.com/'+encodeURIComponent(login)+'.png?size=40';
        image.addEventListener('error',()=>{image.hidden=true;});
        avatar.appendChild(image);
    }
    return avatar;
}

/**
 * Chức năng: Đồng bộ trạng thái bật/tắt của khung viết bình luận, thanh công cụ Markdown, nút tạo issue mới, các nút chỉnh sửa metadata (Assignees/Labels/Type) và menu đóng/mở issue.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật thuộc tính `disabled`, `title` và văn bản lý do quyền hạn trên giao diện chi tiết issue.
 * Gọi đến đâu: Gọi `renderIssueCloseMenu()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Vẽ lại menu đóng/mở issue.
 *   - Bước 2: Kiểm tra `issue?.canComment && !context.busy` để bật/tắt ô nhập bình luận, nút gửi (chỉ bật khi đã có chữ) và các nút định dạng.
 *   - Bước 3: Xác định lý do nếu không được sửa metadata (đang bận, không phải chủ repo hoặc không có quyền sửa) và khóa 3 nút chỉnh Assignees/Labels/Type kèm tooltip giải thích.
 */
function syncIssueCommentControls() {
    const context=ghIssueContext;
    const issue=context?.issue;
    renderIssueCloseMenu();
    const allowed=issue?.canComment===true&&!context.busy;
    $('gh-issue-comment-input').disabled=!allowed;
    $('gh-issue-comment-submit').disabled=!allowed||!$('gh-issue-comment-input').value.trim();
    $('gh-issue-comment-permission').textContent=issue&&!issue.canComment?'Bình luận không khả dụng: repository archived hoặc cuộc thảo luận đã khóa với tài khoản này.':'';
    $('gh-issue-detail-new').disabled=context?.busy||!context?.options?.canCreate;
    const metadataReason=context?.busy?'Đang lưu thay đổi…':issue?.isOwner!==true?'Chỉ chủ repo được chỉnh các mục này.':!issue?.canEdit?'GitHub chưa cho phép chỉnh issue: hãy kiểm tra repo archived và quyền của phiên đăng nhập.':'';
    $('gh-issue-metadata-status').textContent=metadataReason;
    for(const kind of ['assignees','labels','type']) {
        const button=$('gh-issue-detail-'+kind+'-edit');
        button.disabled=Boolean(metadataReason);
        button.title=metadataReason||'Chỉnh '+kind;
    }
    for(const button of $('gh-issue-comment-tools').querySelectorAll('button'))button.disabled=!allowed;
}

/**
 * Chức năng: Chuyển đổi giữa tab "Write" (soạn bình luận) và "Preview" (xem trước Markdown) cho khung nhập bình luận mới.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `preview` (boolean — `true` để xem trước, `false` để quay về viết).
 *   - Đầu ra: Cập nhật trạng thái ARIA, ẩn/hiện panel và tải bản xem trước Markdown nếu đang ở tab Preview.
 * Gọi đến đâu: Gọi `loadIssueMarkdown()` (từ `issues/markdown.js`) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Cập nhật `aria-selected`, `tabIndex` và `hidden` cho cả hai tab `write` và `preview`.
 *   - Bước 2: Ẩn thanh công cụ định dạng khi xem trước; nếu `preview = true` thì gọi `loadIssueMarkdown()`, ngược lại xóa mã yêu cầu trên iframe để hủy bản preview đang bay.
 */
function setIssueCommentTab(preview) {
    for(const name of ['write','preview']) {
        const selected=(name==='preview')===preview;
        const tab=$('gh-issue-comment-'+name+'-tab');
        tab.setAttribute('aria-selected',String(selected));tab.tabIndex=selected?0:-1;
        $('gh-issue-comment-'+name+'-panel').hidden=!selected;
    }
    $('gh-issue-comment-tools').hidden=preview;
    if(preview&&ghIssueContext)loadIssueMarkdown(ghIssueContext,$('gh-issue-comment-input').value||'_Nothing to preview._',$('gh-issue-comment-preview-frame'),$('gh-issue-comment-preview-status'));
    else $('gh-issue-comment-preview-frame').dataset.request='';
}

/**
 * Chức năng: Hiển thị phần thảo luận của một issue (cột bên phải chỉ hiện cho chủ repo, tác giả mở issue, danh sách assignees có avatar, reset khung bình luận khi chuyển sang issue khác và tải lại dòng hoạt động).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `issue` (đối tượng chi tiết issue do backend trả về).
 *   - Đầu ra: Cập nhật giao diện phần thảo luận và kích hoạt `loadIssueActivity(true)`.
 * Gọi đến đâu: Gọi `issueDisplayDate()`, `issueUserAvatar()`, `hideMsg()`, `setIssueCommentTab()`, `syncIssueCommentControls()`, `loadIssueActivity()`.
 * Cách hoạt động:
 *   - Bước 1: Ẩn/hiện cột sidebar metadata tùy theo `issue.isOwner === true`, điền tên tác giả, ngày tạo, avatar và huy hiệu Owner.
 *   - Bước 2: Vẽ danh sách người được giao (assignees) kèm avatar hoặc chữ "No one".
 *   - Bước 3: Nếu vừa mở sang một số issue khác (`context.commentNumber !== issue.number`), đặt lại trạng thái đóng mặc định `'Done'`, xóa nội dung bình luận cũ và quay về tab Write.
 *   - Bước 4: Đồng bộ các nút điều khiển và gọi `loadIssueActivity(true)` để tải danh sách bình luận + sự kiện.
 */
function renderIssueDiscussion(issue) {
    const context=ghIssueContext;
    if(!context)return;
    $('gh-issue-detail-sidebar').hidden=issue.isOwner!==true;
    $('gh-issue-detail-columns').className='gh-issue-columns'+(issue.isOwner===true?'':' gh-issue-without-sidebar');
    $('gh-issue-detail-author').textContent=issue.author||'GitHub';
    $('gh-issue-detail-created').textContent='opened '+issueDisplayDate(issue.createdAt);
    $('gh-issue-author-avatar').replaceChildren(issueUserAvatar(issue.author));
    $('gh-issue-author-badge').hidden=issue.authorIsOwner!==true;
    $('gh-issue-detail-assignees').replaceChildren();
    for(const name of issue.assignees) {
        const row=document.createElement('span');row.className='gh-issue-assignee';
        row.append(issueUserAvatar(name),name);$('gh-issue-detail-assignees').appendChild(row);
    }
    if(!issue.assignees.length)$('gh-issue-detail-assignees').textContent='No one';
    if(!issue.labels.length)$('gh-issue-detail-labels').textContent='No labels';
    // Chỉ xóa trắng khung bình luận đang gõ dở khi chuyển sang một số issue khác.
    if(context.commentNumber!==issue.number) {
        context.closeStatus='Done';$('gh-issue-duplicate-number').value='';$('gh-issue-duplicate-wrap').hidden=true;
        context.commentNumber=issue.number;$('gh-issue-comment-input').value='';
        hideMsg($('gh-issue-comment-error'));hideMsg($('gh-issue-comment-result'));
        setIssueCommentTab(false);
    }
    syncIssueCommentControls();
    loadIssueActivity(true);
}

/**
 * Chức năng: Chuyển mã sự kiện trên dòng thời gian của GitHub (như `assigned`, `labeled`, `closed`, `renamed`, `cross-referenced`…) sang câu mô tả dễ đọc.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `item` (đối tượng 1 sự kiện từ `/api/github/issues/activity`).
 *   - Đầu ra: Chuỗi tiếng Anh ngắn mô tả hành động vừa diễn ra trên issue.
 * Gọi đến đâu: Chỉ dùng `switch` và xử lý chuỗi thuần.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra `item.event` qua từng nhánh `case` (phân biệt tự gán `self-assigned` với gán cho người khác); các sự kiện ít gặp sẽ thay `_`/`-` thành khoảng trắng.
 */
function issueEventDescription(item) {
    switch(item.event) {
        case 'assigned': return item.author===item.assignee?'self-assigned this':'assigned '+(item.assignee||'someone');
        case 'unassigned': return 'unassigned '+(item.assignee||'someone');
        case 'closed': return 'closed this issue';
        case 'reopened': return 'reopened this issue';
        case 'labeled': return 'added the label '+item.label;
        case 'unlabeled': return 'removed the label '+item.label;
        case 'renamed': return 'changed the title to '+item.title;
        case 'locked': return 'locked this conversation';
        case 'unlocked': return 'unlocked this conversation';
        case 'cross-referenced': return 'referenced this issue'+(item.sourceTitle?' in '+item.sourceTitle:'');
        default: return item.event.replace(/[_-]/g,' ');
    }
}

/**
 * Chức năng: Thêm một mục bình luận hoặc một dòng sự kiện (gán nhãn, đóng/mở, đổi tiêu đề…) vào danh sách dòng thời gian `#gh-issue-activity`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `item` (một mục hoạt động từ `/api/github/issues/activity`).
 *   - Đầu ra: Chèn thẻ `<li>` mới vào `#gh-issue-activity`, tải Markdown (nếu là bình luận) và ghi nhận tác giả vào tập `context.participants`.
 * Gọi đến đâu: Gọi `issueUserAvatar()`, `issueDisplayDate()`, `loadIssueMarkdown()`, `issueEventDescription()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu `item.event === 'commented'`, tạo khung bình luận gồm header (avatar, tác giả, thời gian) và `<iframe sandbox="allow-popups allow-popups-to-escape-sandbox">` rồi gọi `loadIssueMarkdown()` để render an toàn.
 *   - Bước 2: Nếu là sự kiện hệ thống, tạo dòng timeline có biểu tượng tròn tương ứng (`✓`, `⟳`, `♙`, `◇`, `•`), avatar tác giả, câu mô tả và mốc thời gian.
 */
function appendIssueActivity(item) {
    const context=ghIssueContext;
    const entry=document.createElement('li');
    if(item.event==='commented') {
        entry.className='gh-issue-activity-comment gh-issue-box';
        const header=document.createElement('header');header.className='gh-issue-conversation-header';
        const author=document.createElement('strong');author.textContent=item.author||'GitHub';
        const time=document.createElement('span');time.className='muted';time.textContent='commented '+issueDisplayDate(item.createdAt);
        header.append(issueUserAvatar(item.author),author,time);
        const status=document.createElement('p');status.className='muted gh-issue-preview-status';status.setAttribute('role','status');
        const frame=document.createElement('iframe');frame.className='gh-markdown-frame';frame.title='Bình luận của '+(item.author||'GitHub');
        // Cách ly nội dung bình luận trong iframe sandbox (chỉ cho phép mở liên kết ra tab mới).
        frame.setAttribute('sandbox','allow-popups allow-popups-to-escape-sandbox');
        entry.append(header,status,frame);
        loadIssueMarkdown(context,item.body||'_Empty comment._',frame,status);
        if(item.author)context.participants.add(item.author);
    } else {
        entry.className='gh-issue-activity-event';
        const icon=document.createElement('span');icon.className='gh-issue-event-icon '+(['closed','reopened'].includes(item.event)?item.event:'');
        icon.textContent={closed:'✓',reopened:'⟳',assigned:'♙',unassigned:'♙',labeled:'◇',unlabeled:'◇'}[item.event]||'•';
        const text=document.createElement('span');const author=document.createElement('strong');author.textContent=item.author||'GitHub';
        text.append(author,' '+issueEventDescription(item)+' ');
        const time=document.createElement('time');time.className='muted';time.textContent=issueDisplayDate(item.createdAt);
        text.append(time);
        entry.append(icon,issueUserAvatar(item.author),text);
    }
    $('gh-issue-activity').appendChild(entry);
}

/**
 * Chức năng: Tải lịch sử hoạt động (bình luận và sự kiện) của issue theo từng trang, cập nhật danh sách ảnh đại diện người tham gia (`participants`) và nút "Tải thêm".
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `reset` (boolean, mặc định `false`; `true` để xóa sạch và tải lại từ trang 1).
 *   - Đầu ra: Promise hoàn tất sau khi chèn các mục mới vào `#gh-issue-activity` và cập nhật `#gh-issue-detail-participants`.
 * Gọi đến đâu: Gọi API `GET /api/github/issues/activity` qua `api()`, gọi `issueUserAvatar()` và `appendIssueActivity()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu không ở trang chi tiết hoặc đang tải trang kế (`!reset && context.activityBusy`).
 *   - Bước 2: Nếu `reset = true`, tăng `context.activitySeq`, đặt `activityPage = 0`, khởi tạo `participants` với tác giả issue và xóa danh sách cũ.
 *   - Bước 3: Gọi `/api/github/issues/activity` cho trang kế tiếp; kiểm tra mọi chỉ số phiên (`context`, `pane`, `detailSeq`, `activitySeq`, `issue.number`) vẫn khớp.
 *   - Bước 4: Đưa từng mục vào giao diện qua `appendIssueActivity()`, bật/tắt nút "Tải thêm" theo `data.hasNext` và vẽ lại hàng avatar người tham gia.
 */
async function loadIssueActivity(reset=false) {
    const context=ghIssueContext;
    const issue=context?.issue;
    if(!issue||context.pane!=='detail'||(!reset&&context.activityBusy))return;
    if(reset) {
        context.activitySeq=(context.activitySeq||0)+1;context.activityPage=0;
        context.participants=new Set(issue.author?[issue.author]:[]);
        $('gh-issue-activity').replaceChildren();
        $('gh-issue-detail-participants').replaceChildren(...[...context.participants].map(issueUserAvatar));
    }
    const seq=context.activitySeq;
    const detailSeq=context.detailSeq;
    const page=context.activityPage+1;
    context.activityBusy=true;
    $('gh-issue-activity-status').textContent='Đang tải lịch sử…';
    $('gh-issue-activity-more').hidden=true;$('gh-issue-activity-retry').hidden=true;
    try {
        const data=await api('/api/github/issues/activity?'+new URLSearchParams({owner:context.owner,repo:context.repo,number:String(issue.number),page:String(page)}));
        if(context!==ghIssueContext||context.pane!=='detail'||detailSeq!==context.detailSeq||seq!==context.activitySeq||context.issue?.number!==issue.number)return;
        for(const item of data.items)appendIssueActivity(item);
        context.activityPage=page;
        $('gh-issue-activity-status').textContent='';
        $('gh-issue-activity-more').hidden=!data.hasNext;
        $('gh-issue-detail-participants').replaceChildren(...[...context.participants].map(issueUserAvatar));
    } catch(error) {
        if(context===ghIssueContext&&context.pane==='detail'&&detailSeq===context.detailSeq&&seq===context.activitySeq) {
            $('gh-issue-activity-status').textContent='Không tải được lịch sử: '+error.message;
            $('gh-issue-activity-retry').hidden=false;
        }
    } finally {if(seq===context.activitySeq)context.activityBusy=false;}
}

// Nút "New issue" ngay trên trang chi tiết issue: mở trình soạn thảo tạo issue mới.
$('gh-issue-detail-new').addEventListener('click',()=>{if(!ghIssueContext?.busy&&ghIssueContext?.options?.canCreate)openIssueEditor();});
// Nút "Thử lại" khi tải chi tiết issue bị lỗi: mở lại đúng số issue đó.
$('gh-issue-detail-retry').addEventListener('click',()=>{if(ghIssueContext?.detailNumber)openIssueDetail(ghIssueContext.detailNumber);});
// Các nút chỉnh sửa nhanh Assignees / Labels / Type trên cột phải: mở trình soạn thảo issue và bung sẵn đúng menu tương ứng.
for(const kind of ['assignees','labels','type'])$('gh-issue-detail-'+kind+'-edit').addEventListener('click',event=>{
    const context=ghIssueContext;
    if(context?.busy||context?.issue?.isOwner!==true||!context.issue.canEdit)return;
    event.stopPropagation();
    openIssueEditor(context.issue);
    $('gh-issue-'+{assignees:'assignees',labels:'labels',type:'types'}[kind]+'-menu').open=true;
    $('gh-issue-'+{assignees:'assignee',labels:'label',type:'type'}[kind]+'-search').focus();
});
// Nút "Tải thêm" và "Thử lại" của dòng lịch sử bình luận/sự kiện.
$('gh-issue-activity-more').addEventListener('click',()=>loadIssueActivity());
$('gh-issue-activity-retry').addEventListener('click',()=>loadIssueActivity());
// Khi gõ nội dung bình luận: đồng bộ ngay trạng thái bật/tắt nút gửi.
$('gh-issue-comment-input').addEventListener('input',syncIssueCommentControls);
// Hai tab Write và Preview của khung viết bình luận (hỗ trợ cả click và phím mũi tên trái/phải).
$('gh-issue-comment-write-tab').addEventListener('click',()=>setIssueCommentTab(false));
$('gh-issue-comment-preview-tab').addEventListener('click',()=>setIssueCommentTab(true));
for(const name of ['write','preview'])$('gh-issue-comment-'+name+'-tab').addEventListener('keydown',event=>{
    if(!['ArrowLeft','ArrowRight'].includes(event.key))return;
    event.preventDefault();const preview=name==='write';setIssueCommentTab(preview);$('gh-issue-comment-'+(preview?'preview':'write')+'-tab').focus();
});
// Thanh công cụ định dạng nhanh Markdown cho ô bình luận.
$('gh-issue-comment-tools').querySelectorAll('[data-issue-format]').forEach(button=>button.addEventListener('click',()=>formatIssueText($('gh-issue-comment-input'),button.dataset.issueFormat)));
// Phím tắt Ctrl+Enter / Cmd+Enter trong ô bình luận để gửi ngay.
$('gh-issue-comment-input').addEventListener('keydown',event=>{
    if((event.ctrlKey||event.metaKey)&&event.key==='Enter') {
        event.preventDefault();if(!$('gh-issue-comment-submit').disabled)$('gh-issue-comment-form').requestSubmit();
    }
});

/**
 * Chức năng: Gửi bình luận mới lên GitHub cho issue đang xem, tăng bộ đếm bình luận và tải lại dòng hoạt động.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-issue-comment-form`; gọi API tạo bình luận và cập nhật giao diện.
 * Gọi đến đâu: Gọi API `POST /api/github/issues/comment` qua `api()`, gọi `syncIssueCommentControls()`, `setIssueCommentTab()`, `loadIssueActivity(true)`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn submit mặc định; kiểm tra không bận, đang ở trang chi tiết, có quyền bình luận và nội dung không rỗng.
 *   - Bước 2: Khóa tạm toàn bộ nút (kể cả Sửa và Đóng/Mở issue), gửi `{ owner, repo, number, body }` lên `/api/github/issues/comment`.
 *   - Bước 3: Khi thành công, xóa ô nhập, quay về tab Write, tăng `issue.comments`, báo "Đã gửi bình luận." và tải lại dòng hoạt động.
 *   - Bước 4: Nếu lỗi thì hiện thông báo lỗi; khối `finally` mở khóa lại toàn bộ nút.
 */
$('gh-issue-comment-form').addEventListener('submit',async event=>{
    event.preventDefault();
    const context=ghIssueContext;
    const issue=context?.issue;
    if(context?.busy||context?.pane!=='detail'||!issue?.canComment)return;
    const body=$('gh-issue-comment-input').value;
    if(!body.trim())return;
    const seq=context.detailSeq;
    context.busy=true;syncIssueCommentControls();
    $('gh-issue-edit').disabled=true;$('gh-issue-state-toggle').disabled=true;
    hideMsg($('gh-issue-comment-error'));hideMsg($('gh-issue-comment-result'));
    try {
        await api('/api/github/issues/comment',{owner:context.owner,repo:context.repo,number:issue.number,body});
        if(context!==ghIssueContext||context.pane!=='detail'||seq!==context.detailSeq||context.issue?.number!==issue.number)return;
        $('gh-issue-comment-input').value='';setIssueCommentTab(false);
        issue.comments++;$('gh-issue-detail-meta').textContent=issue.author+' · '+issue.comments+' bình luận';
        showMsg($('gh-issue-comment-result'),'Đã gửi bình luận.');
        await loadIssueActivity(true);
    } catch(error) {
        if(context===ghIssueContext&&context.pane==='detail'&&seq===context.detailSeq&&context.issue?.number===issue.number)showMsg($('gh-issue-comment-error'),error.message,true);
    } finally {
        context.busy=false;
        if(context===ghIssueContext) {
            syncIssueCommentControls();
            $('gh-issue-edit').disabled=!context.issue?.canEdit;$('gh-issue-state-toggle').disabled=!context.issue?.canEdit;
        }
    }
});

/**
 * Chức năng: Vẽ menu thả xuống bên cạnh nút "Close issue / Reopen issue" cho phép chủ repo chọn trạng thái mở chi tiết (Draft, Backlog, Todo, In progress, In review) hoặc lý do đóng (Done, Not planned, Duplicate).
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật nhãn nút `#gh-issue-state-toggle` và dựng hai nhóm nút trong `#gh-issue-close-open-choices`, `#gh-issue-close-closed-choices`.
 * Gọi đến đâu: Gọi `updateCurrentIssueState()` (từ `issues/issue-view.js`), `hideMsg()` và tự gọi đệ quy `renderIssueCloseMenu()`.
 * Cách hoạt động:
 *   - Bước 1: Chỉ hiện menu khi người dùng là chủ repo (`issue.isOwner === true`); đóng menu nếu đang bận hoặc không có quyền chỉnh sửa.
 *   - Bước 2: Cập nhật nhãn nút chính theo trạng thái hiện tại và lý do đóng đang chọn (`Close issue`, `Close as not planned` hoặc `Reopen issue`).
 *   - Bước 3: Dựng 2 nhóm lựa chọn `open` và `closed`: nếu bấm `'Duplicate'` thì mở ô nhập số issue gốc; nếu đổi sang trạng thái `open` hoặc issue đang đóng thì gọi `updateCurrentIssueState()` ngay; nếu chọn lý do đóng khác khi issue đang mở thì lưu vào `context.closeStatus` để nút chính thực hiện.
 */
function renderIssueCloseMenu() {
    const context=ghIssueContext;
    const issue=context?.issue;
    const menu=$('gh-issue-close-menu');
    menu.hidden=issue?.isOwner!==true;
    $('gh-issue-close-trigger').setAttribute('aria-disabled',String(context?.busy||!issue?.canEdit));
    if(context?.busy||!issue?.canEdit||menu.hidden)menu.open=false;
    if(!issue)return;
    $('gh-issue-state-toggle').textContent=issue.state==='closed'?'Reopen issue':context.closeStatus==='Not planned'?'Close as not planned':'Close issue';
    $('gh-issue-close-help').textContent=context.options?.statusesSupported?'':'Repository chưa hỗ trợ trạng thái mở chi tiết.';
    const icons={'Draft':'◌','Backlog':'⊙','Todo':'◔','In progress':'◑','In review':'◉','Done':'✓','Not planned':'⊘','Duplicate':'⊘'};
    for(const [group,names] of [['open',['Draft','Backlog','Todo','In progress','In review']],['closed',['Done','Not planned','Duplicate']]]) {
        const list=$('gh-issue-close-'+group+'-choices');list.replaceChildren();
        for(const status of names) {
            const button=document.createElement('button');button.type='button';button.dataset.status=status;
            const current=issue.planningStatus||(issue.state==='closed'?(issue.stateReason==='not_planned'?'Not planned':issue.stateReason==='duplicate'?'Duplicate':'Done'):'Backlog');
            button.disabled=context.busy||!issue.canEdit||issue.isOwner!==true||(group==='open'&&(!context.options?.statusesSupported||!context.options.statuses.includes(status)||current===status));
            const selected=group==='closed'&&(issue.state==='closed'?current===status:(context.closeStatus||'Done')===status);
            button.setAttribute('aria-pressed',String(selected));
            const check=document.createElement('span');check.textContent=selected?'✓':'';
            const icon=document.createElement('span');icon.className='gh-issue-close-icon '+(group==='open'&&status!=='Draft'?'open':status==='Done'?'closed':'muted');icon.textContent=icons[status];
            button.append(check,icon,status);
            button.addEventListener('click',()=>{
                if(button.disabled)return;
                if(status==='Duplicate') {
                    $('gh-issue-duplicate-wrap').hidden=false;hideMsg($('gh-issue-duplicate-error'));$('gh-issue-duplicate-number').focus();return;
                }
                menu.open=false;$('gh-issue-duplicate-wrap').hidden=true;
                if(group==='open'||issue.state==='closed')return updateCurrentIssueState(context.options?.statusesSupported?{status}:{state:'closed',state_reason:status==='Not planned'?'not_planned':'completed'});
                context.closeStatus=status;renderIssueCloseMenu();$('gh-issue-state-toggle').focus();
            });
            list.appendChild(button);
        }
    }
}

// Chặn mở menu trạng thái đóng/mở khi đang bận hoặc không đủ quyền.
$('gh-issue-close-menu').addEventListener('toggle',()=>{
    if(ghIssueContext?.busy||!ghIssueContext?.issue?.canEdit||ghIssueContext?.issue?.isOwner!==true)$('gh-issue-close-menu').open=false;
});
// Nhấn Escape đóng menu đóng/mở và đưa focus về nút mũi tên.
$('gh-issue-close-menu').addEventListener('keydown',event=>{
    if(event.key==='Escape'){$('gh-issue-close-menu').open=false;$('gh-issue-close-trigger').focus();}
});
// Bấm chuột ra ngoài sẽ đóng menu trạng thái đóng/mở.
document.addEventListener('click',event=>{const menu=$('gh-issue-close-menu');if(menu.open&&!menu.contains(event.target))menu.open=false;});

/**
 * Chức năng: Xác thực số issue gốc mà người dùng nhập và đóng issue hiện tại với lý do "Duplicate".
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-issue-duplicate-confirm`; gọi `updateCurrentIssueState()` kèm `duplicateNumber`.
 * Gọi đến đâu: Gọi `showMsg()` và `updateCurrentIssueState()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra quyền sửa và không đang bận.
 *   - Bước 2: Kiểm tra giá trị nhập phải là số nguyên dương (`^[0-9]+$`, `>= 1`) và khác chính số của issue đang xem.
 *   - Bước 3: Đóng menu và gửi cập nhật trạng thái `Duplicate` kèm `duplicateNumber`.
 */
$('gh-issue-duplicate-confirm').addEventListener('click',()=>{
    const context=ghIssueContext;
    if(context?.busy||context?.issue?.isOwner!==true||!context.issue.canEdit)return;
    const value=$('gh-issue-duplicate-number').value;
    const number=Number(value);
    if(!/^[0-9]+$/.test(value)||!Number.isSafeInteger(number)||number<1||number===context.issue.number) {
        showMsg($('gh-issue-duplicate-error'),'Nhập số issue gốc hợp lệ, khác issue hiện tại.',true);return;
    }
    $('gh-issue-close-menu').open=false;
    return updateCurrentIssueState({...(context.options?.statusesSupported?{status:'Duplicate'}:{state:'closed',state_reason:'duplicate'}),duplicateNumber:number});
});
