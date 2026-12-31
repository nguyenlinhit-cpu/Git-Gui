/**
 * Làm gì: Hiển thị trao đổi, bình luận và thao tác đóng hoặc mở lại công việc GitHub.
 * Dùng đến:
 * - frontend/public/github/issues/issue-editor.js: chuẩn bị biểu mẫu tạo hoặc sửa công việc, gồm nội dung, nhãn và người được giao.
 * - frontend/public/github/issues/issue-view.js: quản lý danh sách công việc GitHub và chuyển giữa màn hình danh sách, chỉnh sửa và chi tiết.
 * - frontend/public/github/issues/markdown.js: dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/DiscussionController.php: nhận yêu cầu xem trao đổi, đăng bình luận và xem trước bài viết trên GitHub.
 */
'use strict';



/**
 * Làm gì: Định dạng chuỗi thời gian ISO sang ngày giờ dễ đọc theo chuẩn tiếng Việt.
 */
function issueDisplayDate(value) {
    const date=new Date(value);
    return Number.isNaN(date.getTime())?'':date.toLocaleString('vi-VN');
}

/**
 * Làm gì: Tạo phần tử ảnh đại diện nhỏ hình tròn cho tài khoản GitHub theo login (hiển thị chữ cái đầu làm nền dự phòng nếu ảnh không tải được).
 * Cách làm:
 * 1. Tạo <span> đặt title = login và chữ cái đầu viết hoa.
 * 2. Chỉ gắn ảnh <img> nếu login khớp đúng định dạng username GitHub hợp lệ (^[a-z0-9-]+(?:\[bot\])?$); nếu lỗi ảnh thì ẩn <img>.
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
 * Làm gì: Cập nhật khả năng bình luận và đổi trạng thái công việc.
 * Cách làm:
 * 1. Kiểm tra công việc đang xem, quyền và trạng thái đang gửi.
 * 2. Điều chỉnh ô nhập, nút gửi và các nút thay đổi tương ứng.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Chuyển phần bình luận giữa soạn thảo và xem trước.
 * Cách làm:
 * 1. Ghi nhận mục đang chọn và hiện đúng vùng nội dung.
 * 2. Nếu chọn xem trước thì gửi nội dung để tạo bản xem trước.
 * Dùng đến:
 * - frontend/public/github/issues/markdown.js: dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Hiển thị các bình luận và sự kiện của công việc.
 * Cách làm:
 * 1. Dọn nội dung cũ và dựng từng mục hoạt động theo dữ liệu.
 * 2. Hiện thông tin người gửi, nội dung và trạng thái tải thêm.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Chuyển mã sự kiện trên dòng thời gian của GitHub (như assigned, labeled, closed, renamed, cross-referenced…) sang câu mô tả dễ đọc.
 * Cách làm:
 * 1. Kiểm tra item.event qua từng nhánh case (phân biệt tự gán self-assigned với gán cho người khác); các sự kiện ít gặp sẽ thay _/- thành khoảng trắng.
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
 * Làm gì: Thêm một mục bình luận hoặc một dòng sự kiện (gán nhãn, đóng/mở, đổi tiêu đề…) vào danh sách dòng thời gian #gh-issue-activity.
 * Cách làm:
 * 1. Nếu item.event === 'commented', tạo khung bình luận gồm header (avatar, tác giả, thời gian) và <iframe sandbox="allow-popups allow-popups-to-escape-sandbox"> rồi gọi để render an toàn.
 * 2. Nếu là sự kiện hệ thống, tạo dòng timeline có biểu tượng tròn tương ứng (✓, ⟳, ♙, ◇, •), avatar tác giả, câu mô tả và mốc thời gian.
 * Dùng đến:
 * - frontend/public/github/issues/markdown.js: dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
 * Làm gì: Tải các trao đổi và sự kiện của công việc đang xem.
 * Cách làm:
 * 1. Ghi nhận lần tải và yêu cầu trang hoạt động cần đọc.
 * 2. Bỏ phản hồi cũ rồi bổ sung danh sách hoặc hiện lỗi và lựa chọn thử lại.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/DiscussionController.php: nhận yêu cầu xem trao đổi, đăng bình luận và xem trước bài viết trên GitHub.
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
 * Làm gì: Hiển thị các cách đóng hoặc mở lại công việc.
 * Cách làm:
 * 1. Đọc trạng thái và quyền của công việc hiện tại.
 * 2. Dựng các lựa chọn phù hợp và đánh dấu lựa chọn hiện có.
 * Dùng đến:
 * - frontend/public/github/issues/issue-view.js: quản lý danh sách công việc GitHub và chuyển giữa màn hình danh sách, chỉnh sửa và chi tiết.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
