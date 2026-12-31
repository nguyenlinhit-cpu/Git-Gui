'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
class Element {
    constructor(){this.children=[];this.attrs={};this.value='';this.textContent='';this.hidden=false;this.disabled=false;this.open=false;}
    addEventListener(event,fn){this[event]=fn;}
    setAttribute(name,value){this.attrs[name]=value;}
    appendChild(item){this.children.push(item);}
    replaceChildren(...items){this.children=items;if(items[0]?.value!==undefined)this.value=items[0].value;}
    showModal(){this.open=true;}
    close(){this.open=false;}
    focus(){this.focused=true;}
}
const elements=new Map();
const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
let state={branches:[{name:'main',protected:true},{name:'feature/Trí',protected:false}],defaultBranch:'main',canWrite:true,canAdmin:true};
let writes=[];
let fail='';
let failLoad=false;
let resolveLoad;
const context=vm.createContext({$,document:{createElement:()=>new Element()},URLSearchParams,
    Option:function(name,value){this.textContent=name;this.value=value;},
    ghAuthenticated:true,ghActiveRepo:{owner:'owner',repo:'repo',branch:'feature/Trí'},
    syncGitHubBranchPickers(){},resetGitHubPush(){},setStatus(){},
    hideMsg(element){element.hidden=true;element.textContent='';},
    showMsg(element,text){element.hidden=false;element.textContent=text;},
    openGitHubRepo(owner,repo,branch){context.viewed={owner,repo,branch};},
    async api(url,body){
        if(url.startsWith('/api/github/branches?')) {
            if(failLoad)throw Error('Network unavailable');
            if(resolveLoad)return new Promise(resolve=>{resolveLoad.resolve=resolve;});
            return {...state,branches:state.branches.map(branch=>({...branch}))};
        }
        writes.push({url,body});
        if(fail)throw Error(fail);
        if(url.endsWith('/create')){state.branches.push({name:body.name,protected:false});return {branch:{name:body.name}};}
        if(url.endsWith('/rename')){state.branches.find(branch=>branch.name===body.name).name=body.newName;return {branch:{oldName:body.name,name:body.newName}};}
        if(url.endsWith('/delete')){state.branches=state.branches.filter(branch=>branch.name!==body.name);return {branch:{name:body.name,defaultBranch:state.defaultBranch}};}
        if(url.endsWith('/default')){state.defaultBranch=body.name;return {branch:{name:body.name,changed:true}};}
        if(url.endsWith('/merge'))return {branch:{source:body.source,target:body.target,merged:true}};
        throw Error('Unexpected API');
    },
});
const picker=fs.readFileSync('frontend/public/github/branches/branch-picker.js','utf8');
vm.runInContext(picker.slice(picker.indexOf('function branchSearchText('),picker.indexOf('function createGitHubBranchPicker(')),context);
vm.runInContext(fs.readFileSync('frontend/public/github/branches/manage-branches.js','utf8'),context);
const event={preventDefault(){}};
const tick=()=>new Promise(setImmediate);
const row=name=>$('gh-branches-list').children.find(item=>item.children[0]?.textContent===name);
const actions=name=>row(name).children.find(item=>item.className==='gh-branch-row-actions').children;
(async()=>{
    $('github-branch-btn').click();await tick();
    assert.equal($('gh-branches-panel').hidden,false);
    assert.equal($('gh-repo-detail').hidden,true);
    assert.equal($('gh-branch-show-create').disabled,false);
    assert.equal(actions('main')[1].disabled,true);
    $('gh-branches-filter').value='tri';$('gh-branches-filter').input();
    assert.equal($('gh-branches-list').children.length,1);
    assert.equal($('gh-branches-list').children[0].children[0].textContent,'feature/Trí');
    $('gh-branches-filter').value='';$('gh-branches-filter').input();
    $('gh-branch-show-create').click();
    assert.equal($('gh-branch-create-form').hidden,false);
    $('gh-branch-new-name').value='new/nhánh';$('gh-branch-create-source').value='main';
    $('gh-branch-create-form').submit(event);await tick();
    assert.equal(writes[0].body.name,'new/nhánh');
    assert.ok(row('new/nhánh'));
    const beforeDefault=writes.length;
    actions('new/nhánh')[2].click();
    assert.match($('gh-branch-dialog-message').textContent,/“new\/nhánh”.*“main”/);
    assert.equal(writes.length,beforeDefault);
    $('gh-branch-dialog-cancel').click();
    assert.equal(writes.length,beforeDefault);
    actions('new/nhánh')[2].click();$('gh-branch-confirm-form').submit(event);await tick();
    assert.equal(state.defaultBranch,'new/nhánh');
    assert.equal(actions('new/nhánh')[2].disabled,true);
    assert.equal(actions('new/nhánh')[1].disabled,true);
    assert.equal(actions('main')[2].disabled,false);
    assert.equal(row('new/nhánh').children[1].textContent,'Mặc định');
    actions('main')[2].click();$('gh-branch-confirm-form').submit(event);await tick();
    assert.equal(state.defaultBranch,'main');
    const beforeMerge=writes.length;
    $('gh-branch-merge-source').value='new/nhánh';$('gh-branch-merge-target').value='main';
    $('gh-branch-merge-form').submit(event);
    assert.equal(writes.length,beforeMerge);
    assert.match($('gh-branch-dialog-message').textContent,/“new\/nhánh” vào “main”/);
    assert.equal($('gh-branch-dialog').open,true);
    fail='Merge conflict';$('gh-branch-confirm-form').submit(event);await tick();
    assert.equal($('gh-branch-dialog').open,true);
    assert.match($('gh-branch-dialog-error').textContent,/Merge conflict/);
    assert.equal($('gh-branch-dialog-confirm').disabled,false);
    fail='';$('gh-branch-confirm-form').submit(event);await tick();
    assert.equal($('gh-branch-dialog').open,false);
    assert.match($('gh-branches-result').textContent,/new\/nhánh → main/);
    actions('feature/Trí')[0].click();
    $('gh-branch-rename-name').value='renamed/Trí';
    const before=writes.length;
    $('gh-branch-confirm-form').submit(event);$('gh-branch-confirm-form').submit(event);await tick();
    assert.equal(writes.length,before+1);
    assert.ok(row('renamed/Trí'));
    assert.equal(context.ghActiveRepo.branch,'renamed/Trí');
    actions('renamed/Trí')[1].click();
    const deleteBefore=writes.length;
    $('gh-branch-dialog-cancel').click();await tick();
    assert.equal(writes.length,deleteBefore);
    actions('renamed/Trí')[1].click();$('gh-branch-confirm-form').submit(event);await tick();
    assert.equal(context.ghActiveRepo.branch,'main');
    assert.equal(row('renamed/Trí'),undefined);
    $('gh-branches-back').click();
    assert.equal(context.viewed.branch,'main');
    state.canWrite=false;state.canAdmin=false;
    await vm.runInContext('loadGitHubBranches()',context);
    assert.equal($('gh-branch-show-create').disabled,true);
    assert.equal(actions('new/nhánh')[2].disabled,true);
    const deniedBefore=writes.length;
    $('gh-branch-create-form').submit(event);await tick();
    assert.equal(writes.length,deniedBefore);
    failLoad=true;
    await vm.runInContext('loadGitHubBranches()',context);
    vm.runInContext('renderGitHubBranchList()',context);
    assert.match($('gh-branches-summary').textContent,/Không tải được/);
    assert.match($('gh-branches-error').textContent,/Network unavailable/);
    assert.equal($('gh-branches-list').children.length,0);
    failLoad=false;
    resolveLoad={};
    const pending=vm.runInContext('loadGitHubBranches()',context);
    vm.runInContext('resetGitHubBranches()',context);
    resolveLoad.resolve(state);await pending;
    assert.equal($('gh-branches-panel').hidden,true);
    context.ghActiveRepo.isOwner=false;$('gh-branches-panel').hidden=true;$('github-branch-btn').click();assert.equal($('gh-branches-panel').hidden,true);
    console.log('PASS: branch view, filter, create, directional merge confirmation/error, rename, delete confirmation/cancel, duplicate submit, permissions and stale responses');
})().catch(error=>{console.error(error);process.exitCode=1;});
