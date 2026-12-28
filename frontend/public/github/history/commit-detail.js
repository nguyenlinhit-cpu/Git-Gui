'use strict';

function renderGitHubCommitMetadata(context,detail,data) {
    const commit=data.commit;detail.commit=commit;detail.parents=data.parents;detail.stats=data.stats;
    $('gh-history-detail-title').replaceChildren('Commit ');
    const sha=document.createElement('code');sha.textContent=commit.sha.slice(0,7);$('gh-history-detail-title').appendChild(sha);
    $('gh-history-detail-avatar').replaceChildren(historyAvatar(commit));
    $('gh-history-detail-meta').textContent=(commit.login||commit.author||'Unknown author')+' committed '+historyRelativeTime(commit.date);
    $('gh-history-detail-verified').hidden=!commit.verified;
    $('gh-history-detail-branch').textContent=context.branch;$('gh-history-detail-branch').title='Lịch sử từ nhánh '+context.branch;
    $('gh-history-detail-message').textContent=commit.message;$('gh-history-detail-sha').textContent=commit.sha.slice(0,7);
    $('gh-history-detail-parents').replaceChildren();
    const parents=data.parents;
    if(Array.isArray(parents)) {
        $('gh-history-detail-parents').append(parents.length+' '+(parents.length===1?'parent':'parents')+' ');
        for(const parent of parents) {
            const button=document.createElement('button');button.type='button';button.className='gh-history-parent';button.textContent=parent.slice(0,7);button.title='Xem parent '+parent;
            button.addEventListener('click',()=>openGitHubHistoryCommit(parent));$('gh-history-detail-parents').appendChild(button);
        }
    } else $('gh-history-detail-parents').textContent='Parent information unavailable';
    $('gh-history-detail-browse').disabled=false;
}

function updateGitHubCommitSummary() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const files=[...detail.fileMap.values()];
    $('gh-history-detail-count').textContent=detail.page===0?'Loading files…':files.length+(detail.hasNext?'+ files loaded':' files changed');
    const stats=detail.stats||{additions:files.reduce((sum,record)=>sum+record.file.additions,0),deletions:files.reduce((sum,record)=>sum+record.file.deletions,0)};
    const additions=document.createElement('span');additions.className='gh-commit-additions';additions.textContent='+'+stats.additions.toLocaleString('en-US');
    const deletions=document.createElement('span');deletions.className='gh-commit-deletions';deletions.textContent='−'+stats.deletions.toLocaleString('en-US');
    $('gh-history-detail-stats').replaceChildren(additions,' ',deletions);$('gh-history-detail-stats').title=detail.stats?'Thống kê toàn commit':'Thống kê tệp đã tải';
    $('gh-history-detail-meter').replaceChildren();
    if(stats.additions+stats.deletions)for(let index=0;index<8;index++){const block=document.createElement('span');block.className=index<Math.round(8*stats.additions/(stats.additions+stats.deletions))?'added':'removed';$('gh-history-detail-meter').appendChild(block);}
    const hidden=detail.hasNext||files.some(record=>!record.rendered||record.file.patch===null);
    $('gh-history-detail-notice').hidden=detail.noticeDismissed||!hidden;
    $('gh-history-detail-notice-text').textContent='Large diffs are collapsed until opened. Search covers loaded patches only; files without a GitHub patch cannot be searched.'+(detail.hasNext?' Use Load more files for the rest of this commit.':'');
}

async function loadGitHubHistoryCommit() {
    const context=ghHistoryContext;const detail=context?.detail;if(!detail||detail.busy)return;
    const seq=context.detailSeq;detail.busy=true;
    $('gh-history-detail-status').textContent='Đang tải commit…';$('gh-history-detail-more').disabled=true;$('gh-history-detail-retry').hidden=true;hideMsg($('gh-history-detail-error'));
    try {
        const data=await api('/api/github/commit?'+new URLSearchParams({owner:context.owner,repo:context.repo,sha:detail.sha,page:String(detail.page+1)}));
        if(context!==ghHistoryContext||context.detailSeq!==seq||context.detail!==detail||$('gh-history-detail-pane').hidden)return;
        renderGitHubCommitMetadata(context,detail,data);
        for(const file of data.files)appendGitHubCommitFile(detail,file);
        detail.page++;detail.hasNext=data.hasNext;
        applyGitHubCommitFileFilters();updateGitHubCommitSummary();
        $('gh-history-detail-more').hidden=!data.hasNext;
        $('gh-history-detail-status').textContent=data.limited?'GitHub giới hạn tối đa 3.000 tệp trong một commit.':detail.fileMap.size+' tệp đã tải.';
    } catch(error) {
        if(context===ghHistoryContext&&context.detailSeq===seq){$('gh-history-detail-status').textContent='';showMsg($('gh-history-detail-error'),error.message,true);$('gh-history-detail-retry').hidden=false;}
    } finally {detail.busy=false;if(context===ghHistoryContext&&context.detailSeq===seq)$('gh-history-detail-more').disabled=false;}
}

