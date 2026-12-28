'use strict';
const assert=require('node:assert/strict');const fs=require('node:fs');const vm=require('node:vm');
class Element {
    constructor(){this.children=[];this.hidden=false;this.disabled=false;this.open=false;this.value='';this.textContent='';this.attrs={};}
    addEventListener(name,fn){if(name==='close')this.onclose=fn;else this[name]=fn;}
    setAttribute(name,value){this.attrs[name]=value;}
    append(...items){this.children.push(...items);}
    appendChild(item){this.append(item);}
    replaceChildren(...items){this.children=items;}
    showModal(){this.open=true;}
    close(){this.open=false;this.onclose?.();}
    focus(){this.focused=true;}
    contains(target){return target===this||this.children.includes(target);}
}
const elements=new Map();const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
const documentEvents={};let writes=[];let failWrite=false;let failRead=false;let pendingRead=null;let pendingWrite=null;let canManage=true;let archived=false;let reads=0;
let members=[{login:'owner',role:'Admin',canRemove:false},{login:'viewer',role:'Admin',canRemove:false},{login:'other',role:'Write',canRemove:true}];
let invitations=[{id:11,login:'pending-user',role:'Write'},{id:12,login:'',role:'Unknown'}];
const context=vm.createContext({$,URLSearchParams,document:{createElement:()=>new Element(),addEventListener(name,fn){documentEvents[name]=fn;}},ghAuthenticated:true,ghActiveRepo:{owner:'owner',repo:'repo',branch:'main'},
    branchSearchText:value=>value.toLowerCase(),hideMsg(el){el.hidden=true;el.textContent='';},showMsg(el,text){el.hidden=false;el.textContent=text;},resetGitHubHistory(){},resetGitHubIssues(){},resetGitHubBranches(){},resetGitHubPush(){},openGitHubRepo(){},
    async api(url,body){
        if(url.startsWith('/api/github/collaborators?')){reads++;if(pendingRead)return new Promise(resolve=>{pendingRead.resolve=resolve;});if(failRead)throw Error('Admin required');return {members:[...members],invitations:[...invitations],canManage,archived};}
        writes.push({url,body});if(failWrite)throw Error('Server refused');if(pendingWrite)await new Promise(resolve=>{pendingWrite.resolve=resolve;});
        if(url.endsWith('/add')){const login=body.username.replace(/^@/,'');invitations.push({id:50,login,role:'Write'});return {collaborator:{login,state:'pending'}};}
        if(url.endsWith('/remove')){members=members.filter(member=>member.login!==body.username);return {login:body.username};}
        if(url.endsWith('/invitations/cancel')){invitations=invitations.filter(item=>item.id!==body.id);return {id:body.id};}
        throw Error('Unexpected collaborators request');
    }
});
vm.runInContext(fs.readFileSync('frontend/public/github/collaborators/manage-collaborators.js','utf8'),context);
const run=code=>vm.runInContext(code,context);const event={preventDefault(){}};
(async()=>{
    $('github-manage-menu').hidden=true;$('github-manage-btn').click();assert.equal($('github-manage-menu').hidden,false);assert.equal($('github-collaborators-btn').focused,true);documentEvents.click({target:new Element()});assert.equal($('github-manage-menu').hidden,true);
    await $('github-collaborators-btn').click();assert.equal($('gh-collaborators-panel').hidden,false);assert.equal($('gh-repo-detail').hidden,true);assert.equal($('gh-collaborators-members').children.length,3);assert.equal($('gh-collaborators-members').children[0].children[2].disabled,true);
    $('gh-collaborators-filter').value='other';$('gh-collaborators-filter').input();assert.equal($('gh-collaborators-members').children.length,1);$('gh-collaborators-filter').value='';$('gh-collaborators-filter').input();
    $('gh-collaborators-username').value='new-user';failWrite=true;await $('gh-collaborators-add-form').submit(event);assert.equal($('gh-collaborators-username').value,'new-user');assert.match($('gh-collaborators-error').textContent,/Server refused/);
    failWrite=false;const before=writes.length;const adding=$('gh-collaborators-add-form').submit(event);$('gh-collaborators-add-form').submit(event);await adding;assert.equal(writes.length,before+1);assert.equal($('gh-collaborators-username').value,'');assert.match($('gh-collaborators-result').textContent,/chờ chấp nhận/);assert.equal($('gh-collaborators-invitations').children.length,3);
    $('gh-collaborators-members').children[2].children[2].click();assert.equal($('gh-collaborators-confirm').open,true);assert.match($('gh-collaborators-confirm-message').textContent,/owner\/repo/);const beforeCancel=writes.length;$('gh-collaborators-confirm-cancel').click();assert.equal(writes.length,beforeCancel);
    $('gh-collaborators-members').children[2].children[2].click();failWrite=true;await $('gh-collaborators-confirm-form').submit(event);assert.equal($('gh-collaborators-confirm').open,true);assert.match($('gh-collaborators-confirm-error').textContent,/Server refused/);assert.equal(members.length,3);
    failWrite=false;await $('gh-collaborators-confirm-form').submit(event);assert.equal(members.length,2);assert.equal(writes.at(-1).body.username,'other');assert.equal($('gh-collaborators-confirm').open,false);
    $('gh-collaborators-invitations').children[0].children[2].click();pendingWrite={};const canceling=$('gh-collaborators-confirm-form').submit(event);const cancelBefore=writes.length;$('gh-collaborators-confirm-form').submit(event);assert.equal(writes.length,cancelBefore);let prevented=false;$('gh-collaborators-confirm').cancel({preventDefault(){prevented=true;}});assert.equal(prevented,true);pendingWrite.resolve();await canceling;pendingWrite=null;assert.equal(writes.at(-1).body.id,11);assert.equal(invitations.length,2);
    archived=true;canManage=false;await $('gh-collaborators-refresh').click();assert.equal($('gh-collaborators-add').disabled,true);assert.match($('gh-collaborators-status').textContent,/archived/);const beforeReadonly=writes.length;await $('gh-collaborators-add-form').submit(event);assert.equal(writes.length,beforeReadonly);
    archived=false;canManage=true;failRead=true;await $('gh-collaborators-refresh').click();assert.equal($('gh-collaborators-add').disabled,true);assert.match($('gh-collaborators-error').textContent,/Admin required/);failRead=false;await $('gh-collaborators-refresh').click();assert.equal($('gh-collaborators-add').disabled,false);
    pendingRead={};const oldRead=$('gh-collaborators-refresh').click();const resolveOld=pendingRead.resolve;pendingRead=null;run('resetGitHubCollaborators()');context.ghActiveRepo={owner:'next',repo:'new',branch:'main'};await $('github-collaborators-btn').click();resolveOld({members:[{login:'stale',role:'Write'}],invitations:[],canManage:true});await oldRead;assert.equal($('gh-collaborators-repo').textContent,'next/new');assert.equal($('gh-collaborators-members').children.length,2);
    pendingWrite={};$('gh-collaborators-username').value='late-user';const late=$('gh-collaborators-add-form').submit(event);run('resetGitHubCollaborators()');pendingWrite.resolve();await late;assert.equal($('gh-collaborators-panel').hidden,true);assert.equal(writes.at(-1).body.owner,'next');pendingWrite=null;
    const beforeForeign=reads;context.ghActiveRepo.isOwner=false;await $('github-collaborators-btn').click();assert.equal(reads,beforeForeign);
    const beforeLoggedOut=reads;context.ghAuthenticated=false;await $('github-collaborators-btn').click();assert.equal(reads,beforeLoggedOut);
    console.log('PASS: Manage menu, collaborators permissions/filter, invite errors/draft/duplicate submit, remove confirmation/cancel, pending cancellation, archived state and stale navigation');
})().catch(error=>{console.error(error);process.exitCode=1;});
