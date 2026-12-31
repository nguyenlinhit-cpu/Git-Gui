'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const elements = new Map();
const $ = id => {
    if (!elements.has(id)) elements.set(id, {
        hidden: false, value: '', textContent: '', checked: false, options: [],
        addEventListener(event, callback) { this[event] = callback; },
        focus() { this.focused = true; },
        add(option) { this.options.push(option); },
        reset() { this.wasReset = true; },
    });
    return elements.get(id);
};
let calls = [];
let failCreate = false;
let failOptions = false;
let opened;
const context = vm.createContext({ $, Option: function(text, value) { this.text = text; this.value = value; },
    ghAuthenticated: true, ghReposLoaded: true,
    showGitHubReposList() { $('gh-create-panel').hidden = true; $('gh-repo-detail').hidden = true; },
    hideMsg(element) { element.hidden = true; },
    showMsg(element, message) { element.textContent = message; element.hidden = false; },
    setStatus() {}, async loadGitHubRepos() {},
    async openGitHubRepo(owner, name) { opened = {owner, name}; },
    async api(url, payload) {
        calls.push({url, payload});
        if (url.endsWith('repo-options')) {
            if (failOptions) throw Error('Rate limited');
            return {gitignores: ['Node'], licenses: [{key: 'mit', name: 'MIT License'}]};
        }
        if (failCreate) throw Error('name already exists');
        return {repository: {owner: 'owner', name: 'demo'}};
    },
});
vm.runInContext(fs.readFileSync('frontend/public/github/repositories/create-repository.js', 'utf8'), context);
(async () => {
    $('github-login').textContent = '@owner';
    $('github-avatar').hidden = true;
    failOptions = true;
    $('github-create-repo').click();
    await new Promise(setImmediate);
    assert.equal($('gh-create-panel').hidden, false);
    assert.equal($('gh-repos-panel').hidden, true);
    assert.equal($('gh-create-owner').textContent, 'owner');
    assert.equal($('gh-create-name').focused, true);
    assert.equal($('gh-create-options-retry').hidden, false);
    failOptions = false;
    await $('gh-create-options-retry').click();
    assert.equal($('gh-create-gitignore').options[0].value, 'Node');
    assert.equal($('gh-create-license').options[0].value, 'mit');
    $('gh-create-name').value = 'demo';
    $('gh-create-visibility').value = 'private';
    $('gh-create-readme').checked = true;
    $('gh-create-gitignore').value = 'Node';
    $('gh-create-license').value = 'mit';
    $('gh-create-hash').value = 'sha1';
    failCreate = true;
    const event = {preventDefault() {}};
    await $('gh-create-form').submit(event);
    assert.match($('gh-create-error').textContent, /name already exists/);
    assert.equal($('gh-create-form').wasReset, undefined);
    assert.equal($('gh-create-submit').disabled, false);
    failCreate = false;
    const submitting = $('gh-create-form').submit(event);
    await $('gh-create-form').submit(event);
    await submitting;
    assert.deepEqual(opened, {owner: 'owner', name: 'demo'});
    const requests = calls.filter(call => call.url.endsWith('/create'));
    assert.equal(requests.length, 2);
    assert.equal(requests[1].payload.private, true);
    assert.equal(requests[1].payload.readme, true);
    assert.equal($('gh-create-form').wasReset, true);
    context.ghAuthenticated = false;
    await $('gh-create-form').submit(event);
    assert.equal(calls.filter(call => call.url.endsWith('/create')).length, 2);
    console.log('PASS: create form navigation, template retry, errors, duplicate submit, success and authentication');
})().catch(error => { console.error(error); process.exitCode = 1; });
