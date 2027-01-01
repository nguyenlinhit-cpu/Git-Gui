'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function makeElement(id = '', tag = 'div') {
    const listeners = new Map();
    return {
        id,
        tagName: tag.toUpperCase(),
        value: '',
        textContent: '',
        hidden: false,
        disabled: false,
        open: false,
        dataset: {},
        selectedOptions: [{ textContent: 'Toàn bộ repository (repo)' }],
        children: [],
        style: {},
        addEventListener(type, fn) {
            if (!listeners.has(type)) listeners.set(type, []);
            listeners.get(type).push(fn);
        },
        async dispatch(type, ev = {}) {
            const event = { preventDefault() {}, ...ev };
            for (const fn of listeners.get(type) || []) {
                await fn(event);
            }
        },
        querySelectorAll() { return []; },
        replaceChildren(...nodes) { this.children = nodes; },
        appendChild(node) { this.children.push(node); return node; },
        showModal() { this.open = true; },
        close() { this.open = false; },
    };
}

async function runTests() {
    const hash = 'a'.repeat(40);
    const ids = [
        'restore-scope', 'restore-commit-select', 'restore-hash', 'restore-file',
        'restore-file-wrap', 'restore-tree', 'restore-form', 'restore-error',
        'restore-result', 'restore-dialog', 'rd-cwd', 'rd-scope', 'rd-hash',
        'rd-files', 'rd-cancel', 'rd-confirm', 'explorer-error',
        'code-file', 'code-body', 'code-meta', 'code-error',
    ];
    const elements = Object.fromEntries(ids.map((id) => [id, makeElement(id)]));

    const events = [];
    let nextExplorerFiles = ['a.txt', 'restored.txt'];
    let resetCodeCount = 0;

    const sandbox = {
        URLSearchParams,
        document: { createElement: (tag) => makeElement('', tag) },
        $: (id) => elements[id] || null,
        repoCwd: '/tmp/repo',
        pendingRestore: null,
        selectedFile: 'removed.txt',
        currentCodeFile: 'removed.txt',
        explorerFiles: ['a.txt', 'removed.txt'],
        explorerLoadedOnce: true,
        hideMsg: (el) => { el.hidden = true; el.textContent = ''; },
        showMsg: (el, text) => { el.hidden = false; el.textContent = text; },
        setStatus: (kind, msg) => events.push(['status', kind, msg]),
        buildFileTree: () => ({ dirs: new Map(), files: [] }),
        renderExplorer: () => events.push(['renderExplorer', [...sandbox.explorerFiles]]),
        resetCodeEditorState: () => { resetCodeCount += 1; sandbox.currentCodeFile = null; },
        loadCommitState: async () => { events.push(['loadCommitState']); },
        loadExplorerList: async () => {
            sandbox.explorerFiles = [...nextExplorerFiles];
            sandbox.explorerLoadedOnce = true;
            events.push(['loadExplorerList', [...sandbox.explorerFiles]]);
        },
        loadCode: async () => { events.push(['loadCode', elements['code-file'].value]); },
        api: async (url, body) => {
            events.push(['api', url, body]);
            return { ok: true };
        },
    };

    const source = fs.readFileSync(path.join(__dirname, '../public/git/files/restore-files.js'), 'utf8');
    vm.runInNewContext(source, sandbox, { filename: 'restore-files.js' });

    // 1. Khôi phục toàn bộ repo phải tải lại Explorer để hiện lại tệp đã xóa và dọn Code view nếu tệp cũ không còn
    elements['restore-scope'].value = 'repo';
    elements['restore-hash'].value = hash;
    await elements['restore-form'].dispatch('submit');
    assert.equal(elements['restore-dialog'].open, true);
    await elements['rd-confirm'].dispatch('click');

    assert.deepEqual(
        events.filter((e) => e[0] === 'loadCommitState' || e[0] === 'loadExplorerList'),
        [['loadCommitState'], ['loadExplorerList', ['a.txt', 'restored.txt']]]
    );
    assert.equal(sandbox.selectedFile, null);
    assert.equal(resetCodeCount, 1);
    assert.equal(elements['code-file'].value, '');
    assert.equal(elements['restore-result'].textContent, 'Đã khôi phục thành công.');

    // 2. Khôi phục một tệp đang mở trong Code & Blame phải tải lại cả Explorer lẫn Code & Blame
    events.length = 0;
    nextExplorerFiles = ['a.txt', 'restored.txt'];
    sandbox.currentCodeFile = 'a.txt';
    elements['code-file'].value = 'other.txt';
    elements['restore-scope'].value = 'file';
    elements['restore-file'].value = 'a.txt';
    elements['restore-hash'].value = hash;
    await elements['restore-form'].dispatch('submit');
    await elements['rd-confirm'].dispatch('click');

    assert.ok(events.some((e) => e[0] === 'loadExplorerList'));
    assert.deepEqual(events.filter((e) => e[0] === 'loadCode'), [['loadCode', 'a.txt']]);

    console.log('restore-files.cjs: OK');
}

runTests().catch((err) => {
    console.error(err);
    process.exit(1);
});
