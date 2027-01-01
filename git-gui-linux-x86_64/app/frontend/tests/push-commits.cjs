'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
assert.doesNotMatch(fs.readFileSync('frontend/views/github/push/index.php','utf8'), /<details\s+open\b/);
const elements = new Map();
const cleanupTasks = [];
let treeBuilds = 0;
function $(id) {
    if (!elements.has(id)) elements.set(id, {value: '', hidden: false, disabled: false, options: [],
        dataset:{}, classList:{toggle(){}}, setAttribute(){}, checks:[],
        cloneNode(){return {...this,options:[],checks:[]};},
        replaceWith(replacement){elements.set(id,replacement);},
        querySelectorAll(selector) { if(selector==='*')return [...this.options,...this.checks];return id==='gh-push-file-modes' ? modes : this.checks.filter(item=>item.checked); },
        addEventListener(event, fn) { this[event] = fn; },
        replaceChildren(...items) { this.options = items; this.value=items[0]?.value||''; this.checks=items[0]?.checks||[]; },
        appendChild(option) { this.options.push(option); }});
    return elements.get(id);
}
let resolvePreview;
let chosenSource = null;
let pickerError = null;
let previewCwd;
let sentCwd;
let resolveSend = null;
const progressTimers = new Map();
let failSend = false;
let sends = 0;
let sentMessage;
let sentFiles;
const modes=['single','all','multiple'].map(scope=>({dataset:{pushFileScope:scope},classList:{toggle(){}},setAttribute(){},addEventListener(event,fn){this[event]=fn;}}));
let preview = {source:'main', branch:'main', head:'a'.repeat(40), target:'b'.repeat(40), canPush:true,
    commits:[{hash:'a'.repeat(40),message:'Commit from Changes'}], files:['file.txt'], diverged:false};
