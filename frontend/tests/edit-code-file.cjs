'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function makeElement(tag = 'div') {
    const listeners = new Map();
    const el = {
        tagName: tag.toUpperCase(),
        value: '',
        textContent: '',
        innerHTML: '',
        hidden: false,
        disabled: false,
        readOnly: false,
        className: '',
        title: '',
        style: {},
        children: [],
        focused: false,
        selectionStart: 0,
        selectionEnd: 0,
        addEventListener(type, fn) {
            if (!listeners.has(type)) listeners.set(type, []);
            listeners.get(type).push(fn);
        },
        dispatch(type, event = {}) {
            const ev = {
                currentTarget: el,
                preventDefault() { this.defaultPrevented = true; },
                defaultPrevented: false,
                ...event,
            };
            for (const fn of listeners.get(type) || []) fn(ev);
            return ev;
        },
        setAttribute() {},
        appendChild(child) { this.children.push(child); return child; },
        replaceChildren(...items) { this.children = [...items]; },
        insertRow() {
            const row = makeElement('tr');
            row.insertCell = () => {
                const cell = makeElement('td');
                row.children.push(cell);
                return cell;
            };
            this.children.push(row);
            return row;
        },
        focus() { this.focused = true; },
    };
    return el;
}

async function runTests() {
    const elements = {
        'code-form': makeElement('form'),
        'code-file': makeElement('input'),
        'code-meta': makeElement('div'),
        'code-error': makeElement('div'),
        'code-result': makeElement('div'),
        'code-output': makeElement('div'),
        'code-body': makeElement('tbody'),
        'code-editor-wrap': makeElement('div'),
        'code-editor': makeElement('textarea'),
        'code-edit-btn': makeElement('button'),
        'code-save-btn': makeElement('button'),
        'code-cancel-btn': makeElement('button'),
        'code-stage-btn': makeElement('button'),
        'restore-file': makeElement('input'),
    };
    elements['code-error'].hidden = true;
    elements['code-result'].hidden = true;
    elements['code-output'].hidden = true;
    elements['code-editor-wrap'].hidden = true;

    const apiCalls = [];
    let nextSaveError = null;
    let saveResolver = null;
    let commitStateRefreshes = 0;
    let confirmResponse = true;
    const statusLog = [];

    const context = {
        URLSearchParams,
        document: {
            createElement: (tag) => makeElement(tag),
        },
        $: (id) => elements[id] || null,
        repoCwd: '/tmp/demo-repo',
        selectedFile: null,
        codeSeq: 0,
        hideMsg: (el) => { el.hidden = true; el.textContent = ''; },
        showMsg: (el, text) => { el.hidden = false; el.textContent = text; },
        switchMainTab: () => {},
        stageFile: () => {},
        setStatus: (kind, msg) => statusLog.push([kind, msg]),
        confirm: () => confirmResponse,
        loadCommitState: async () => { commitStateRefreshes += 1; },
        highlightCodeLines: (text) => text.split('\n').map((l) => l.replace(/</g, '&lt;')),
        api: async (url, body) => {
            apiCalls.push({ url, body });
            if (url.startsWith('/api/explorer?')) {
                return { code: 'line 1\nline 2\n' };
            }
            if (url === '/api/file/save') {
                if (saveResolver) {
                    await new Promise((resolve) => { saveResolver = resolve; });
                }
                if (nextSaveError) {
                    const err = nextSaveError;
                    nextSaveError = null;
                    throw err;
                }
                return { file: body.file, bytes: body.content.length };
            }
            return { lines: [] };
        },
    };

    const source = fs.readFileSync(path.join(__dirname, '../public/git/files/read-file.js'), 'utf8');
    vm.runInNewContext(source, context, { filename: 'read-file.js' });

    // 1. Mở tệp hiển thị bảng code và hiện nút Chỉnh sửa
    context.openCodeView('src/app.js');
    await new Promise((r) => setImmediate(r));
    assert.equal(elements['code-output'].hidden, false);
    assert.equal(elements['code-edit-btn'].hidden, false);
    assert.equal(elements['code-save-btn'].hidden, true);
    assert.equal(elements['code-editor-wrap'].hidden, true);

    // 2. Bấm Chỉnh sửa -> hiện textarea chứa đúng nội dung, nút Lưu disabled khi chưa đổi
    elements['code-edit-btn'].dispatch('click');
    assert.equal(elements['code-output'].hidden, true);
    assert.equal(elements['code-editor-wrap'].hidden, false);
    assert.equal(elements['code-editor'].value, 'line 1\nline 2\n');
    assert.equal(elements['code-save-btn'].disabled, true);

    // 3. Sửa nội dung -> bật nút Lưu và hiện trạng thái Chưa lưu
    elements['code-editor'].value = 'line 1\nline 2 edited\n';
    elements['code-editor'].dispatch('input');
    assert.equal(elements['code-save-btn'].disabled, false);
    assert.match(elements['code-meta'].textContent, /Chưa lưu/);

    // 4. Lưu lỗi -> giữ nguyên bản nháp trong editor và mở lại nút Lưu
    nextSaveError = new Error('Không có quyền ghi vào tệp này.');
    const ctrlS = elements['code-editor'].dispatch('keydown', { ctrlKey: true, key: 's' });
    assert.equal(ctrlS.defaultPrevented, true);
    await new Promise((r) => setImmediate(r));
    assert.equal(elements['code-editor-wrap'].hidden, false);
    assert.equal(elements['code-editor'].value, 'line 1\nline 2 edited\n');
    assert.equal(elements['code-error'].hidden, false);
    assert.match(elements['code-error'].textContent, /Không có quyền ghi/);
    assert.equal(elements['code-save-btn'].disabled, false);

    // 5. Lưu thành công -> gửi POST /api/file/save, quay lại chế độ xem & làm mới trạng thái Git
    elements['code-save-btn'].dispatch('click');
    await new Promise((r) => setImmediate(r));
    const lastCall = apiCalls[apiCalls.length - 1];
    assert.equal(lastCall.url, '/api/file/save');
    assert.deepEqual({ ...lastCall.body }, {
        cwd: '/tmp/demo-repo',
        file: 'src/app.js',
        content: 'line 1\nline 2 edited\n',
    });
    assert.equal(elements['code-editor-wrap'].hidden, true);
    assert.equal(elements['code-output'].hidden, false);
    assert.equal(elements['code-result'].hidden, false);
    assert.equal(commitStateRefreshes, 1);

    // 6. Đang sửa dở rồi bấm Hủy -> hủy confirm giữ nguyên editor, đồng ý confirm quay về xem
    elements['code-edit-btn'].dispatch('click');
    elements['code-editor'].value = 'unsaved draft';
    elements['code-editor'].dispatch('input');
    confirmResponse = false;
    elements['code-cancel-btn'].dispatch('click');
    assert.equal(elements['code-editor-wrap'].hidden, false);
    assert.equal(elements['code-editor'].value, 'unsaved draft');

    confirmResponse = true;
    elements['code-cancel-btn'].dispatch('click');
    assert.equal(elements['code-editor-wrap'].hidden, true);
    assert.equal(elements['code-output'].hidden, false);

    // 7. Reset khi đổi repo
    elements['code-edit-btn'].dispatch('click');
    context.resetCodeEditorState();
    assert.equal(elements['code-edit-btn'].hidden, true);
    assert.equal(elements['code-editor-wrap'].hidden, true);
    assert.equal(elements['code-editor'].value, '');

    console.log('edit-code-file.cjs: OK');
}

runTests().catch((err) => {
    console.error(err);
    process.exit(1);
});
