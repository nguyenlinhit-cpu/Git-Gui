'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const vm=require('node:vm');
class Element {
    constructor(tag='div'){this.tagName=tag;this.children=[];this.hidden=false;this.disabled=false;this.open=false;this.value='';this.attrs={};this.dataset={};this.style={};this.className='';this.classList={add:name=>{this.className=[...new Set([...this.className.split(' ').filter(Boolean),name])].join(' ');},remove:name=>{this.className=this.className.split(' ').filter(item=>item!==name).join(' ');},contains:name=>this.className.split(' ').includes(name)};this._text='';}
    set textContent(value){this._text=String(value);this.children=[];}
    get textContent(){return this._text+this.children.map(item=>typeof item==='string'?item:item.textContent).join('');}
    get options(){return this.children;}
    get nextElementSibling(){const siblings=this.parentElement?.children.filter(item=>typeof item!=='string')||[];return siblings[siblings.indexOf(this)+1]||null;}
    querySelectorAll(selector){
        const result=[];const matches=node=>{
            if(selector.startsWith('['))return [...selector.matchAll(/\[data-([a-z]+)="([^"]*)"\]/g)].every(match=>node.dataset[match[1]]===match[2]);
            if(selector.startsWith('.'))return node.classList.contains(selector.slice(1));
            return node.tagName===selector;
        };
        const walk=node=>{for(const child of node.children)if(typeof child!=='string'){if(matches(child))result.push(child);walk(child);}};walk(this);return result;
    }
    querySelector(selector){return this.querySelectorAll(selector)[0]||null;}
    scrollIntoView(){this.scrolled=true;}
    addEventListener(event,fn){if(event==='close')this.onclose=fn;else this[event]=fn;}
    setAttribute(key,value){this.attrs[key]=value;}
    append(...items){for(const item of items){if(typeof item!=='string')item.parentElement=this;this.children.push(item);}}
    appendChild(item){this.append(item);}
    replaceChildren(...items){this.children=[];this._text='';this.append(...items);if(items[0]?.value!==undefined)this.value=items[0].value;}
    showModal(){this.open=true;}
    close(){this.open=false;this.onclose?.();}
    focus(){this.focused=true;}
    select(){this.selected=true;}
    remove(){if(this.parentElement)this.parentElement.children=this.parentElement.children.filter(item=>item!==this);}
}
const elements=new Map();const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
const commits=[['a','2026-12-28T02:00:00Z'],['b','2026-12-28T01:00:00Z'],['c','2026-12-27T01:00:00Z'],['d','2026-12-27T00:00:00Z']].map(([sha,date],index)=>({sha:sha.repeat(40),message:index===0?'<script>literal</script>\n\nBody':'Commit '+sha,author:'Author',login:'viewer',committer:'Author',date,verified:index===0,verificationReason:'valid'}));
const browsed=[];let requests=[];let fail=false;let optionFail=false;let checksFail=false;let pending=null;let clipboardFail=false;let copied='';const diffCalls=[];const observers=[];
const checks={state:'failure',passed:0,total:4,items:[{name:'Tests',state:'failure'}],warnings:[]};
class Observer {
    constructor(callback){this.callback=callback;this.targets=new Set();observers.push(this);}
    observe(target){this.targets.add(target);}
    unobserve(target){this.targets.delete(target);}
    disconnect(){this.targets.clear();}
    trigger(){this.callback([...this.targets].map(target=>({target,isIntersecting:true})));}
}
const context=vm.createContext({$,URLSearchParams,IntersectionObserver:Observer,navigator:{clipboard:{async writeText(value){if(clipboardFail)throw Error('Clipboard denied');copied=value;}}},document:{createElement:tag=>new Element(tag),body:new Element('body'),execCommand:()=>true},
    Option:function(text,value){const option=new Element('option');option.textContent=text;option.value=value;return option;},syncGitHubBranchPickers(){},
    ghActiveRepo:{owner:'owner',repo:'repo',branch:'UX/UI-trí',path:'thư mục'},ghDetailSeq:0,branchSearchText:value=>value.toLowerCase(),
    async openGitHubRepo(owner,repo,ref,path){browsed.push({owner,repo,ref,path});context.ghDetailSeq++;context.ghActiveRepo={owner,repo,branch:ref,path};vm.runInContext('resetGitHubHistory()',context);},async openGitHubFile(owner,repo,ref,path){browsed.push({file:true,owner,repo,ref,path});},
    renderFileDiff(file,patch,openSource){
        diffCalls.push({file,patch,openSource});const panel=new Element('details');const summary=new Element('summary');const name=new Element('strong');name.textContent=file.path;const counts=new Element('span');counts.className='muted';summary.append(name,counts);panel.appendChild(summary);
        for(const line of context.parseGitHubCommitPatch(patch).lines){const row=new Element('tr');const number=new Element('td');number.dataset.side=line.side;number.dataset.line=String(line.number);const code=new Element('td');code.className='diff-code';code.textContent=line.text;row.append(number,code);panel.appendChild(row);}return panel;
    },
    hideMsg(el){el.hidden=true;},showMsg(el,text){el.hidden=false;el.textContent=text;},
    async api(url){
        requests.push(url);const query=new URL('http://localhost'+url).searchParams;
        if(pending&&url.startsWith(pending.prefix))return new Promise(resolve=>pending.resolvers.push({resolve,url}));
        if(url.startsWith('/api/github/history-options')){if(optionFail)throw Error('Options refused');return {branches:['main','UX/UI-trí'],authors:['viewer','other'],warnings:[]};}
        if(url.startsWith('/api/github/commits?')){if(fail)throw Error('History refused');const first=query.get('page')==='1';return {items:first?commits.slice(0,3):commits.slice(3),ref:commits[0].sha,hasNext:first};}
        if(url.startsWith('/api/github/commit-checks?')){if(checksFail)throw Error('Checks permission denied');return checks;}
        if(url.startsWith('/api/github/commit?')){const first=query.get('page')==='1';return {commit:{...commits[0],sha:query.get('sha')},parents:query.get('sha')===commits[0].sha?[commits[1].sha]:[],stats:{additions:3,deletions:1,total:4},files:[first?{path:'src/new.php',oldPath:'src/old.php',newPath:'src/new.php',status:'renamed',additions:1,deletions:1,patch:'@@ -1 +1 @@\n-old\n+new'}:{path:'second.php',oldPath:'second.php',newPath:'second.php',status:'added',additions:2,deletions:0,patch:'@@ -0,0 +1,2 @@\n+new\n+other'}],hasNext:first,limited:false};}
        throw Error('Unexpected request '+url);
    }
});
vm.runInContext(fs.readFileSync('frontend/public/git/files/browse-files.js','utf8'),context);
for(const file of ['read-history','commit-checks','commit-detail','commit-files'])vm.runInContext(fs.readFileSync('frontend/public/github/history/'+file+'.js','utf8'),context);
const run=code=>vm.runInContext(code,context);const tick=()=>new Promise(setImmediate);const historyRequests=()=>requests.filter(url=>url.startsWith('/api/github/commits?'));
$('gh-detail-branch').replaceChildren({value:'main',textContent:'main'});
(async()=>{
    await $('gh-commit-history').click();assert.equal($('gh-history-page').hidden,false);assert.equal($('gh-repo-detail').classList.contains('gh-history-active'),true);assert.equal($('gh-history-title').focused,true);
    assert.equal($('gh-history-list').children.length,2);assert.equal($('gh-history-list').children[0].children[1].children.length,2);
    const query=new URL('http://localhost'+historyRequests()[0]).searchParams;assert.equal(query.get('ref'),'UX/UI-trí');assert.equal(query.get('path'),'thư mục');
    const firstRow=$('gh-history-list').children[0].children[1].children[0];assert.equal(firstRow.children[0].children[0].children[0].textContent,'<script>literal</script>');assert.match(firstRow.children[1].textContent,/Verified/);
    const copy=firstRow.children[1].children.find(button=>button.attrs?.['aria-label']==='Chép SHA đầy đủ');await copy.click();assert.equal(copied,commits[0].sha);
    clipboardFail=true;await copy.click();assert.match($('gh-history-error').textContent,/Clipboard denied/);clipboardFail=false;
    fail=true;await $('gh-history-more').click();assert.match($('gh-history-error').textContent,/History refused/);assert.equal($('gh-history-retry').hidden,false);
    fail=false;await $('gh-history-retry').click();assert.equal($('gh-history-list').children.length,2);assert.equal($('gh-history-list').children[1].children[1].children.length,2);assert.equal(new URL('http://localhost'+historyRequests().at(-1)).searchParams.get('ref'),commits[0].sha);
    pending={prefix:'/api/github/commit-checks?',resolvers:[]};observers.at(-1).trigger();assert.equal(pending.resolvers.length,3);assert.equal(run('ghHistoryContext.checksActive'),3);
    const opening=run('openGitHubHistoryChecks("'+commits[0].sha+'")');assert.equal(pending.resolvers.length,3);$('gh-history-checks-close').click();const checksPending=pending.resolvers;pending=null;for(const entry of checksPending)entry.resolve(checks);await opening;await tick();assert.equal(run('ghHistoryContext.checksActive'),0);
    await run('openGitHubHistoryChecks("'+commits[0].sha+'")');assert.match($('gh-history-checks-list').textContent,/Tests/);checksFail=true;await $('gh-history-checks-retry').click();assert.match($('gh-history-checks-warning').textContent,/permission denied/);checksFail=false;$('gh-history-checks-close').click();
    await firstRow.children[0].children[0].children[0].click();assert.equal($('gh-history-list-pane').hidden,true);assert.equal($('gh-history-detail-pane').hidden,false);assert.equal(diffCalls[0].openSource,null);assert.equal(diffCalls[0].file.hunks[0].oldStart,1);
    assert.match($('gh-history-detail-title').textContent,/Commit aaaaaaa/);assert.equal($('gh-history-detail-branch').textContent,'UX/UI-trí');assert.match($('gh-history-detail-count').textContent,/1\+ files loaded/);assert.match($('gh-history-detail-stats').textContent,/\+3/);assert.match($('gh-history-detail-parents').textContent,/1 parent/);
    await $('gh-history-detail-parents').querySelector('button').click();assert.match($('gh-history-detail-title').textContent,/Commit bbbbbbb/);assert.equal($('gh-history-detail-checks').dataset.checksSha,commits[1].sha);assert.equal(run('ghHistoryContext.checksButtons.get("'+commits[0].sha+'").has($("gh-history-detail-checks"))'),false);await run('openGitHubHistoryCommit("'+commits[0].sha+'")');
    await $('gh-history-detail-more').click();assert.equal($('gh-history-detail-files').children.length,2);assert.match($('gh-history-detail-count').textContent,/2 files changed/);assert.match($('gh-history-detail-tree').textContent,/new.php/);
    $('gh-history-detail-search').value='new';$('gh-history-detail-search-form').submit({preventDefault(){}});assert.match($('gh-history-detail-search-status').textContent,/1 \/ 2 matching/);assert.equal($('gh-history-detail-files').querySelectorAll('.gh-commit-code-match').length,1);$('gh-history-detail-search-next').click();assert.match($('gh-history-detail-search-status').textContent,/2 \/ 2 matching/);
    $('gh-history-detail-filter').value='src';$('gh-history-detail-filter').input();assert.match($('gh-history-detail-filter-status').textContent,/1 \/ 2/);assert.equal(run('ghHistoryContext.detail.fileMap.get("second.php").container.hidden'),true);
    const folder=$('gh-history-detail-tree').querySelectorAll('button').find(button=>button.attrs['aria-expanded']!==undefined);folder.click();assert.equal($('gh-history-detail-tree').querySelectorAll('button').find(button=>button.attrs['aria-expanded']!==undefined).attrs['aria-expanded'],'false');
    $('gh-history-detail-file-state').value='removed';$('gh-history-detail-file-state').change();assert.equal($('gh-history-detail-tree-empty').hidden,false);$('gh-history-detail-file-state').value='';$('gh-history-detail-filter').value='';$('gh-history-detail-filter').input();
    run('appendGitHubCommitFile(ghHistoryContext.detail,{path:"large.txt",oldPath:"large.txt",newPath:"large.txt",status:"added",additions:450,deletions:0,patch:"@@ -0,0 +1,450 @@\\n"+"+needle\\n".repeat(450)})');assert.equal(run('ghHistoryContext.detail.fileMap.get("large.txt").rendered'),false);run('updateGitHubCommitSummary()');assert.equal($('gh-history-detail-notice').hidden,false);
    $('gh-history-detail-search').value='needle';$('gh-history-detail-search-form').submit({preventDefault(){}});assert.equal(run('ghHistoryContext.detail.fileMap.get("large.txt").rendered'),true);assert.match($('gh-history-detail-search-status').textContent,/450 matching/);
    $('gh-history-detail-search').value='new';$('gh-history-detail-search-form').submit({preventDefault(){}});const firstRecord=run('ghHistoryContext.detail.fileMap.get("src/new.php")');firstRecord.panel.querySelectorAll('button').find(button=>button.attrs['aria-label']==='Đổi giữa diff hai cột và unified').click({preventDefault(){},stopPropagation(){}});assert.equal(firstRecord.unified,true);assert.equal(firstRecord.panel.querySelectorAll('.gh-commit-unified-line').length,2);
    $('gh-history-detail-toggle-tree').click();assert.equal($('gh-history-detail-sidebar').hidden,true);$('gh-history-detail-toggle-tree').click();assert.equal($('gh-history-detail-sidebar').hidden,false);$('gh-history-detail-wrap').checked=false;$('gh-history-detail-wrap').change();assert.equal($('gh-history-detail-files').classList.contains('gh-commit-nowrap'),true);
    await $('gh-history-detail-copy').click();assert.equal(copied,commits[0].sha);assert.match($('gh-history-detail-copy-status').textContent,/Copied/);
    $('gh-history-detail-back').click();assert.equal($('gh-history-list-pane').hidden,false);
    $('gh-history-author').value='other';await $('gh-history-author').change();assert.equal(new URL('http://localhost'+historyRequests().at(-1)).searchParams.get('author'),'other');assert.equal(new URL('http://localhost'+historyRequests().at(-1)).searchParams.get('page'),'1');
    $('gh-history-time').value='7';await $('gh-history-time').change();assert.match(new URL('http://localhost'+historyRequests().at(-1)).searchParams.get('since'),/^\d{4}-/);
    $('gh-history-time').value='custom';$('gh-history-time').change();$('gh-history-since').value='2026-12-28';$('gh-history-until').value='2026-12-01';const beforeInvalid=historyRequests().length;await $('gh-history-dates').submit({preventDefault(){}});assert.equal(historyRequests().length,beforeInvalid);assert.match($('gh-history-error').textContent,/ngày/);
    $('gh-history-since').value='2026-12-01';$('gh-history-until').value='2026-12-28';await $('gh-history-dates').submit({preventDefault(){}});assert.match(new URL('http://localhost'+historyRequests().at(-1)).searchParams.get('until'),/^2026-12-2/);
    optionFail=true;await $('gh-history-options-retry').click();assert.match($('gh-history-options-warning').textContent,/Options refused/);optionFail=false;
    pending={prefix:'/api/github/commits?',resolvers:[]};$('gh-history-branch').value='main';const oldLoading=$('gh-history-branch').change();const oldResolve=pending.resolvers[0].resolve;pending=null;
    $('gh-history-branch').value='UX/UI-trí';await $('gh-history-branch').change();oldResolve({items:[{...commits[0],sha:'e'.repeat(40),message:'Stale'}],ref:commits[0].sha,hasNext:false});await oldLoading;assert.doesNotMatch($('gh-history-list').textContent,/Stale/);
    pending={prefix:'/api/github/commit?',resolvers:[]};const detailLoading=run('openGitHubHistoryCommit("'+commits[0].sha+'")');$('gh-history-detail-back').click();pending.resolvers[0].resolve({commit:commits[0],files:[],hasNext:false});await detailLoading;assert.equal($('gh-history-detail-pane').hidden,true);pending=null;
    $('gh-history-close').click();assert.equal($('gh-history-page').hidden,true);assert.equal($('gh-repo-detail').classList.contains('gh-history-active'),false);
    pending={prefix:'/api/github/commits?',resolvers:[]};const loading=$('gh-commit-history').click();$('gh-history-close').click();pending.resolvers[0].resolve({items:commits,ref:commits[0].sha,hasNext:false});await loading;assert.equal($('gh-history-list').children.length,0);pending=null;
    await $('gh-commit-history').click();await run('openGitHubHistoryCommit("'+commits[0].sha+'")');await $('gh-history-detail-browse').click();assert.equal(browsed.at(-1).ref,commits[0].sha);assert.equal($('gh-history-page').hidden,true);
    await $('gh-commit-history').click();await run('openGitHubHistoryCommit("'+commits[0].sha+'")');run('appendGitHubCommitFile(ghHistoryContext.detail,{path:"deleted.php",oldPath:"deleted.php",newPath:null,status:"removed",additions:0,deletions:1,patch:null})');await run('browseGitHubCommitFiles("deleted.php")');assert.equal(browsed.at(-1).file,true);assert.equal(browsed.at(-1).ref,commits[1].sha);
    console.log('PASS: Commits full page, date groups, author/time/branch filters, snapshot pagination, literal text, clipboard errors, checks concurrency/permissions, commit metadata/tree/search/lazy split-unified diff/snapshot browsing and stale replies');
})().catch(error=>{console.error(error);process.exitCode=1;});
