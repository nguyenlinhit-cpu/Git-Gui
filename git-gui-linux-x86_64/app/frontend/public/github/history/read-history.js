'use strict';

let ghHistoryContext=null;

function resetGitHubHistory() {
    ghHistoryContext?.observer?.disconnect();
    ghHistoryContext=null;
    $('gh-history-page').hidden=true;
    $('gh-history-page').classList.remove('gh-commit-active');$('gh-history-page').setAttribute('aria-labelledby','gh-history-title');
    $('gh-repo-detail').classList.remove('gh-history-active');
    if($('gh-history-checks-dialog').open)$('gh-history-checks-dialog').close();
}

function isGitHubHistoryCurrent(context,seq) {
    return context===ghHistoryContext&&context.seq===seq&&!$('gh-history-page').hidden&&!$('gh-repo-detail').hidden;
}

function historyRelativeTime(value) {
    const milliseconds=new Date(value).getTime();
    if(Number.isNaN(milliseconds))return '';
    const seconds=(milliseconds-Date.now())/1000;
    const [unit,size]=Math.abs(seconds)>=86400?['day',86400]:Math.abs(seconds)>=3600?['hour',3600]:Math.abs(seconds)>=60?['minute',60]:['second',1];
    return new Intl.RelativeTimeFormat('en',{numeric:'auto'}).format(Math.round(seconds/size),unit);
}

function historyAvatar(commit) {
    const avatar=document.createElement('span');avatar.className='gh-history-avatar';avatar.textContent=(commit.login||commit.author||'?').slice(0,1).toUpperCase();
    if(/^https:\/\/(?:avatars\.githubusercontent\.com|github\.com)\//i.test(commit.avatarUrl||'')) {
        const image=document.createElement('img');image.src=commit.avatarUrl;image.alt='';image.referrerPolicy='no-referrer';image.loading='lazy';
        image.addEventListener('error',()=>{image.remove();});avatar.appendChild(image);
    }
    return avatar;
}

async function copyGitHubHistoryText(text,status=$('gh-history-copy-status'),errorOutput=$('gh-history-error')) {
    try {
        if(navigator.clipboard?.writeText)await navigator.clipboard.writeText(text);
        else {
            const input=document.createElement('textarea');input.value=text;input.readOnly=true;input.style.position='fixed';input.style.opacity='0';document.body.appendChild(input);input.select();
            try {if(!document.execCommand('copy'))throw Error('Trình duyệt không cho phép sao chép.');}finally {input.remove();}
        }
        status.textContent='Copied '+text;
    } catch(error) {showMsg(errorOutput,'Không chép được: '+error.message,true);}
}

