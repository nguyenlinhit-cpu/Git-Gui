/**
 * Làm gì: Hiển thị người cộng tác, lời mời và các thao tác quản lý quyền trong kho GitHub.
 * Dùng đến:
 * - frontend/public/github/branches/branch-picker.js: cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Collaborators/CollaboratorsController.php: nhận yêu cầu xem và thay đổi người được cộng tác trong kho GitHub.
 */
'use strict';



// Ngữ cảnh màn hình cộng tác viên đang mở ({ owner, repo, branch, members, invitations, canManage, loading, busy, pending, seq }).
let ghCollaboratorContext=null;

/**
 * Làm gì: Đóng menu thả xuống "Quản lý" (chứa mục Collaborators) ở cột thao tác bên trái.
 */
function closeGitHubManageMenu() {
    $('github-manage-menu').hidden=true;$('github-manage-btn').setAttribute('aria-expanded','false');
}

/**
 * Làm gì: Dọn sạch trạng thái và ẩn toàn bộ màn hình quản lý Collaborators cùng hộp thoại xác nhận (nếu đang mở).
 */
function resetGitHubCollaborators() {
    ghCollaboratorContext=null;closeGitHubManageMenu();$('gh-collaborators-panel').hidden=true;
    if($('gh-collaborators-confirm').open)$('gh-collaborators-confirm').close();
}

/**
 * Làm gì: Tạo ảnh đại diện hoặc chữ thay thế cho một người cộng tác.
 * Cách làm:
 * 1. Nếu có ảnh phù hợp thì dựng ảnh và tên mô tả.
 * 2. Nếu không có ảnh thì hiển thị chữ đại diện từ tên tài khoản.
 */
function collaboratorAvatar(item) {
    const avatar=document.createElement('span');avatar.className='gh-collaborator-avatar';avatar.textContent=(item.login||'?').slice(0,1).toUpperCase();
    // Chỉ cho phép tải ảnh đại diện từ đúng tên miền chính thức của GitHub.
    if(/^https:\/\/(?:avatars\.githubusercontent\.com|github\.com)\//i.test(item.avatarUrl||'')) {
        const image=document.createElement('img');image.src=item.avatarUrl;image.alt='';image.loading='lazy';image.referrerPolicy='no-referrer';image.addEventListener('error',()=>image.remove());avatar.appendChild(image);
    }
    return avatar;
}

/**
 * Làm gì: Vẽ cả hai danh sách "Thành viên hiện tại" (members) và "Lời mời đang chờ" (invitations), áp dụng bộ lọc tìm kiếm theo tên hoặc vai trò.
 * Cách làm:
 * 1. Lấy từ khóa lọc đã thống nhất cách viết không dấu và cập nhật bộ đếm số thành viên / lời mời.
 * 2. Duyệt lần lượt hai nhóm members và invitations; lọc những mục khớp từ khóa ở tên đăng nhập hoặc vai trò.
 * 3. Với mỗi mục, tạo dòng gồm ảnh đại diện, tên (@login hoặc số lời mời), vai trò và nút "Gỡ quyền" / "Hủy lời mời" (tự khóa nếu không đủ quyền hoặc không thể gỡ chủ kho).
 * 4. Ẩn hoặc hiện dòng thông báo rỗng tương ứng cho từng danh sách.
 * Dùng đến:
 * - frontend/public/github/branches/branch-picker.js: cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubCollaboratorRows() {
    const context=ghCollaboratorContext;if(!context)return;
    const query=branchSearchText($('gh-collaborators-filter').value.trim());
    $('gh-collaborators-count').textContent='('+context.members.length+')';$('gh-collaborators-invitations-count').textContent='('+context.invitations.length+')';
    for(const [kind,items] of [['members',context.members],['invitations',context.invitations]]) {
        const list=$('gh-collaborators-'+kind);list.replaceChildren();
        for(const item of items) {
            if(!branchSearchText((item.login||'invitation '+item.id)+' '+item.role).includes(query))continue;
            const row=document.createElement('li');row.className='gh-collaborator-row';
            const identity=document.createElement('div');identity.className='gh-collaborator-identity';
            const name=document.createElement('strong');name.textContent=item.login?'@'+item.login:'Lời mời #'+item.id+' chưa gắn tài khoản';
            const role=document.createElement('p');role.className=kind==='invitations'?'gh-collaborator-pending':'muted';role.textContent=item.role+(kind==='invitations'?' · Chờ chấp nhận':'');identity.append(name,role);
            const remove=document.createElement('button');remove.type='button';remove.className='btn btn-danger';remove.textContent=kind==='invitations'?'Hủy lời mời':'Gỡ quyền';
            remove.disabled=context.busy||context.loading||!context.canManage||(kind==='members'&&!item.canRemove);
            if(kind==='members'&&!item.canRemove)remove.title='Không thể gỡ chủ repo hoặc tài khoản đang quản trị.';
            remove.addEventListener('click',()=>openGitHubCollaboratorConfirmation(kind,item));row.append(collaboratorAvatar(item),identity,remove);list.appendChild(row);
        }
        $(kind==='members'?'gh-collaborators-empty':'gh-collaborators-invitations-empty').hidden=Boolean(list.children.length);
    }
}

/**
 * Làm gì: Đồng bộ trạng thái bật/tắt của ô nhập username, nút thêm, nút làm mới, nút quay lại và các nút trong modal xác nhận theo cờ busy, loading, thông tin cần.
 * Cách làm:
 * 1. Tính cờ blocked (đang bận, đang tải hoặc không có quyền quản lý).
 * 2. Gán disabled phù hợp cho từng ô nhập và nút bấm rồi.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function syncGitHubCollaboratorControls() {
    const context=ghCollaboratorContext;if(!context)return;
    const blocked=context.busy||context.loading||!context.canManage;
    $('gh-collaborators-username').disabled=blocked;$('gh-collaborators-add').disabled=blocked;
    $('gh-collaborators-refresh').disabled=context.busy||context.loading;$('gh-collaborators-back').disabled=context.busy;
    $('gh-collaborators-confirm-submit').disabled=context.busy||context.loading||!context.canManage;$('gh-collaborators-confirm-cancel').disabled=context.busy;
    renderGitHubCollaboratorRows();
}

/**
 * Làm gì: Tải người cộng tác và các lời mời đang chờ của kho.
 * Cách làm:
 * 1. Ghi nhận lần tải và hiện trạng thái đang chờ.
 * 2. Bỏ phản hồi cũ rồi dựng danh sách, quyền thao tác hoặc lỗi nhận được.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Collaborators/CollaboratorsController.php: nhận yêu cầu xem và thay đổi người được cộng tác trong kho GitHub.
 */
