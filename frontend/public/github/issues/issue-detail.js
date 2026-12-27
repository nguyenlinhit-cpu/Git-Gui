'use strict';

function issueDisplayDate(value) {
    const date=new Date(value);
    return Number.isNaN(date.getTime())?'':date.toLocaleString('vi-VN');
}

function issueUserAvatar(login) {
    const avatar=document.createElement('span');
    avatar.className='gh-issue-avatar';avatar.title=login;avatar.textContent=(login||'?').slice(0,1).toUpperCase();
    if(/^[a-z0-9-]+(?:\[bot\])?$/i.test(login||'')) {
        const image=document.createElement('img');image.alt='';image.loading='lazy';image.referrerPolicy='no-referrer';
        image.src='https://github.com/'+encodeURIComponent(login)+'.png?size=40';
        image.addEventListener('error',()=>{image.hidden=true;});
        avatar.appendChild(image);
    }
    return avatar;
}

function syncIssueCommentControls() {
    const context=ghIssueContext;
    const issue=context?.issue;
    renderIssueCloseMenu();
    const allowed=issue?.canComment===true&&!context.busy;
    $('gh-issue-comment-input').disabled=!allowed;
    $('gh-issue-comment-submit').disabled=!allowed||!$('gh-issue-comment-input').value.trim();
    $('gh-issue-comment-permission').textContent=issue&&!issue.canComment?'Bình luận không khả dụng: repository archived hoặc cuộc thảo luận đã khóa với tài khoản này.':'';
    $('gh-issue-detail-new').disabled=context?.busy||!context?.options?.canCreate;
    for(const kind of ['assignees','labels','type'])$('gh-issue-detail-'+kind+'-edit').disabled=context?.busy||!issue?.canEdit||issue?.isOwner!==true;
    for(const button of $('gh-issue-comment-tools').querySelectorAll('button'))button.disabled=!allowed;
}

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
    const manage=$('gh-issue-owner-manage');
    manage.hidden=issue.isOwner!==true||!/^https:\/\/github\.com\//i.test(issue.url);
    if(!manage.hidden)manage.href=issue.url;else manage.removeAttribute('href');
    for(const link of $('gh-issue-detail-sidebar').querySelectorAll('.gh-issue-owner-link')) {
        link.hidden=manage.hidden;
        if(!link.hidden)link.href=issue.url;else link.removeAttribute('href');
    }
    if(context.commentNumber!==issue.number) {
        context.closeStatus='Done';$('gh-issue-duplicate-number').value='';$('gh-issue-duplicate-wrap').hidden=true;
        context.commentNumber=issue.number;$('gh-issue-comment-input').value='';
        hideMsg($('gh-issue-comment-error'));hideMsg($('gh-issue-comment-result'));
        setIssueCommentTab(false);
    }
    syncIssueCommentControls();
    loadIssueActivity(true);
}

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
        if(item.event==='cross-referenced'&&/^https:\/\/github\.com\//i.test(item.sourceUrl)) {
            const link=document.createElement('a');link.href=item.sourceUrl;link.target='_blank';link.rel='noopener noreferrer';link.textContent=' ↗';link.setAttribute('aria-label','Mở issue liên quan trên GitHub');text.append(link);
        }
        entry.append(icon,issueUserAvatar(item.author),text);
    }
    $('gh-issue-activity').appendChild(entry);
}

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

$('gh-issue-detail-new').addEventListener('click',()=>{if(!ghIssueContext?.busy&&ghIssueContext?.options?.canCreate)openIssueEditor();});
$('gh-issue-detail-retry').addEventListener('click',()=>{if(ghIssueContext?.detailNumber)openIssueDetail(ghIssueContext.detailNumber);});
for(const kind of ['assignees','labels','type'])$('gh-issue-detail-'+kind+'-edit').addEventListener('click',event=>{
    const context=ghIssueContext;
    if(context?.busy||context?.issue?.isOwner!==true||!context.issue.canEdit)return;
    event.stopPropagation();
    openIssueEditor(context.issue);
    $('gh-issue-'+{assignees:'assignees',labels:'labels',type:'types'}[kind]+'-menu').open=true;
});
$('gh-issue-activity-more').addEventListener('click',()=>loadIssueActivity());
$('gh-issue-activity-retry').addEventListener('click',()=>loadIssueActivity());
$('gh-issue-comment-input').addEventListener('input',syncIssueCommentControls);
$('gh-issue-comment-write-tab').addEventListener('click',()=>setIssueCommentTab(false));
$('gh-issue-comment-preview-tab').addEventListener('click',()=>setIssueCommentTab(true));
for(const name of ['write','preview'])$('gh-issue-comment-'+name+'-tab').addEventListener('keydown',event=>{
    if(!['ArrowLeft','ArrowRight'].includes(event.key))return;
    event.preventDefault();const preview=name==='write';setIssueCommentTab(preview);$('gh-issue-comment-'+(preview?'preview':'write')+'-tab').focus();
});
$('gh-issue-comment-tools').querySelectorAll('[data-issue-format]').forEach(button=>button.addEventListener('click',()=>formatIssueText($('gh-issue-comment-input'),button.dataset.issueFormat)));
$('gh-issue-comment-input').addEventListener('keydown',event=>{
    if((event.ctrlKey||event.metaKey)&&event.key==='Enter') {
        event.preventDefault();if(!$('gh-issue-comment-submit').disabled)$('gh-issue-comment-form').requestSubmit();
    }
});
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

$('gh-issue-close-menu').addEventListener('toggle',()=>{
    if(ghIssueContext?.busy||!ghIssueContext?.issue?.canEdit||ghIssueContext?.issue?.isOwner!==true)$('gh-issue-close-menu').open=false;
});
$('gh-issue-close-menu').addEventListener('keydown',event=>{
    if(event.key==='Escape'){$('gh-issue-close-menu').open=false;$('gh-issue-close-trigger').focus();}
});
document.addEventListener('click',event=>{const menu=$('gh-issue-close-menu');if(menu.open&&!menu.contains(event.target))menu.open=false;});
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
