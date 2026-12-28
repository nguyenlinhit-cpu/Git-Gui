'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const vm=require('node:vm');
class Element {
    constructor(){this.children=[];this.hidden=false;this.disabled=false;this.value='';this.textContent='';this.attrs={};this.checked=false;this.style={};this.classList={add(){},remove(){}};}
    addEventListener(event,fn){this[event]=fn;}
    append(...items){this.children.push(...items);}
    appendChild(item){this.append(item);}
    replaceChildren(...items){this.children=items;if(items[0]?.value!==undefined)this.value=items[0].value;}
    setAttribute(key,value){this.attrs[key]=value;}
    focus(){this.focused=true;}
}
const elements=new Map();const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
let writes=[];let reads=[];let timers=new Map();let nextTimer=1;let failOptions=false;let failCreate=false;let failStatus=false;let pendingCreate=null;let pendingOptions=null;let pendingStatus=null;let ready=false;let warning=null;let existing=false;
const options={owners:[{login:'viewer',type:'User'},{login:'team',type:'Organization'}],source:{owner:'source',name:'project',description:'<script>unsafe</script>',defaultBranch:'main',private:false},warning:null};
const target={id:20,owner:'viewer',name:'copy',defaultBranch:'main'};
const context=vm.createContext({$,URLSearchParams,console,
    Option:class extends Element{constructor(text,value){super();this.textContent=text;this.value=value;}},
    document:{createElement:()=>new Element(),addEventListener(){}},
    setTimeout(fn){const id=nextTimer++;timers.set(id,fn);return id;},clearTimeout(id){timers.delete(id);},clearInterval(){},
    hideMsg(el){el.hidden=true;el.textContent='';},showMsg(el,text){el.hidden=false;el.textContent=text;},
    syncGitHubBranchPickers(){},renderGitHubDocuments(){},
    async api(url,body){
        if(body){writes.push({url,body});if(pendingCreate)await new Promise(resolve=>pendingCreate.resolve=resolve);if(failCreate)throw Error('GitHub denied fork');return {repository:structuredClone(target),existing,warning};}
        reads.push(url);
        if(url.startsWith('/api/github/fork-options?')){if(pendingOptions)await new Promise(resolve=>pendingOptions.resolve=resolve);if(failOptions)throw Error('Options failed');return structuredClone(options);}
        if(url.startsWith('/api/github/forks/status?')){if(pendingStatus)await new Promise(resolve=>pendingStatus.resolve=resolve);if(failStatus)throw Error('Status failed');return {repository:structuredClone(target),ready};}
        if(url.startsWith('/api/github/repo?')){const query=new URLSearchParams(url.split('?')[1]);return {repository:{owner:query.get('owner'),name:query.get('repo'),canPush:query.get('owner')==='collaborator',isOwner:query.get('owner')==='viewer',canFork:query.get('owner')!=='viewer'},branch:'main',branches:['main'],entries:[],contributors:[],languages:[]};}
        throw Error('Unexpected request: '+url);
    }
});
const run=code=>vm.runInContext(code,context);const ev={preventDefault(){}};
run(fs.readFileSync('frontend/public/github/manage-github.js','utf8'));
run(fs.readFileSync('frontend/public/github/forks/create-fork.js','utf8'));
const foreign=()=>run("ghAuthenticated=true;ghActiveRepo={owner:'source',repo:'project',branch:'main',isOwner:false,canFork:true};syncGitHubRepoActions(ghActiveRepo)");
(async()=>{
    foreign();
    for(const id of ['github-push-btn','github-branch-btn','github-manage-wrap'])assert.equal($(id).hidden,true);
    assert.equal($('github-issue-btn').disabled,false);assert.equal($('github-fork-btn').hidden,false);
    run('syncGitHubRepoActions({...ghActiveRepo,isOwner:true,canPush:true})');
    for(const id of ['github-push-btn','github-branch-btn','github-manage-wrap'])assert.equal($(id).hidden,false);
    assert.equal($('github-fork-btn').hidden,true);
    run('syncGitHubRepoActions({...ghActiveRepo,canPush:true})');
    assert.equal($('github-push-btn').hidden,false);
    assert.equal($('github-branch-btn').hidden,true);assert.equal($('github-manage-wrap').hidden,true);
    run('syncGitHubRepoActions(null)');assert.equal($('github-fork-btn').hidden,true);assert.equal($('github-issue-btn').disabled,true);
    await run("openGitHubRepo('collaborator','shared')");
    assert.equal(run('ghActiveRepo.canPush'),true);assert.equal(run('ghActiveRepo.isOwner'),false);assert.equal($('github-push-btn').hidden,false);
    foreign();failOptions=true;await $('github-fork-btn').click();assert.match($('gh-fork-error').textContent,/Options failed/);assert.equal($('gh-fork-submit').disabled,true);
    failOptions=false;await $('gh-fork-options-retry').click();assert.equal($('gh-fork-owner').children.length,2);assert.equal($('gh-fork-default-only').checked,true);assert.equal($('gh-fork-description').value,'<script>unsafe</script>');
    $('gh-fork-name').value='copy';$('gh-fork-description').value='Changed';failCreate=true;
    await $('gh-fork-form').submit(ev);assert.match($('gh-fork-error').textContent,/GitHub denied/);assert.equal($('gh-fork-name').value,'copy');assert.equal($('gh-fork-submit').disabled,false);
    failCreate=false;pendingCreate={};const before=writes.length;const creating=$('gh-fork-form').submit(ev);await $('gh-fork-form').submit(ev);assert.equal(writes.length,before+1);assert.equal($('gh-fork-back').disabled,true);pendingCreate.resolve();await creating;pendingCreate=null;
    assert.equal($('gh-fork-submit').hidden,true);assert.equal($('gh-fork-fields').disabled,true);assert.equal(timers.size,1);assert.match($('gh-fork-progress').textContent,/đang chuẩn bị/);
    assert.deepEqual(JSON.parse(JSON.stringify(writes.at(-1).body)),{owner:'source',repo:'project',destination:'viewer',name:'copy',description:'Changed',defaultBranchOnly:true});
    const acceptedWrites=writes.length;await $('gh-fork-form').submit(ev);assert.equal(writes.length,acceptedWrites);
    failStatus=true;await $('gh-fork-check').click();assert.match($('gh-fork-error').textContent,/đã được nhận/);assert.equal($('gh-fork-check').hidden,false);failStatus=false;
    run('ghForkContext.attempts=19');await run('checkGitHubFork(ghForkContext)');assert.equal($('gh-fork-check').hidden,false);assert.match($('gh-fork-progress').textContent,/không cần tạo lại/);
    ready=true;await $('gh-fork-check').click();assert.equal(run('ghActiveRepo.owner'),'viewer');assert.equal($('gh-fork-panel').hidden,true);assert.equal($('github-fork-btn').hidden,true);assert.equal($('github-manage-wrap').hidden,false);assert.equal(timers.size,0);
    foreign();await $('github-fork-btn').click();warning='Fork đã tạo, mô tả chưa cập nhật';ready=true;existing=true;await $('gh-fork-form').submit(ev);assert.equal($('gh-fork-open').hidden,false);assert.equal($('gh-fork-warning').textContent,warning);assert.equal(run('ghActiveRepo.owner'),'source');await $('gh-fork-open').click();assert.equal(run('ghActiveRepo.owner'),'viewer');
    warning=null;existing=false;foreign();pendingOptions={};const lateOptions=$('github-fork-btn').click();run('showGitHubReposList()');pendingOptions.resolve();await lateOptions;pendingOptions=null;assert.equal($('gh-fork-panel').hidden,true);assert.equal(run('ghForkContext'),null);
    foreign();await $('github-fork-btn').click();ready=false;pendingCreate={};const lateCreate=$('gh-fork-form').submit(ev);run('showGitHubReposList()');const beforeLateReads=reads.length;pendingCreate.resolve();await lateCreate;pendingCreate=null;assert.equal(reads.length,beforeLateReads);assert.equal($('gh-fork-panel').hidden,true);
    foreign();await $('github-fork-btn').click();await $('gh-fork-form').submit(ev);pendingStatus={};const lateStatus=$('gh-fork-check').click();run('showGitHubReposList()');pendingStatus.resolve();await lateStatus;pendingStatus=null;assert.equal($('gh-repos-panel').hidden,false);assert.equal(timers.size,0);
    foreign();run('ghActiveRepo.canFork=false;syncGitHubRepoActions(ghActiveRepo)');const beforeDenied=reads.length;await $('github-fork-btn').click();assert.equal(reads.length,beforeDenied);assert.equal($('github-fork-btn').disabled,true);
    run('ghAuthenticated=false;ghActiveRepo=null;syncGitHubRepoActions(null)');await $('github-fork-btn').click();assert.equal(reads.length,beforeDenied);
    console.log('PASS: foreign repository only Issue/Fork, owner controls, fork options/retry/drafts, duplicate guards, pending/status/retry, existing fork/description warning, ready navigation and stale requests');
})().catch(error=>{console.error(error);process.exitCode=1;});