async function loadGitHubCollaborators() {
    const context=ghCollaboratorContext;if(!context||context.loading)return;
    context.loading=true;context.canManage=false;const seq=++context.seq;
    $('gh-collaborators-status').textContent='Đang tải quyền và danh sách Collaborators…';hideMsg($('gh-collaborators-error'));syncGitHubCollaboratorControls();
    try {
        const data=await api('/api/github/collaborators?'+new URLSearchParams({owner:context.owner,repo:context.repo}));
        if(context!==ghCollaboratorContext||seq!==context.seq)return;
        context.members=data.members;context.invitations=data.invitations;context.canManage=data.canManage;
        $('gh-collaborators-status').textContent=data.archived?'Repository archived: chỉ xem danh sách, không thể thay đổi quyền.':data.canManage?'':'Phiên đăng nhập không có quyền quản lý Collaborators.';
    } catch(error) {
        if(context===ghCollaboratorContext&&seq===context.seq){$('gh-collaborators-status').textContent='Chưa tải được quyền quản lý. Hãy tải lại danh sách.';showMsg($('gh-collaborators-error'),error.message,true);}
    } finally {context.loading=false;if(context===ghCollaboratorContext&&seq===context.seq)syncGitHubCollaboratorControls();}
}

/**
 * Làm gì: Mở hộp xác nhận trước khi xóa người cộng tác hoặc hủy lời mời.
 * Cách làm:
 * 1. Ghi nhớ mục và thao tác cần xác nhận.
 * 2. Điền nội dung cảnh báo rồi mở hộp thoại.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function openGitHubCollaboratorConfirmation(kind,item) {
    const context=ghCollaboratorContext;if(!context||context.busy||context.loading||!context.canManage||$('gh-collaborators-confirm').open||(kind==='members'&&!item.canRemove))return;
    context.pending={kind,item};const name=item.login?'@'+item.login:'lời mời #'+item.id;
    $('gh-collaborators-confirm-title').textContent=kind==='members'?'Gỡ collaborator':'Hủy lời mời';
    $('gh-collaborators-confirm-message').textContent=kind==='members'?'Gỡ quyền truy cập trực tiếp của '+name+' khỏi '+context.owner+'/'+context.repo+'? Quyền qua team/tổ chức có thể vẫn còn.':'Hủy lời mời của '+name+' tới '+context.owner+'/'+context.repo+'?';
    $('gh-collaborators-confirm-submit').textContent=kind==='members'?'Gỡ quyền':'Hủy lời mời';hideMsg($('gh-collaborators-confirm-error'));$('gh-collaborators-confirm').showModal();
}

/**
 * Chức năng: Bật/tắt menu thả xuống "Quản lý" cho chủ sở hữu repository.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-manage-btn`; ẩn/hiện `#github-manage-menu` và chuyển focus vào nút Collaborators khi mở.
 * Gọi đến đâu: Kiểm tra `ghAuthenticated`, `ghActiveRepo`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu chưa đăng nhập, chưa mở repo hoặc không phải chủ sở hữu.
 *   - Bước 2: Đảo trạng thái ẩn/hiện menu, cập nhật `aria-expanded` và đặt focus vào mục đầu tiên nếu vừa mở.
 */
