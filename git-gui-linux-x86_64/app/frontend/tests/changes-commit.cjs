'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function makeElement(id, tag = 'div') {
    const listeners = new Map();
    const classes = new Set();
    return {
        id,
        tagName: tag.toUpperCase(),
        textContent: '',
        value: '',
        disabled: false,
        hidden: false,
        checked: false,
        style: {},
        dataset: {},
        children: [],
        classList: {
            add: (...names) => names.forEach((n) => classes.add(n)),
            remove: (...names) => names.forEach((n) => classes.delete(n)),
            toggle: (name, force) => {
                if (force === undefined) {
                    if (classes.has(name)) classes.delete(name);
                    else classes.add(name);
                } else if (force) classes.add(name);
                else classes.delete(name);
            },
            contains: (name) => classes.has(name),
        },
        replaceChildren(...nodes) { this.children = nodes; },
        append(...nodes) { this.children.push(...nodes); },
        appendChild(node) { this.children.push(node); return node; },
        addEventListener(event, fn) {
            if (!listeners.has(event)) listeners.set(event, []);
            listeners.get(event).push(fn);
        },
        async dispatch(event, ev = {}) {
            for (const fn of listeners.get(event) || []) {
                await fn(ev);
            }
        },
        click() {
            return this.dispatch('click', {});
        },
    };
}

async function testDesktopSessionFetchWrapper() {
    const sessionSrc = fs.readFileSync(path.join(__dirname, '../../src-tauri/src/session.js'), 'utf8')
        .replace('__DESKTOP_ORIGIN__', 'http://127.0.0.1:43210')
        .replace('__DESKTOP_TOKEN__', 'secret-desktop-token');

    const calls = [];
    const sandbox = {
        URL,
        Headers,
        Request,
        location: { origin: 'http://127.0.0.1:43210', href: 'http://127.0.0.1:43210/' },
        window: {
            fetch(input, options) {
                calls.push({ input, options });
                return Promise.resolve({ ok: true });
            },
        },
    };
    sandbox.window.window = sandbox.window;
    vm.runInNewContext(sessionSrc, sandbox);

    // 1. POST /api/commit passes URL string + init directly (no double Request construction)
    const payload = JSON.stringify({ cwd: '/repo', message: 'cập nhật' });
    await sandbox.window.fetch('/api/commit', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
    });
    assert.equal(calls.length, 1);
    assert.equal(calls[0].input, '/api/commit');
    assert.equal(calls[0].options.method, 'POST');
    assert.equal(calls[0].options.body, payload);
    assert.equal(calls[0].options.redirect, 'error');
    assert.equal(calls[0].options.headers.get('content-type'), 'application/json');
    assert.equal(calls[0].options.headers.get('x-git-gui-desktop'), 'secret-desktop-token');

    // 2. Non-API or external URL does not receive desktop token
    await sandbox.window.fetch('https://example.com/api/commit', { method: 'POST', body: '{}' });
    assert.equal(calls.length, 2);
    assert.equal(calls[1].input, 'https://example.com/api/commit');
    assert.equal(calls[1].options.headers, undefined);
}

async function testChangesCommitButtonAndFlow() {
    const ids = [
        'group-staged', 'group-unstaged', 'group-untracked', 'group-conflicted',
        'list-staged', 'list-unstaged', 'list-untracked', 'list-conflicted',
        'count-staged', 'count-unstaged', 'count-untracked', 'count-conflicted',
        'badge-changes', 'commit-branch', 'status-branch', 'status-changes',
        'status-staged', 'commit-counts', 'add-all', 'commit', 'commit-hint',
        'commit-message', 'commit-result', 'status-refresh',
        'identity-name', 'identity-email', 'identity-badge', 'identity-status',
        'identity-error', 'identity', 'pick', 'init',
    ];
    const elements = new Map(ids.map((id) => [id, makeElement(id)]));
    elements.get('commit').disabled = true;
    elements.get('commit').textContent = 'Commit';

    const requests = [];
    let staged = ['app.js'];
    const sandbox = {
        $: (id) => elements.get(id),
        document: {
            querySelectorAll: () => [],
            querySelector: () => null,
            createElement: (tag) => makeElement('', tag),
        },
        repoCwd: '/repo',
        stagedCount: 0,
        identityReady: false,
        changesScope: 'all',
        dirtyMap: new Map(),
        selectedFile: null,
        statusSeq: 0,
        repoSeq: 0,
        explorerLoadedOnce: false,
        logLoadedOnce: false,
        setStatus: () => {},
        showMsg: (el, text) => { el.textContent = text; el.hidden = false; },
        hideMsg: (el) => { el.textContent = ''; el.hidden = true; },
        async api(url, body) {
            requests.push({ url, body });
            if (url.startsWith('/api/status')) {
                return { status: { branch: 'Logic-(-vỹ)', staged: [...staged], unstaged: [], untracked: [], conflicted: [] } };
            }
            if (url.startsWith('/api/identity')) {
                return { identity: { name: 'Linh', email: 'linh@gmail.com', configured: true } };
            }
            if (url === '/api/commit') {
                staged = [];
                return { commit: { shortHash: 'abc1234', output: '[Logic-(-vỹ) abc1234] test' } };
            }
            throw new Error('Unexpected URL: ' + url);
        },
    };
    vm.createContext(sandbox);
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../public/git/repository/open-repository.js'), 'utf8'), sandbox);
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../public/git/changes/manage-changes.js'), 'utf8'), sandbox);

    await sandbox.loadCommitState();
    assert.equal(elements.get('commit').textContent, 'Commit');
    assert.equal(elements.get('commit').disabled, true);

    // Unlock via IME compositionend
    elements.get('commit-message').value = 'cập nhật';
    await elements.get('commit-message').dispatch('compositionend');
    assert.equal(elements.get('commit').disabled, false);

    // Click Commit
    await elements.get('commit').click();
    const commitCall = requests.find((r) => r.url === '/api/commit');
    assert.ok(commitCall, 'Expected POST /api/commit');
    assert.deepEqual({ ...commitCall.body }, { cwd: '/repo', message: 'cập nhật' });
    assert.equal(elements.get('commit-message').value, '');
    assert.match(elements.get('commit-result').textContent, /abc1234/);
    assert.equal(elements.get('commit').textContent, 'Commit');
    assert.equal(elements.get('commit').disabled, true);
}

(async () => {
    await testDesktopSessionFetchWrapper();
    await testChangesCommitButtonAndFlow();
    console.log('PASS: desktop session.js POST fetch wrapper, Commit label and Changes commit flow');
})().catch((err) => {
    console.error(err);
    process.exit(1);
});
