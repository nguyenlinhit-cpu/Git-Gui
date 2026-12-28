'use strict';

async function loadGitHubHistoryCommit() {
    const context=ghHistoryContext;
    const detail=context?.detail;
    if(!detail||detail.busy)return;
    const seq=context.detailSeq;detail.busy=true;
    $('gh-history-detail-status').textContent='Đang tải commit…';$('gh-history-detail-more').disabled=true;$('gh-history-detail-retry').hidden=true;hideMsg($('gh-history-detail-error'));
    try {
        const data=await api('/api/github/commit?'+new URLSearchParams({owner:context.owner,repo:context.repo,sha:detail.sha,page:String(detail.page+1)}));
        if(context!==ghHistoryContext||context.detailSeq!==seq||context.detail!==detail||$('gh-history-detail-pane').hidden)return;
        $('gh-history-detail-title').textContent=data.commit.message.split('\n')[0];
        $('gh-history-detail-meta').textContent=data.commit.sha+' · '+data.commit.author+(data.commit.verified?' · Verified':'');
        $('gh-history-detail-message').textContent=data.commit.message;
        for(const file of data.files) {
            const patch=file.patch||'';
            const hunks=[...patch.matchAll(/^@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@/gm)].map(match=>({oldStart:Number(match[1]),newStart:Number(match[2])}));
            const panel=renderFileDiff({...file,hunks},patch||'GitHub không cung cấp patch cho tệp nhị phân/tệp lớn này.',null);
            $('gh-history-detail-files').appendChild(panel);
        }
        detail.page++;detail.files+=data.files.length;
        $('gh-history-detail-more').hidden=!data.hasNext;
        $('gh-history-detail-status').textContent=data.limited?'GitHub giới hạn tối đa 3.000 tệp trong một commit.':detail.files+' tệp đã tải.';
    } catch(error) {
        if(context===ghHistoryContext&&context.detailSeq===seq){$('gh-history-detail-status').textContent='';showMsg($('gh-history-detail-error'),error.message,true);$('gh-history-detail-retry').hidden=false;}
    } finally {detail.busy=false;if(context===ghHistoryContext&&context.detailSeq===seq)$('gh-history-detail-more').disabled=false;}
}

function openGitHubHistoryCommit(sha) {
    const context=ghHistoryContext;if(!context)return;
    context.detailSeq++;context.detail={sha,page:0,busy:false,files:0};
    $('gh-history-list-pane').hidden=true;$('gh-history-detail-pane').hidden=false;$('gh-history-detail-files').replaceChildren();
    $('gh-history-detail-title').textContent='Commit '+sha.slice(0,7);$('gh-history-detail-meta').textContent=sha;$('gh-history-detail-message').textContent='';$('gh-history-detail-more').hidden=true;
    $('gh-history-detail-title').focus();return loadGitHubHistoryCommit();
}
$('gh-history-detail-back').addEventListener('click',()=>{
    if(!ghHistoryContext)return;
    ghHistoryContext.detailSeq++;ghHistoryContext.detail=null;$('gh-history-detail-pane').hidden=true;$('gh-history-list-pane').hidden=false;$('gh-history-title').focus();
});
$('gh-history-detail-more').addEventListener('click',loadGitHubHistoryCommit);
$('gh-history-detail-retry').addEventListener('click',loadGitHubHistoryCommit);
