'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const elements = new Map();
function $(id) {
    if (!elements.has(id)) elements.set(id, {value: '', hidden: false, disabled: false, options: [],
        addEventListener(event, fn) { this[event] = fn; }, replaceChildren() { this.options = []; }, appendChild(option) { this.options.push(option); }});
    return elements.get(id);
}
let resolveStatus;
let failSend = false;
let sends = 0;
let sentMessage;
let preview = {source:'main', branch:'main', head:'a'.repeat(40), target:'b'.repeat(40), canPush:true,
    commits:[{hash:'a'.repeat(40),message:'Commit from Changes'}], files:['file.txt'], diverged:false};
const context = vm.createContext({ $, URLSearchParams, window:{addEventListener(){}},
    ghActiveRepo:{owner:'owner',repo:'repo'}, repoCwd:'/local', ghAuthenticated:true,
    Option:function(text, value){ this.textContent=text; this.value=value; }, setStatus(){}, hideMsg(el){el.hidden=true;}, showMsg(el,text){el.hidden=false;el.textContent=text;},
    async api(url, body) {
        if (url.startsWith('/api/github/push-status')) {
            if (resolveStatus) return new Promise(resolve => {resolveStatus.resolve=resolve;});
            return {preview};
        }
        if (url === '/api/github/push-preview') return {preview:{...preview, branch:body.branch}};
        sends++;
        sentMessage=body.message;
        if (failSend) throw Error('Remote changed');
        return {push:{branch:'main'}};
    },
});
vm.runInContext(fs.readFileSync('frontend/public/github/push-commits.js','utf8'),context);
const run = code => vm.runInContext(code,context);
(async()=>{
    await run('refreshGitHubPushStatus()');
    assert.equal($('github-push-btn').disabled,false);
    preview={...preview,canPush:false,commits:[]};
    await run('refreshGitHubPushStatus()');
    assert.equal($('github-push-btn').disabled,true);
    preview={...preview,canPush:true,commits:[{hash:'a'.repeat(40),message:'Commit from Changes'}, {hash:'c'.repeat(40),message:'Earlier commit'}]};
    $('gh-detail-branch').options=[{textContent:'feature',value:'feature'}];
    $('github-push-btn').click();
    await new Promise(setImmediate);
    assert.equal($('gh-push-panel').hidden,false);
    assert.equal($('gh-repo-detail').hidden,true);
    assert.equal($('gh-push-messages').value,'Commit from Changes');
    assert.equal($('gh-push-files').textContent,'file.txt');
    assert.equal($('gh-push-send').disabled,false);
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
    assert.equal($('gh-push-send').disabled,true);
    failSend=false;
    await run('loadGitHubPushPreview()');
    $('gh-push-messages').value='Edited message';
    const send=$('gh-push-form').submit({preventDefault(){}});
    await $('gh-push-form').submit({preventDefault(){}});
    await send;
    assert.equal(sends,2);
    assert.equal(sentMessage,'Edited message');
    assert.match($('gh-push-result').textContent,/thành công/);
    resolveStatus={};
    const pending=run('refreshGitHubPushStatus()');
    run('resetGitHubPush()');
    resolveStatus.resolve({preview});
    await pending;
    assert.equal($('github-push-btn').disabled,true);
    $('gh-push-back').click();
    assert.equal($('gh-push-panel').hidden,true);
    assert.equal($('gh-repo-detail').hidden,false);
    console.log('PASS: Push readiness, preview, destination edits, stale replies, failures, duplicate submission and navigation');
})().catch(error=>{console.error(error);process.exitCode=1;});
