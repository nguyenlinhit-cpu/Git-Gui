'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const elements = new Map();
function $(id) {
    if (!elements.has(id)) elements.set(id, {value: '', hidden: false, disabled: false, options: [],
        addEventListener(event, fn) { this[event] = fn; }, replaceChildren() {}, appendChild() {}});
    return elements.get(id);
}
let resolveStatus;
let failSend = false;
let sends = 0;
let preview = {source:'main', branch:'main', head:'a'.repeat(40), target:'b'.repeat(40), canPush:true,
    commits:[{hash:'a'.repeat(40),message:'Commit from Changes'}], files:['file.txt'], diverged:false};
const context = vm.createContext({ $, URLSearchParams, window:{addEventListener(){}},
    ghActiveRepo:{owner:'owner',repo:'repo'}, repoCwd:'/local', ghAuthenticated:true,
    Option:function(){}, setStatus(){}, hideMsg(el){el.hidden=true;}, showMsg(el,text){el.hidden=false;el.textContent=text;},
    async api(url) {
        if (url.startsWith('/api/github/push-status')) {
            if (resolveStatus) return new Promise(resolve => {resolveStatus.resolve=resolve;});
            return {preview};
        }
        if (url === '/api/github/push-preview') return {preview};
        sends++;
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
    preview={...preview,canPush:true,commits:[{hash:'a'.repeat(40),message:'Commit from Changes'}]};
    $('github-push-btn').click();
    await new Promise(setImmediate);
    assert.equal($('gh-push-panel').hidden,false);
    assert.equal($('gh-repo-detail').hidden,true);
    assert.match($('gh-push-messages').value,/Commit from Changes/);
    assert.equal($('gh-push-files').textContent,'file.txt');
    assert.equal($('gh-push-send').disabled,false);
    $('gh-push-branch').value='feature';
    $('gh-push-branch').input();
    assert.equal($('gh-push-send').disabled,true);
    await $('gh-push-form').submit({preventDefault(){}});
    assert.equal(sends,0);
    $('gh-push-branch').value='main';
    await run('loadGitHubPushPreview()');
    failSend=true;
    await $('gh-push-form').submit({preventDefault(){}});
    assert.match($('gh-push-error').textContent,/Remote changed/);
    assert.equal($('gh-push-send').disabled,true);
    failSend=false;
    await run('loadGitHubPushPreview()');
    const send=$('gh-push-form').submit({preventDefault(){}});
    await $('gh-push-form').submit({preventDefault(){}});
    await send;
    assert.equal(sends,2);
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