function openGitHubHistoryCommit(sha) {
    const context=ghHistoryContext;if(!context)return;
    context.detailSeq++;context.detail={sha,page:0,busy:false,hasNext:false,fileMap:new Map(),expandedDirs:new Set(),knownDirs:new Set(),matches:[],matchIndex:-1,noticeDismissed:false};
    $('gh-history-page').classList.add('gh-commit-active');$('gh-history-page').setAttribute('aria-labelledby','gh-history-detail-title');
    $('gh-history-list-pane').hidden=true;$('gh-history-detail-pane').hidden=false;$('gh-history-detail-files').replaceChildren();$('gh-history-detail-tree').replaceChildren();
    $('gh-history-detail-title').textContent='Commit '+sha.slice(0,7);$('gh-history-detail-meta').textContent='';$('gh-history-detail-avatar').replaceChildren();$('gh-history-detail-verified').hidden=true;
    for(const id of ['gh-history-detail-message','gh-history-detail-sha','gh-history-detail-branch','gh-history-detail-copy-status','gh-history-detail-search-status','gh-history-detail-filter-status'])$(id).textContent='';
    $('gh-history-detail-parents').replaceChildren();$('gh-history-detail-stats').replaceChildren();$('gh-history-detail-meter').replaceChildren();
    $('gh-history-detail-count').textContent='Loading files…';$('gh-history-detail-browse').disabled=true;$('gh-history-detail-notice').hidden=true;$('gh-history-detail-more').hidden=true;
    for(const id of ['gh-history-detail-filter','gh-history-detail-file-state','gh-history-detail-search'])$(id).value='';
    $('gh-history-detail-match-case').checked=false;$('gh-history-detail-wrap').checked=true;$('gh-history-detail-files').classList.remove('gh-commit-nowrap');
    $('gh-history-detail-sidebar').hidden=false;$('gh-history-detail-layout').classList.remove('gh-commit-tree-hidden');$('gh-history-detail-toggle-tree').setAttribute('aria-expanded','true');
    $('gh-history-detail-search-prev').disabled=true;$('gh-history-detail-search-next').disabled=true;
    $('gh-history-detail-checks').className='gh-history-checks';$('gh-history-detail-checks').textContent='⋯';observeGitHubHistoryChecks(context,sha,$('gh-history-detail-checks'));
    $('gh-history-detail-title').focus();return loadGitHubHistoryCommit();
}

async function browseGitHubCommitFiles(path=null) {
    const context=ghHistoryContext;const detail=context?.detail;if(!detail?.commit)return;
    const record=path?detail.fileMap.get(path):null;
    const ref=record?.file.status==='removed'?detail.parents?.[0]:detail.sha;
    if(!ref)return;
    const directory=path?.includes('/')?path.slice(0,path.lastIndexOf('/')):'';
    const loading=openGitHubRepo(context.owner,context.repo,ref,directory);const seq=ghDetailSeq;await loading;
    if(path&&seq===ghDetailSeq&&ghActiveRepo?.owner===context.owner&&ghActiveRepo.repo===context.repo&&ghActiveRepo.branch===ref)return openGitHubFile(context.owner,context.repo,ref,path);
}

$('gh-history-detail-back').addEventListener('click',()=>{
    if(!ghHistoryContext)return;
    ghHistoryContext.detailSeq++;ghHistoryContext.detail=null;$('gh-history-page').classList.remove('gh-commit-active');$('gh-history-page').setAttribute('aria-labelledby','gh-history-title');
    $('gh-history-detail-pane').hidden=true;$('gh-history-list-pane').hidden=false;$('gh-history-title').focus();
});
$('gh-history-detail-more').addEventListener('click',loadGitHubHistoryCommit);
$('gh-history-detail-retry').addEventListener('click',loadGitHubHistoryCommit);
$('gh-history-detail-browse').addEventListener('click',()=>browseGitHubCommitFiles());
$('gh-history-detail-copy').addEventListener('click',()=>{if(ghHistoryContext?.detail)return copyGitHubHistoryText(ghHistoryContext.detail.sha,$('gh-history-detail-copy-status'),$('gh-history-detail-error'));});
$('gh-history-detail-checks').addEventListener('click',()=>{if(ghHistoryContext?.detail)return openGitHubHistoryChecks(ghHistoryContext.detail.sha);});
$('gh-history-detail-notice-close').addEventListener('click',()=>{if(ghHistoryContext?.detail)ghHistoryContext.detail.noticeDismissed=true;$('gh-history-detail-notice').hidden=true;});
