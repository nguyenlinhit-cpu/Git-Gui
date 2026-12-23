'use strict';

const FULL_HASH_RE = /^[a-f0-9]{40}$|^[a-f0-9]{64}$/i;

$('restore-scope').addEventListener('change', () => {
    $('restore-file-wrap').hidden = $('restore-scope').value !== 'file';
});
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
    pendingRestore = scope === 'file' ? { cwd: repoCwd, scope, hash, file } : { cwd: repoCwd, scope, hash };
    $('rd-cwd').textContent = repoCwd;
    $('rd-scope').textContent = scope;
    $('rd-hash').textContent = hash;
    $('rd-file-row').hidden = scope !== 'file';
    $('rd-file').textContent = file;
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
