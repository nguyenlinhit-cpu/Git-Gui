'use strict';

let ghHistoryContext=null;

async function loadGitHubHistory() {
    const context=ghHistoryContext;
    if(!context||context.busy)return;
    context.busy=true;
    $('gh-history-status').textContent='Đang tải lịch sử…';
    $('gh-history-more').disabled=true;
    $('gh-history-retry').hidden=true;
    hideMsg($('gh-history-error'));
    try {
        const data=await api('/api/github/commits?'+new URLSearchParams({owner:context.owner,repo:context.repo,ref:context.ref,path:context.path,page:String(context.page+1)}));
        if(context!==ghHistoryContext||!$('gh-history-dialog').open)return;
        for(const commit of data.items) {
            const row=document.createElement('li');
            const message=document.createElement('details');
            const title=document.createElement('summary');title.textContent=commit.message.split('\n')[0];
            const body=document.createElement('pre');body.textContent=commit.message;
            message.append(title,body);
            const meta=document.createElement('div');meta.className='log-meta muted';
            const sha=document.createElement('code');sha.className='hash-chip';sha.textContent=commit.sha.slice(0,7);sha.title=commit.sha;
            const date=new Date(commit.date);
            meta.append(sha,[commit.author,Number.isNaN(date.getTime())?'':date.toLocaleString('vi-VN')].filter(Boolean).join(' · '));
            row.append(message,meta);$('gh-history-list').appendChild(row);
        }
        context.page++;context.ref=data.ref;
        $('gh-history-more').hidden=!data.hasNext;
        $('gh-history-status').textContent=$('gh-history-list').children.length?'':'Chưa có commit ở nhánh/đường dẫn này.';
    } catch(error) {
        if(context===ghHistoryContext) {
            $('gh-history-status').textContent='';
            showMsg($('gh-history-error'),error.message,true);
            $('gh-history-retry').hidden=false;
        }
    } finally {context.busy=false;if(context===ghHistoryContext)$('gh-history-more').disabled=false;}
}

$('gh-commit-history').addEventListener('click',()=>{
    if(!ghActiveRepo)return;
    ghHistoryContext={owner:ghActiveRepo.owner,repo:ghActiveRepo.repo,ref:ghActiveRepo.branch,path:ghActiveRepo.path||'',page:0,busy:false};
    $('gh-history-context').textContent=ghActiveRepo.owner+'/'+ghActiveRepo.repo+' · '+ghActiveRepo.branch+(ghActiveRepo.path?' · '+ghActiveRepo.path:'');
    $('gh-history-list').replaceChildren();$('gh-history-more').hidden=true;
    $('gh-history-dialog').showModal();
    return loadGitHubHistory();
});
$('gh-history-more').addEventListener('click',loadGitHubHistory);
$('gh-history-retry').addEventListener('click',loadGitHubHistory);
$('gh-history-close').addEventListener('click',()=>{$('gh-history-dialog').close();});
$('gh-history-dialog').addEventListener('close',()=>{ghHistoryContext=null;});