const context = vm.createContext({ $, URLSearchParams, window:{addEventListener(){}},
    setInterval(fn){const id=Symbol();progressTimers.set(id,fn);return id;},
    clearInterval(id){progressTimers.delete(id);},
    setTimeout(fn){cleanupTasks.push(fn);},
    syncGitHubBranchPickers(){},
    async pickDirectoryPath(){if(pickerError)throw pickerError;return chosenSource;},
    buildFileTree:files=>files, renderRestoreTree:files=>{treeBuilds++;return {remove(){this.removed=true;},checks:files.map(path=>({dataset:{path},checked:false,remove(){this.removed=true;}}))};},
    ghActiveRepo:{owner:'owner',repo:'repo',isOwner:false,canPush:true}, repoCwd:'/local', ghAuthenticated:true,
    Option:function(text, value){ this.textContent=text; this.value=value;this.remove=()=>{this.removed=true;}; }, setStatus(){}, hideMsg(el){el.hidden=true;}, showMsg(el,text){el.hidden=false;el.textContent=text;},
    async api(url, body) {
        if (url === '/api/github/push-preview') {
            previewCwd=body.cwd;
            if (resolvePreview) return new Promise(resolve=>{resolvePreview.resolve=resolve;});
            return {preview:{...preview, branch:body.branch}};
        }
        sends++;
        sentCwd=body.cwd;
        sentMessage=body.message;
        sentFiles=body.files;
        if (failSend) throw Error('Remote changed');
        if (resolveSend) await new Promise(resolve=>{resolveSend.resolve=resolve;});
        return {push:{branch:'main'}};
    },
});
vm.runInContext(fs.readFileSync('frontend/public/github/push/push-commits.js','utf8'),context);
const run = code => vm.runInContext(code,context);
(async()=>{
    await run('refreshGitHubPushStatus()');
    assert.equal($('github-push-btn').disabled,false);
    preview={...preview,canPush:false,commits:[]};
    await run('refreshGitHubPushStatus()');
    assert.equal($('github-push-btn').disabled,false);
    assert.match($('github-push-btn').title,/chọn nhánh khác/);
    $('github-push-btn').click();
    await new Promise(setImmediate);
    assert.equal($('gh-push-panel').hidden,false);
    assert.equal($('gh-push-send').disabled,true);
    preview={...preview,canPush:true,commits:[{hash:'a'.repeat(40),message:'Commit from Changes'}, {hash:'c'.repeat(40),message:'Earlier commit'}]};
    $('gh-detail-branch').options=[{textContent:'feature',value:'feature'}];
    $('github-push-btn').click();
    await new Promise(setImmediate);
    assert.equal($('gh-push-panel').hidden,false);
    assert.equal($('gh-repo-detail').hidden,true);
    assert.equal($('gh-push-messages').value,'Commit from Changes');
    assert.equal($('gh-push-files').textContent,'file.txt');
    assert.doesNotMatch($('gh-push-summary').textContent,/Logic|→/i);
    assert.equal($('gh-push-send').disabled,false);
    assert.equal(treeBuilds,0);assert.equal($('gh-push-single').options.length,0);
    modes[2].click();
    assert.equal(treeBuilds,1);
    assert.equal($('gh-push-tree').hidden,false);
    assert.equal($('gh-push-send').disabled,true);
    $('gh-push-tree').checks[0].checked=true;
    $('gh-push-files-controls').change();
    assert.equal($('gh-push-send').disabled,false);
    modes[0].click();
    assert.equal($('gh-push-single-wrap').hidden,false);
    assert.equal($('gh-push-send').disabled,false);
    modes[1].click();
    assert.deepEqual($('gh-push-branch').options.map(option=>option.value),['feature','main']);
    assert.equal($('gh-push-branch').value,'main');
    $('gh-push-branch').value='feature';
    const changed=$('gh-push-branch').change();
    assert.equal($('gh-push-send').disabled,true);
    await $('gh-push-form').submit({preventDefault(){}});
    assert.equal(sends,0);
    await changed;
    assert.equal($('gh-push-send').disabled,false);
    assert.match($('gh-push-summary').textContent,/feature/);
    $('gh-push-branch').value='main';
    await run('loadGitHubPushPreview()');
    failSend=true;
    await $('gh-push-form').submit({preventDefault(){}});
    assert.match($('gh-push-error').textContent,/Remote changed/);
    assert.equal($('gh-push-result').hidden,true);assert.equal(progressTimers.size,0);
    assert.equal($('gh-push-send').disabled,true);
    failSend=false;
    await run('loadGitHubPushPreview()');
    $('gh-push-messages').value='Edited message';
    resolveSend={};
    const send=$('gh-push-form').submit({preventDefault(){}});
    assert.equal(progressTimers.size,1);assert.match($('gh-push-result').textContent,/Đang xử lý và gửi 1 tệp/);
    for(const tick of progressTimers.values())tick();
    await $('gh-push-form').submit({preventDefault(){}});
    resolveSend.resolve();resolveSend=null;
    await send;
    assert.equal(progressTimers.size,0);
    assert.equal(sends,2);
    assert.equal(sentMessage,'Edited message');
    assert.deepEqual(Array.from(sentFiles),['file.txt']);
    assert.match($('gh-push-result').textContent,/thành công/);
    resolvePreview={};
    const pending=run('loadGitHubPushPreview()');
    run('resetGitHubPush()');
    resolvePreview.resolve({preview});
    await pending;
    assert.equal($('github-push-btn').disabled,true);
    const oldTree=$('gh-push-tree');
    $('gh-push-back').click();
    assert.notEqual($('gh-push-tree'),oldTree);
    while(cleanupTasks.length)cleanupTasks.shift()();
    assert.equal($('gh-push-panel').hidden,true);
    assert.equal($('gh-repo-detail').hidden,false);
    resolvePreview=null;
    context.ghActiveRepo.branch='feature';
    $('github-push-btn').click();
    await new Promise(setImmediate);
    assert.equal($('gh-push-branch').value,'feature');
    assert.match($('gh-push-summary').textContent,/feature/);
    context.repoCwd=null;
    run('refreshGitHubPushStatus()');assert.equal($('github-push-btn').disabled,false);
    $('github-push-btn').click();await new Promise(setImmediate);
    assert.equal($('gh-push-panel').hidden,false);assert.equal($('gh-push-send').disabled,true);
    assert.match($('gh-push-summary').textContent,/Chọn thư mục Git nguồn/);
    await $('gh-push-choose-source').click();assert.equal(run('ghPushCwd'),null);
    pickerError=Error('Picker unavailable');await $('gh-push-choose-source').click();assert.match($('gh-push-error').textContent,/Picker unavailable/);pickerError=null;
    chosenSource='/another-source';await $('gh-push-choose-source').click();
    assert.equal(previewCwd,'/another-source');assert.equal(context.repoCwd,null);assert.equal($('gh-push-source').value,'/another-source');
    assert.equal($('gh-push-send').disabled,false);
    context.repoCwd='/unrelated-open-repo';
    await $('gh-push-form').submit({preventDefault(){}});assert.equal(sentCwd,'/another-source');
    await run('loadGitHubPushPreview()');
    chosenSource='/third-source';await $('gh-push-choose-source').click();assert.equal(previewCwd,'/third-source');
    resolvePreview={};const stale=run('loadGitHubPushPreview()');run('resetGitHubPush()');resolvePreview.resolve({preview});await stale;assert.equal(run('ghPushSnapshot'),null);resolvePreview=null;
    while(cleanupTasks.length)cleanupTasks.shift()();
    preview={...preview,files:Array.from({length:854},(_,index)=>`file-${index}.txt`)};
    const buildsBefore=treeBuilds;
    $('github-push-btn').click();await new Promise(setImmediate);
    assert.equal(treeBuilds,buildsBefore);assert.equal($('gh-push-single').options.length,0);
    modes[2].click();assert.equal(treeBuilds,buildsBefore+1);
    const retiredChecks=$('gh-push-tree').checks;
    assert.equal(retiredChecks.length,854);
    $('gh-push-back').click();assert.equal($('gh-repo-detail').hidden,false);
    assert.equal($('gh-push-tree').checks.length,0);
    assert.equal(retiredChecks.some(item=>item.removed),false);
    cleanupTasks.shift()();
    assert.equal(retiredChecks.filter(item=>item.removed).length,100);
    assert.ok(cleanupTasks.length>0);
    while(cleanupTasks.length)cleanupTasks.shift()();
    assert.equal(retiredChecks.every(item=>item.removed),true);
    context.ghActiveRepo.canPush=false;context.api=async()=>{throw Error('Foreign repo must not load Push');};
    await run('refreshGitHubPushStatus()');$('gh-push-panel').hidden=true;$('github-push-btn').click();assert.equal($('gh-push-panel').hidden,true);
    console.log('PASS: Push readiness, preview, destination edits, stale replies, failures, duplicate submission and navigation');
})().catch(error=>{console.error(error);process.exitCode=1;});