$('github-manage-btn').addEventListener('click',()=>{
    if(!ghAuthenticated||!ghActiveRepo||ghActiveRepo.isOwner===false)return;
    const open=$('github-manage-menu').hidden;$('github-manage-menu').hidden=!open;$('github-manage-btn').setAttribute('aria-expanded',String(open));if(open)$('github-collaborators-btn').focus();
});
// Nhấn Escape trong khu vực menu Quản lý sẽ đóng menu và đưa con trỏ về nút Quản lý.
$('github-manage-wrap').addEventListener('keydown',event=>{if(event.key==='Escape'){closeGitHubManageMenu();$('github-manage-btn').focus();}});
// Bấm ra ngoài vùng menu Quản lý sẽ tự động đóng menu.
document.addEventListener('click',event=>{if(!$('github-manage-wrap').contains(event.target))closeGitHubManageMenu();});

/**
 * Chức năng: Mở màn hình quản lý Collaborators cho repository đang xem và tải ngay danh sách thành viên/lời mời.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-collaborators-btn`; trả về Promise từ `loadGitHubCollaborators()`.
 * Gọi đến đâu: Gọi `resetGitHubCollaborators()`, các hàm reset của module khác (`resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`, `resetGitHubPush`) và `loadGitHubCollaborators()`.
 * Cách hoạt động:
 *   - Bước 1: Chỉ cho phép khi đã đăng nhập, đang mở repo và là chủ repo.
 *   - Bước 2: Reset và ẩn tất cả các màn hình con khác để chỉ hiện `#gh-collaborators-panel`.
 *   - Bước 3: Khởi tạo `ghCollaboratorContext` mới, xóa trắng ô tìm kiếm/nhập username và gọi `loadGitHubCollaborators()`.
 */
$('github-collaborators-btn').addEventListener('click',()=>{
    if(!ghAuthenticated||!ghActiveRepo||ghActiveRepo.isOwner===false)return;
    resetGitHubCollaborators();
    for(const reset of [typeof resetGitHubHistory==='function'?resetGitHubHistory:null,typeof resetGitHubIssues==='function'?resetGitHubIssues:null,typeof resetGitHubBranches==='function'?resetGitHubBranches:null,typeof resetGitHubPush==='function'?resetGitHubPush:null])if(reset)reset();
    for(const id of ['gh-repo-detail','gh-push-panel','gh-create-panel','gh-repos-panel'])$(id).hidden=true;
    $('gh-collaborators-panel').hidden=false;
    ghCollaboratorContext={owner:ghActiveRepo.owner,repo:ghActiveRepo.repo,branch:ghActiveRepo.branch,members:[],invitations:[],canManage:false,loading:false,busy:false,pending:null,seq:0};
    $('gh-collaborators-repo').textContent=ghActiveRepo.owner+'/'+ghActiveRepo.repo;$('gh-collaborators-filter').value='';$('gh-collaborators-username').value='';hideMsg($('gh-collaborators-result'));
    return loadGitHubCollaborators();
});
// Gõ vào ô lọc: vẽ lại danh sách cộng tác viên và lời mời ngay lập tức.
$('gh-collaborators-filter').addEventListener('input',renderGitHubCollaboratorRows);
// Bấm "Làm mới": tải lại danh sách cộng tác viên từ GitHub.
$('gh-collaborators-refresh').addEventListener('click',loadGitHubCollaborators);
// Bấm "Quay lại": mở lại màn hình chi tiết repository ở đúng nhánh đang xem (chỉ khi không đang xử lý thao tác).
$('gh-collaborators-back').addEventListener('click',()=>{const context=ghCollaboratorContext;if(context&&!context.busy)openGitHubRepo(context.owner,context.repo,context.branch);});

/**
 * Chức năng: Gửi yêu cầu mời hoặc thêm một tài khoản GitHub làm cộng tác viên của repository.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-collaborators-add-form`; gửi API thêm người dùng và tải lại danh sách.
 * Gọi đến đâu: Gọi API `POST /api/github/collaborators/add` qua `api()`, gọi `syncGitHubCollaboratorControls()`, `loadGitHubCollaborators()`, `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn submit mặc định; kiểm tra ngữ cảnh hợp lệ, đủ quyền và ô username không rỗng.
 *   - Bước 2: Bật cờ `busy`, khóa nút và gọi `/api/github/collaborators/add`.
 *   - Bước 3: Nếu thành công, xóa ô nhập, hiện thông báo (phân biệt trạng thái đã gửi lời mời `pending` hay đã thêm trực tiếp) và tải lại danh sách.
 *   - Bước 4: Nếu lỗi thì hiện thông báo lỗi; khối `finally` tắt `busy` và đồng bộ lại giao diện.
 */
