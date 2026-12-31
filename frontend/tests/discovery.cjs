'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
class Element {
    constructor() { this.children=[];this.value='';this.hidden=false;this.disabled=false;this.textContent='';this.attrs={};this.style={};this.classList={add(){},remove(){},contains(){return false;}}; }
    addEventListener(name, fn) { this[name]=fn; }
    setAttribute(name,value) { this.attrs[name]=value; }
    removeAttribute(name) { delete this.attrs[name]; }
    append(...children) { this.children.push(...children); }
    appendChild(child) { this.append(child); }
    replaceChildren(...children) { this.children=children; }
    contains(child) { return child===this || this.children.some(item=>item.contains(child)); }
    scrollIntoView() { this.scrolled=true; }
    focus() { this.focused=true; }
    reset() {}
}
const elements=new Map();
const $=id=>{if(!elements.has(id))elements.set(id,new Element());return elements.get(id);};
const events={};let requests=[];let pendingSearch=null;let pendingProfile=null;let failSearch=false;let failProfile=false;let status=null;
const repo=(name='demo',owner='alice')=>({name,fullName:owner+'/'+name,private:false,defaultBranch:'main',description:'<script>unsafe</script>',stars:1});
let suggestions={repos:[repo()],users:[{login:'alice',type:'User'}],target:null};
let profileResult={user:{login:'alice',name:'<b>Alice</b>',bio:'Profile',publicRepos:31,followers:2,email:'',avatarUrl:'javascript:bad'},repos:[repo()],nextPage:2};
const context=vm.createContext({ $, URLSearchParams, console,
    document:{createElement:()=>new Element(),addEventListener(name,fn){events[name]=fn;}},
    Option: class extends Element {constructor(text,value){super();this.textContent=text;this.value=value;}},
    hideMsg(el){el.hidden=true;el.textContent='';},showMsg(el,message){el.hidden=false;el.textContent=message;},
    setTimeout(){return 1;},clearTimeout(){},clearInterval(){},
    syncGitHubBranchPickers(){},renderGitHubDocuments(){},setStatus(kind,message){status={kind,message};},
    async api(url,body){
        assert.equal(body,undefined);requests.push(url);
        if(url.startsWith('/api/github/discover?')){if(pendingSearch)return new Promise(resolve=>pendingSearch.resolve=resolve);if(failSearch)throw Error('Rate limited');return structuredClone(suggestions);}
        if(url.startsWith('/api/github/profile?')){if(pendingProfile)return new Promise(resolve=>pendingProfile.resolve=resolve);if(failProfile)throw Error('Profile not found');return structuredClone(profileResult);}
        if(url==='/api/github/repos')return {repos:[repo('mine','viewer')]};
        if(url.startsWith('/api/github/repo?'))return {repository:{owner:'alice',name:'demo',defaultBranch:'main'},branch:'main',branches:['main'],entries:[],contributors:[],languages:[]};
        throw Error('Unexpected request: '+url);
    }
});
const run=code=>vm.runInContext(code,context);
run(fs.readFileSync('frontend/public/github/manage-github.js','utf8'));
run(fs.readFileSync('frontend/public/github/discovery/find-github.js','utf8'));
const ev=key=>({key,preventDefault(){this.prevented=true;}});
const search=async(value,submit=false)=>{$('gh-repos-filter').value=value;await run(`searchGitHub(${submit})`);};
(async()=>{
    assert.equal($('gh-discovery-submit').disabled,true);
    run('ghAuthenticated=true;syncGitHubDiscovery();');
    const template=fs.readFileSync('frontend/views/workspace.php','utf8');
    assert.equal((template.match(/id="gh-repos-filter"/g)||[]).length,1);
    assert.ok(!template.includes('gh-repos-list-filter'));
    run("ghRepos=[{name:'mine',fullName:'viewer/mine',private:false}];renderGitHubRepos()");
    $('gh-repos-filter').value='https://github.com/DietrichGebert/ponytail.git';
    $('gh-repos-filter').input();
    assert.equal($('gh-repos-list').children.length,1); // links search GitHub instead of hiding all local repos
    assert.equal($('gh-repos-filter').attrs['aria-expanded'],'false');

    await search('de');
    assert.equal($('gh-discovery-options').children.length,2);
    assert.equal($('gh-discovery-options').children[0].children[1].textContent,'alice/demo');
    assert.equal($('gh-discovery-options').children[0].children[2].textContent,'<script>unsafe</script>');
    $('gh-repos-filter').keydown(ev('ArrowDown'));
    assert.equal($('gh-repos-filter').attrs['aria-activedescendant'],'gh-discovery-option-0');
    assert.equal($('gh-discovery-options').children[0].attrs['aria-selected'],'true');
    const before=requests.length;await search('de');assert.equal(requests.length,before);
    $('gh-repos-filter').keydown(ev('Escape'));assert.equal($('gh-discovery-popup').hidden,true);
    await search('demo',true);
    assert.equal(run('ghActiveRepo.repo'),'demo');
    assert.equal($('gh-repo-detail').hidden,false);
    assert.equal($('gh-detail-error').hidden,true);
    assert.equal($('gh-discovery-popup').hidden,true);
    await search('alice',true);
    assert.equal(run('ghProfile.login'),'alice');
    assert.equal($('gh-profile').hidden,false);
    assert.equal($('gh-profile').children[0].children[0].textContent,'<b>Alice</b>');
    assert.equal($('gh-profile').children.length,1); // unsafe avatar URL excluded
    assert.equal($('gh-repos-list').children.length,1);
    assert.equal($('gh-profile-more').hidden,false);
    profileResult={...profileResult,repos:[repo(),repo('second')],nextPage:null};
    await run("loadGitHubProfile('alice',true)");
    assert.equal(run('ghRepos.length'),2);assert.equal($('gh-profile-more').hidden,true);
    $('gh-repos-filter').value='second';$('gh-repos-filter').input();assert.equal($('gh-repos-list').children.length,1);
    $('gh-repos-filter').value='';$('gh-repos-filter').input();
    $('gh-repos-list').children[0].click();await Promise.resolve();await Promise.resolve();
    $('gh-detail-back').click();assert.equal($('gh-profile').hidden,false);assert.equal(run('ghProfile.login'),'alice');
    suggestions={repos:[repo('alice')],users:[{login:'alice'}],target:null};run('ghSearchCache.clear()');
    const prevProfile=run('ghProfile');await search('alice',true);
    assert.equal(run('ghProfile'),prevProfile);assert.equal($('gh-discovery-popup').hidden,false);assert.equal($('gh-discovery-options').children.length,2);
    events.click({target:new Element()});assert.equal($('gh-discovery-popup').hidden,true);
    failSearch=true;await search('fail');assert.match($('gh-discovery-status').textContent,/Rate limited/);failSearch=false;
    pendingSearch={};const lateSearch=search('old');const resolveSearch=pendingSearch.resolve;pendingSearch=null;
    run('showGitHubReposList()');resolveSearch(suggestions);await lateSearch;assert.equal($('gh-discovery-popup').hidden,true);
    failProfile=true;await run("loadGitHubProfile('missing')");assert.match($('gh-repos-error').textContent,/Profile not found/);assert.equal($('gh-repos-refresh').disabled,false);await $('gh-repos-refresh').click();assert.equal(status.kind,'error');failProfile=false;
    pendingProfile={};const staleProfile=run("loadGitHubProfile('old')");const resolveProfile=pendingProfile.resolve;pendingProfile=null;
    profileResult={...profileResult,user:{...profileResult.user,login:'alice'},repos:[],nextPage:null};
    await run("loadGitHubProfile('alice')");resolveProfile({...profileResult,user:{login:'stale'}});await staleProfile;assert.equal(run('ghProfile.login'),'alice');
    $('gh-profile-back').click();await new Promise(setImmediate);
    assert.equal(run('ghProfile'),null);assert.equal($('gh-profile').hidden,true);assert.equal(run('ghRepos[0].name'),'mine');
    suggestions={repos:[repo()],users:[],target:{kind:'repo'}};await search('https://github.com/alice/demo',true);assert.equal(run('ghActiveRepo.repo'),'demo');
    pendingSearch={};const logoutSearch=search('logout');const finish=pendingSearch.resolve;pendingSearch=null;
    run('ghAuthenticated=false;resetGitHubDiscovery()');finish(suggestions);await logoutSearch;
    assert.equal($('gh-discovery-popup').hidden,true);assert.equal($('gh-discovery-submit').disabled,true);assert.equal(run('ghSearchCache.size'),0);
    const last=requests.length;await search('abc',true);assert.equal(requests.length,last);
    console.log('PASS: GitHub suggestions/direct repo/profile, ambiguous names, keyboard/cache, safe text, pagination/filter/back, errors and stale search/profile/logout responses');
})().catch(error=>{console.error(error);process.exitCode=1;});