function appendGitHubHistoryCommit(context,commit) {
    if(context.commits.has(commit.sha))return;
    context.commits.set(commit.sha,commit);
    const date=new Date(commit.date);
    const valid=!Number.isNaN(date.getTime());
    const key=valid?[date.getFullYear(),date.getMonth()+1,date.getDate()].join('-'):'unknown';
    let list=context.groups.get(key);
    if(!list) {
        const group=document.createElement('section');group.className='gh-history-day';
        const heading=document.createElement('h3');heading.textContent=valid?'Commits on '+date.toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'}):'Commits with unknown date';
        list=document.createElement('ul');list.className='gh-history-day-list';group.append(heading,list);context.groups.set(key,list);$('gh-history-list').appendChild(group);
    }
    const row=document.createElement('li');row.className='gh-history-row';
    const content=document.createElement('div');content.className='gh-history-row-content';
    const subject=document.createElement('div');subject.className='gh-history-subject';
    const title=document.createElement('button');title.type='button';title.className='gh-history-title-button';title.textContent=commit.message.split('\n')[0];title.addEventListener('click',()=>openGitHubHistoryCommit(commit.sha));subject.appendChild(title);
    content.appendChild(subject);
    if(commit.message.includes('\n')&&commit.message.slice(commit.message.indexOf('\n')).trim()) {
        const message=document.createElement('details');message.className='gh-history-message';const summary=document.createElement('summary');summary.textContent='…';summary.setAttribute('aria-label','Xem nội dung commit đầy đủ');const body=document.createElement('pre');body.textContent=commit.message;message.append(summary,body);subject.appendChild(message);
    }
    const meta=document.createElement('div');meta.className='gh-history-row-meta';
    const time=document.createElement('time');time.textContent=historyRelativeTime(commit.date);if(valid){time.dateTime=date.toISOString();time.title=date.toLocaleString('vi-VN');}
    meta.append(historyAvatar(commit),(commit.login||commit.author||'Unknown author')+' '+(commit.committer&&commit.committer!==commit.author?'authored':'committed')+' ',time);
    const checks=document.createElement('button');checks.type='button';checks.className='gh-history-checks';checks.textContent='⋯';checks.title='Đang tải trạng thái kiểm tra';checks.setAttribute('aria-label','Xem checks cho '+commit.sha.slice(0,7));checks.addEventListener('click',()=>openGitHubHistoryChecks(commit.sha));meta.append(' · ',checks);content.appendChild(meta);
    const actions=document.createElement('div');actions.className='gh-history-row-actions';
    if(commit.verified) {const verified=document.createElement('span');verified.className='gh-history-verified';verified.textContent='Verified';verified.title=commit.verificationReason||'GitHub verified signature';actions.appendChild(verified);}
    for(const [label,display,handler] of [['Xem commit '+commit.sha,commit.sha.slice(0,7),()=>openGitHubHistoryCommit(commit.sha)],['Chép SHA đầy đủ','⧉',()=>copyGitHubHistoryText(commit.sha)],['Xem thay đổi commit','‹›',()=>openGitHubHistoryCommit(commit.sha)]]) {
        const button=document.createElement('button');button.type='button';button.className='gh-history-icon-button'+(display===commit.sha.slice(0,7)?' gh-history-sha':'');button.textContent=display;button.title=label;button.setAttribute('aria-label',label);button.addEventListener('click',handler);actions.appendChild(button);
    }
    row.append(content,actions);list.appendChild(row);
    observeGitHubHistoryChecks(context,commit.sha,checks);
}

async function loadGitHubHistory() {
    const context=ghHistoryContext;
    if(!context||context.busy)return;
    const seq=context.seq;
    context.busy=true;$('gh-history-status').textContent='Đang tải lịch sử…';$('gh-history-more').disabled=true;$('gh-history-retry').hidden=true;hideMsg($('gh-history-error'));
    try {
        const data=await api('/api/github/commits?'+new URLSearchParams({owner:context.owner,repo:context.repo,ref:context.ref,path:context.path,page:String(context.page+1),author:context.author,since:context.since,until:context.until}));
        if(!isGitHubHistoryCurrent(context,seq))return;
        for(const commit of data.items)appendGitHubHistoryCommit(context,commit);
        context.page++;context.ref=data.ref;
        $('gh-history-more').hidden=!data.hasNext;
        $('gh-history-status').textContent=context.commits.size?'':'Không có commit phù hợp với bộ lọc.';
    } catch(error) {
        if(isGitHubHistoryCurrent(context,seq)) {$('gh-history-status').textContent='';showMsg($('gh-history-error'),error.message,true);$('gh-history-retry').hidden=false;}
    } finally {if(context.seq===seq){context.busy=false;if(context===ghHistoryContext)$('gh-history-more').disabled=false;}}
}

function restartGitHubHistory() {
    const context=ghHistoryContext;if(!context)return;
    context.observer?.disconnect();context.seq++;context.page=0;context.ref=$('gh-history-branch').value;context.branch=context.ref;context.author=$('gh-history-author').value;
    context.groups=new Map();context.commits=new Map();context.busy=false;context.checksQueue=[];context.checksActive=0;context.checksButtons=new Map();
    $('gh-history-list').replaceChildren();$('gh-history-more').hidden=true;$('gh-history-copy-status').textContent='';
    return loadGitHubHistory();
}

