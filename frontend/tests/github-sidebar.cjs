'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const elements = new Map();
function element(id) {
    if (!elements.has(id)) {
        const classes = new Set();
        elements.set(id, { hidden: true, addEventListener() {}, replaceChildren() {}, setAttribute() {},
            classList: { contains: name => classes.has(name), add: name => classes.add(name),
                remove: name => classes.delete(name), toggle(name, enabled) {
                    if (enabled) classes.add(name); else classes.delete(name);
                } },
        });
    }
    return elements.get(id);
}
const sidebar = element('sidebar');
const context = vm.createContext({ $: element, URLSearchParams, sidebarEl: sidebar, document: {addEventListener() {}},
    hideMsg() {}, api: () => new Promise(() => {}),
    sideTabBtns: [], mainTabsBar: element('main-tabs'), repoCwd: null, lastMainTab: "code",
    loadGitHubStatus: () => Promise.resolve(), switchMainTab() {}, openAnalysisView() {},
});
vm.runInContext(fs.readFileSync('frontend/public/github/manage-github.js', 'utf8'), context);
const app = fs.readFileSync('frontend/public/app.js', 'utf8');
vm.runInContext(app.slice(app.indexOf('function switchSideTab('), app.indexOf('function switchMainTab(')), context);
vm.runInContext('showGitHubReposList()', context);
assert.equal(element('github-account-actions').hidden, false);
assert.equal(element('github-repo-actions').hidden, true);
assert.equal(sidebar.classList.contains('is-hidden'), false);
vm.runInContext("openGitHubRepo('owner', 'repo')", context);
assert.equal(element('github-account-actions').hidden, true);
assert.equal(element('github-repo-actions').hidden, false);
assert.equal(sidebar.classList.contains('is-hidden'), false);
vm.runInContext("switchSideTab('github')", context);
assert.equal(sidebar.classList.contains('is-hidden'), false);
vm.runInContext('showGitHubReposList()', context);
assert.equal(element('github-account-actions').hidden, false);
assert.equal(element('github-repo-actions').hidden, true);
assert.equal(sidebar.classList.contains('is-hidden'), false);
vm.runInContext("switchSideTab('analysis')", context);
assert.equal(sidebar.classList.contains('is-hidden'), true);
vm.runInContext('showGitHubReposList()', context);
assert.equal(sidebar.classList.contains('is-hidden'), true);
vm.runInContext("switchSideTab('github')", context);
assert.equal(sidebar.classList.contains('is-hidden'), false);
vm.runInContext("switchSideTab('explorer')", context);
assert.equal(sidebar.classList.contains('is-hidden'), false);
console.log('PASS: repository detail keeps sidebar visible and tab switching preserves layout');
