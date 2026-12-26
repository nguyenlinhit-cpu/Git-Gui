'use strict';

const FULL_HASH_RE = /^[a-f0-9]{40}$|^[a-f0-9]{64}$/i;
let restoreTreeRequest = 0;

function appendRestoreChoice(parent, name, path) {
    const label = document.createElement('label');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    if (path !== undefined) checkbox.dataset.path = path;
    label.append(checkbox, name);
    parent.appendChild(label);
    return checkbox;
}

function renderRestoreTree(node) {
    const list = document.createElement('ul');
    for (const [name, child] of node.dirs) {
        const item = document.createElement('li');
        const children = renderRestoreTree(child);
        const folder = appendRestoreChoice(item, name + '/');
        folder.addEventListener('change', () => {
            for (const checkbox of children.querySelectorAll('input')) {
                checkbox.checked = folder.checked;
            }
        });
        item.addEventListener('change', (event) => {
            if (event.target !== folder && !event.target.checked) {
                folder.checked = false;
            }
        });
        item.appendChild(children);
        list.appendChild(item);
    }
    for (const file of node.files) {
        const item = document.createElement('li');
        appendRestoreChoice(item, file.name, file.path);
        list.appendChild(item);
    }
    return list;
}

async function syncRestoreScope() {
    const request = ++restoreTreeRequest;
    const scope = $('restore-scope').value;
    const tree = $('restore-tree');
    $('restore-file-wrap').hidden = scope !== 'file';
    tree.hidden = scope !== 'files';
    tree.replaceChildren();
    if (tree.hidden || !repoCwd) return;
    hideMsg($('restore-error'));
    tree.textContent = 'Đang tải danh sách tệp…';
    try {
        const { files } = await api('/api/explorer?' + new URLSearchParams({ cwd: repoCwd, tracked: '1' }));
        if (request !== restoreTreeRequest) return;
        if (files.length) tree.replaceChildren(renderRestoreTree(buildFileTree(files)));
        else tree.textContent = 'Repo chưa có tệp được Git theo dõi.';
    } catch (error) {
        if (request !== restoreTreeRequest) return;
        tree.replaceChildren();
        showMsg($('restore-error'), error.message, true);
    }
}

$('restore-scope').addEventListener('change', syncRestoreScope);
$('restore-commit-select').addEventListener('change', () => {
    if ($('restore-commit-select').value) $('restore-hash').value = $('restore-commit-select').value;
});
$('restore-form').addEventListener('submit', (e) => {
    e.preventDefault();
    hideMsg($('restore-error'));
    hideMsg($('restore-result'));
    const scope = $('restore-scope').value;
    const hash = $('restore-hash').value.trim();
    const file = $('restore-file').value.trim();
    if (!FULL_HASH_RE.test(hash)) {
        showMsg($('restore-error'), 'Hash commit đầy đủ không hợp lệ (cần 40 hoặc 64 ký tự hex).', true);
        return;
    }
    if (scope === 'file' && !file) {
        showMsg($('restore-error'), 'Nhập đường dẫn tệp cần khôi phục.', true);
        return;
    }
    const files = Array.from($('restore-tree').querySelectorAll('input[data-path]:checked'), (input) => input.dataset.path);
    if (scope === 'files' && files.length === 0) {
        showMsg($('restore-error'), 'Chọn ít nhất một tệp để khôi phục.', true);
        return;
    }
    pendingRestore = { cwd: repoCwd, scope, hash };
    if (scope === 'file') pendingRestore.file = file;
    if (scope === 'files') pendingRestore.files = files;
    $('rd-cwd').textContent = repoCwd;
    $('rd-scope').textContent = $('restore-scope').selectedOptions[0].textContent;
    $('rd-hash').textContent = hash;
    const review = $('rd-files');
    review.hidden = scope === 'repo';
    review.replaceChildren(...(scope === 'file' ? [file] : files).map((path) => {
        const item = document.createElement('li');
        item.textContent = path;
        return item;
    }));
    $('restore-dialog').showModal();
});
$('rd-cancel').addEventListener('click', () => { pendingRestore = null; $('restore-dialog').close(); });
$('rd-confirm').addEventListener('click', async () => {
    if (!pendingRestore) return;
    $('rd-confirm').disabled = true;
    try {
        await api('/api/restore', pendingRestore);
        pendingRestore = null;
        $('restore-dialog').close();
        showMsg($('restore-result'), 'Đã khôi phục thành công.', false);
        await loadCommitState();
        setStatus('ok', 'Đã khôi phục.');
    } catch (e) {
        $('restore-dialog').close();
        showMsg($('restore-error'), e.message, true);
        setStatus('error', e.message);
    } finally {
        $('rd-confirm').disabled = false;
    }
});
