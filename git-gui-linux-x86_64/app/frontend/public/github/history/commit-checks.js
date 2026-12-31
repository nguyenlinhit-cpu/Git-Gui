'use strict';

function renderGitHubHistoryChecksButton(button,data) {
    const symbols={success:'✓',failure:'×',pending:'●',unknown:'?',none:'○'};
    button.className='gh-history-checks '+data.state;
    button.textContent=symbols[data.state]+' '+data.passed+' / '+data.total+(data.warnings.length?' ?':'');
    button.title=data.warnings.length?data.warnings.join('\n'):data.total?'Xem '+data.total+' kiểm tra':'Không có checks cho commit này';
}

function observeGitHubHistoryChecks(context,sha,button) {
    const previous=button.dataset.checksSha;
    if(previous&&previous!==sha)context.checksButtons.get(previous)?.delete(button);
    if(!context.checksButtons.has(sha))context.checksButtons.set(sha,new Set());
    context.checksButtons.get(sha).add(button);button.dataset.checksSha=sha;
    const cached=context.checks.get(sha);
    if(cached){renderGitHubHistoryChecksButton(button,cached);return;}
    const seq=context.seq;
    const enqueue=()=>{if(!isGitHubHistoryCurrent(context,seq))return;context.checksQueue.push({sha,seq});drainGitHubHistoryChecks(context);};
    if(typeof IntersectionObserver==='undefined'){enqueue();return;}
    if(!context.observer)context.observer=new IntersectionObserver(entries=>{
        for(const entry of entries)if(entry.isIntersecting){context.observer.unobserve(entry.target);entry.target.enqueueChecks();}
    });
    button.enqueueChecks=enqueue;context.observer.observe(button);
}

function fetchGitHubHistoryChecks(context,sha) {
    if(context.checksPending.has(sha))return context.checksPending.get(sha);
    const request=api('/api/github/commit-checks?'+new URLSearchParams({owner:context.owner,repo:context.repo,sha}))
        .catch(error=>({items:[],state:'unknown',passed:0,total:0,warnings:[error.message]}))
        .finally(()=>context.checksPending.delete(sha));
    context.checksPending.set(sha,request);return request;
}

function drainGitHubHistoryChecks(context) {
    while(context===ghHistoryContext&&!$('gh-history-page').hidden&&!$('gh-repo-detail').hidden&&context.checksActive<3&&context.checksQueue.length) {
        const {sha,seq}=context.checksQueue.shift();
        if(seq!==context.seq)continue;
        context.checksActive++;
        fetchGitHubHistoryChecks(context,sha).then(data=>{
            if(!isGitHubHistoryCurrent(context,seq))return;
            context.checks.set(sha,data);
            for(const target of context.checksButtons.get(sha)||[])renderGitHubHistoryChecksButton(target,data);
            if(context.checksSha===sha&&$('gh-history-checks-dialog').open)renderGitHubHistoryChecksDialog(data);
        }).finally(()=>{if(context.seq===seq){context.checksActive--;drainGitHubHistoryChecks(context);}});
    }
}

function renderGitHubHistoryChecksDialog(data) {
    $('gh-history-checks-warning').textContent=data.warnings.join('\n')||(!data.total?'Không có checks cho commit này.':'');
    $('gh-history-checks-list').replaceChildren();
    for(const check of data.items){const item=document.createElement('li');item.textContent=({success:'✓',failure:'×',pending:'●'}[check.state]||'?')+' '+check.name+' · '+check.state;$('gh-history-checks-list').appendChild(item);}
}

async function openGitHubHistoryChecks(sha,refresh=false) {
    const context=ghHistoryContext;if(!context)return;
    context.checksSha=sha;$('gh-history-checks-title').textContent='Checks · '+sha.slice(0,7);
    $('gh-history-checks-list').replaceChildren();$('gh-history-checks-warning').textContent='Đang tải checks…';
    if(!$('gh-history-checks-dialog').open)$('gh-history-checks-dialog').showModal();
    let data=context.checks.get(sha);
    if(!data||refresh)data=await fetchGitHubHistoryChecks(context,sha);
    if(context!==ghHistoryContext||context.checksSha!==sha||!$('gh-history-checks-dialog').open)return;
    context.checks.set(sha,data);
    for(const button of context.checksButtons.get(sha)||[])renderGitHubHistoryChecksButton(button,data);
    renderGitHubHistoryChecksDialog(data);
}
$('gh-history-checks-close').addEventListener('click',()=>{$('gh-history-checks-dialog').close();});
$('gh-history-checks-retry').addEventListener('click',()=>{if(ghHistoryContext?.checksSha)return openGitHubHistoryChecks(ghHistoryContext.checksSha,true);});
