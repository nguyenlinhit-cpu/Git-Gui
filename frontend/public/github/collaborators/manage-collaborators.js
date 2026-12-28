'use strict';

let ghCollaboratorContext=null;

function closeGitHubManageMenu() {
    $('github-manage-menu').hidden=true;$('github-manage-btn').setAttribute('aria-expanded','false');
}
function resetGitHubCollaborators() {
    ghCollaboratorContext=null;closeGitHubManageMenu();$('gh-collaborators-panel').hidden=true;
    if($('gh-collaborators-confirm').open)$('gh-collaborators-confirm').close();
}
function collaboratorAvatar(item) {
    const avatar=document.createElement('span');avatar.className='gh-collaborator-avatar';avatar.textContent=(item.login||'?').slice(0,1).toUpperCase();
    if(/^https:\/\/(?:avatars\.githubusercontent\.com|github\.com)\//i.test(item.avatarUrl||'')) {
        const image=document.createElement('img');image.src=item.avatarUrl;image.alt='';image.loading='lazy';image.referrerPolicy='no-referrer';image.addEventListener('error',()=>image.remove());avatar.appendChild(image);
    }
    return avatar;
}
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
function syncGitHubCollaboratorControls() {
    const context=ghCollaboratorContext;if(!context)return;
    const blocked=context.busy||context.loading||!context.canManage;
    $('gh-collaborators-username').disabled=blocked;$('gh-collaborators-add').disabled=blocked;
    $('gh-collaborators-refresh').disabled=context.busy||context.loading;$('gh-collaborators-back').disabled=context.busy;
    $('gh-collaborators-confirm-submit').disabled=context.busy||context.loading||!context.canManage;$('gh-collaborators-confirm-cancel').disabled=context.busy;
    renderGitHubCollaboratorRows();
}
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
function openGitHubCollaboratorConfirmation(kind,item) {
    const context=ghCollaboratorContext;if(!context||context.busy||context.loading||!context.canManage||$('gh-collaborators-confirm').open||(kind==='members'&&!item.canRemove))return;
    context.pending={kind,item};const name=item.login?'@'+item.login:'lời mời #'+item.id;
    $('gh-collaborators-confirm-title').textContent=kind==='members'?'Gỡ collaborator':'Hủy lời mời';
    $('gh-collaborators-confirm-message').textContent=kind==='members'?'Gỡ quyền truy cập trực tiếp của '+name+' khỏi '+context.owner+'/'+context.repo+'? Quyền qua team/tổ chức có thể vẫn còn.':'Hủy lời mời của '+name+' tới '+context.owner+'/'+context.repo+'?';
    $('gh-collaborators-confirm-submit').textContent=kind==='members'?'Gỡ quyền':'Hủy lời mời';hideMsg($('gh-collaborators-confirm-error'));$('gh-collaborators-confirm').showModal();
}

$('github-manage-btn').addEventListener('click',()=>{
    if(!ghAuthenticated||!ghActiveRepo||ghActiveRepo.isOwner===false)return;
    const open=$('github-manage-menu').hidden;$('github-manage-menu').hidden=!open;$('github-manage-btn').setAttribute('aria-expanded',String(open));if(open)$('github-collaborators-btn').focus();
});
$('github-manage-wrap').addEventListener('keydown',event=>{if(event.key==='Escape'){closeGitHubManageMenu();$('github-manage-btn').focus();}});
document.addEventListener('click',event=>{if(!$('github-manage-wrap').contains(event.target))closeGitHubManageMenu();});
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
$('gh-collaborators-filter').addEventListener('input',renderGitHubCollaboratorRows);
$('gh-collaborators-refresh').addEventListener('click',loadGitHubCollaborators);
$('gh-collaborators-back').addEventListener('click',()=>{const context=ghCollaboratorContext;if(context&&!context.busy)openGitHubRepo(context.owner,context.repo,context.branch);});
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
$('gh-collaborators-confirm-cancel').addEventListener('click',()=>{if(ghCollaboratorContext&&!ghCollaboratorContext.busy){ghCollaboratorContext.pending=null;$('gh-collaborators-confirm').close();}});
$('gh-collaborators-confirm').addEventListener('cancel',event=>{if(ghCollaboratorContext?.busy)event.preventDefault();else if(ghCollaboratorContext)ghCollaboratorContext.pending=null;});
$('gh-collaborators-confirm').addEventListener('close',()=>{if(!$('gh-collaborators-confirm').open&&ghCollaboratorContext&&!ghCollaboratorContext.busy)ghCollaboratorContext.pending=null;});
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