$('gh-collaborators-add-form').addEventListener('submit',async event=>{
    event.preventDefault();const context=ghCollaboratorContext;if(!context||context.busy||context.loading||!context.canManage)return;
    const username=$('gh-collaborators-username').value.trim();if(!username)return;
    context.busy=true;syncGitHubCollaboratorControls();hideMsg($('gh-collaborators-error'));hideMsg($('gh-collaborators-result'));
    try {
        const {collaborator}=await api('/api/github/collaborators/add',{owner:context.owner,repo:context.repo,username});
        if(context!==ghCollaboratorContext)return;
        $('gh-collaborators-username').value='';showMsg($('gh-collaborators-result'),collaborator.state==='pending'?'Đã gửi lời mời tới @'+collaborator.login+'. Đang chờ chấp nhận.':'Đã thêm @'+collaborator.login+' vào Collaborators.');
        await loadGitHubCollaborators();
    } catch(error) {if(context===ghCollaboratorContext)showMsg($('gh-collaborators-error'),error.message,true);}
    finally {context.busy=false;if(context===ghCollaboratorContext)syncGitHubCollaboratorControls();}
});

// Nút Hủy và các sự kiện đóng modal xác nhận: không cho đóng khi đang gọi API, còn bình thường thì xóa mục chờ `pending`.
$('gh-collaborators-confirm-cancel').addEventListener('click',()=>{if(ghCollaboratorContext&&!ghCollaboratorContext.busy){ghCollaboratorContext.pending=null;$('gh-collaborators-confirm').close();}});
$('gh-collaborators-confirm').addEventListener('cancel',event=>{if(ghCollaboratorContext?.busy)event.preventDefault();else if(ghCollaboratorContext)ghCollaboratorContext.pending=null;});
$('gh-collaborators-confirm').addEventListener('close',()=>{if(!$('gh-collaborators-confirm').open&&ghCollaboratorContext&&!ghCollaboratorContext.busy)ghCollaboratorContext.pending=null;});

/**
 * Chức năng: Thực hiện gỡ quyền cộng tác viên hoặc hủy lời mời sau khi người dùng bấm xác nhận trong modal.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-collaborators-confirm-form`; gọi API xóa/hủy tương ứng, đóng modal và tải lại danh sách.
 * Gọi đến đâu: Gọi API `POST /api/github/collaborators/remove` hoặc `POST /api/github/collaborators/invitations/cancel` qua `api()`, gọi `syncGitHubCollaboratorControls()`, `loadGitHubCollaborators()`, `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra có mục chờ `pending`, không bận/tải và có quyền quản lý.
 *   - Bước 2: Bật `busy = true`, gọi đúng endpoint (`invitations/cancel` kèm `id` hoặc `remove` kèm `username`).
 *   - Bước 3: Khi thành công, xóa `pending`, đóng modal, hiện thông báo kết quả và gọi `loadGitHubCollaborators()`.
 *   - Bước 4: Nếu lỗi thì hiện thông báo ngay trong modal; khối `finally` mở khóa lại giao diện.
 */
$('gh-collaborators-confirm-form').addEventListener('submit',async event=>{
    event.preventDefault();const context=ghCollaboratorContext;const pending=context?.pending;
    if(!pending||context.busy||context.loading||!context.canManage)return;
    context.busy=true;syncGitHubCollaboratorControls();hideMsg($('gh-collaborators-confirm-error'));hideMsg($('gh-collaborators-result'));
    try {
        const invitation=pending.kind==='invitations';
        await api('/api/github/collaborators/'+(invitation?'invitations/cancel':'remove'),{owner:context.owner,repo:context.repo,...(invitation?{id:pending.item.id}:{username:pending.item.login})});
        if(context!==ghCollaboratorContext)return;
        context.pending=null;$('gh-collaborators-confirm').close();showMsg($('gh-collaborators-result'),invitation?'Đã hủy lời mời.':'Đã gỡ quyền cộng tác trực tiếp của @'+pending.item.login+'.');
        await loadGitHubCollaborators();
    } catch(error){if(context===ghCollaboratorContext)showMsg($('gh-collaborators-confirm-error'),error.message,true);}
    finally {context.busy=false;if(context===ghCollaboratorContext)syncGitHubCollaboratorControls();}
});