async function loadGitHubHistoryOptions() {
    const context=ghHistoryContext;if(!context||context.optionsBusy)return;
    context.optionsBusy=true;$('gh-history-options-retry').disabled=true;
    try {
        const data=await api('/api/github/history-options?'+new URLSearchParams({owner:context.owner,repo:context.repo}));
        if(context!==ghHistoryContext)return;
        const branch=$('gh-history-branch').value;const author=$('gh-history-author').value;
        $('gh-history-branch').replaceChildren(...[...new Set([branch,...data.branches])].map(name=>new Option(name,name)));$('gh-history-branch').value=branch;
        $('gh-history-author').replaceChildren(new Option('All users',''),...[...new Set([...data.authors,...(author?[author]:[])])].map(name=>new Option(name,name)));$('gh-history-author').value=author;
        $('gh-history-options-warning').textContent=data.warnings.join('\n');$('gh-history-options-retry').hidden=!data.warnings.length;syncGitHubBranchPickers();
    } catch(error) {
        if(context===ghHistoryContext){$('gh-history-options-warning').textContent=error.message;$('gh-history-options-retry').hidden=false;}
    } finally {context.optionsBusy=false;if(context===ghHistoryContext)$('gh-history-options-retry').disabled=false;}
}

$('gh-commit-history').addEventListener('click',()=>{
    if(!ghActiveRepo)return;
    resetGitHubHistory();
    ghHistoryContext={owner:ghActiveRepo.owner,repo:ghActiveRepo.repo,ref:ghActiveRepo.branch,branch:ghActiveRepo.branch,path:ghActiveRepo.path||'',page:0,seq:0,busy:false,author:'',since:'',until:'',groups:new Map(),commits:new Map(),checks:new Map(),checksPending:new Map(),checksButtons:new Map(),checksQueue:[],checksActive:0,detailSeq:0};
    $('gh-history-branch').replaceChildren(...[...new Set([ghActiveRepo.branch,...[...$('gh-detail-branch').options].map(option=>option.value)])].map(name=>new Option(name,name)));$('gh-history-branch').value=ghActiveRepo.branch;
    $('gh-history-author').replaceChildren(new Option('All users',''));$('gh-history-time').value='';$('gh-history-dates').hidden=true;
    $('gh-history-context').textContent=ghActiveRepo.path?'Path: '+ghActiveRepo.path:'';
    $('gh-history-options-warning').textContent='';$('gh-history-options-retry').hidden=true;
    $('gh-history-page').hidden=false;$('gh-repo-detail').classList.add('gh-history-active');$('gh-history-list-pane').hidden=false;$('gh-history-detail-pane').hidden=true;
    $('gh-history-title').focus();syncGitHubBranchPickers();
    loadGitHubHistoryOptions();return restartGitHubHistory();
});
$('gh-history-more').addEventListener('click',loadGitHubHistory);
$('gh-history-retry').addEventListener('click',loadGitHubHistory);
$('gh-history-close').addEventListener('click',()=>{resetGitHubHistory();$('gh-commit-history').focus();});
$('gh-history-branch').addEventListener('change',restartGitHubHistory);
$('gh-history-author').addEventListener('change',restartGitHubHistory);
$('gh-history-options-retry').addEventListener('click',loadGitHubHistoryOptions);
$('gh-history-time').addEventListener('change',()=>{
    const context=ghHistoryContext;if(!context)return;
    const value=$('gh-history-time').value;$('gh-history-dates').hidden=value!=='custom';
    if(value==='custom'){$('gh-history-since').focus();return;}
    context.since=value?new Date(Date.now()-Number(value)*86400000).toISOString().slice(0,19)+'Z':'';context.until='';return restartGitHubHistory();
});
$('gh-history-dates').addEventListener('submit',event=>{
    event.preventDefault();const context=ghHistoryContext;if(!context)return;
    const since=new Date($('gh-history-since').value+'T00:00:00');const until=new Date($('gh-history-until').value+'T23:59:59');
    if(Number.isNaN(since.getTime())||Number.isNaN(until.getTime())||since>until){showMsg($('gh-history-error'),'Chọn ngày bắt đầu/kết thúc hợp lệ.',true);return;}
    context.since=since.toISOString().slice(0,19)+'Z';context.until=until.toISOString().slice(0,19)+'Z';return restartGitHubHistory();
});
