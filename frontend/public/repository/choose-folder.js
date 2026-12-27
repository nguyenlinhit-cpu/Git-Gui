'use strict';

const browser = $('browser');
let browseCurrent = null;
let browseParent = null;
let customFolderCallback = null;

async function pickFolderFor(start, triggerBtn, onChosen) {
    const initial = start || '';
    const originalText = triggerBtn ? triggerBtn.textContent : '';
    if (triggerBtn) {
        triggerBtn.disabled = true;
        triggerBtn.textContent = 'Đang mở…';
    }
    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start: initial }),
        });
        let data;
        try {
            data = await res.json();
        } catch {
            if (res.status === 200 || res.status === 404 || res.status === 405) {
                customFolderCallback = onChosen;
                await openWebBrowser(initial);
                return;
            }
            throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
        }
        if (data.ok) {
            if (data.folder) onChosen(data.folder);
            return;
        }
        if (data.unsupported || res.status === 404) {
            customFolderCallback = onChosen;
            await openWebBrowser(initial);
            return;
        }
        setStatus('error', data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
    } catch (e) {
        setStatus('error', e.message);
    } finally {
        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.textContent = originalText;
        }
    }
}

async function browse(path) {
    hideMsg($('browse-error'));
    const data = await api('/api/browse' + (path ? '?path=' + encodeURIComponent(path) : ''));
    const listing = data.browse;
    browseCurrent = listing.path;
    browseParent = listing.parent;
    $('browse-path').textContent = listing.path ?? '(các thư mục được phép)';
    $('browse-up').disabled = listing.path === null;
    $('browse-choose').disabled = listing.path === null;
    const list = $('browse-list');
    list.replaceChildren();
    if (listing.entries.length === 0) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = '(không có thư mục con)';
        list.appendChild(li);
    }
    for (const entry of listing.entries) {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = '📁 ' + entry.name + (entry.isRepository ? '  (repo)' : '');
        btn.addEventListener('click', () => browse(entry.path).catch((e) => showMsg($('browse-error'), e.message, true)));
        li.appendChild(btn);
        list.appendChild(li);
    }
    if (listing.truncated) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = '… còn nữa, chỉ hiện 1000 thư mục đầu.';
        list.appendChild(li);
    }
}

async function openWebBrowser(start) {
    browser.showModal();
    try {
        await browse(start);
    } catch {
        await browse(null).catch((e) => showMsg($('browse-error'), e.message, true));
    }
}

$('browse-open').addEventListener('click', async () => {
    const start = $('cwd').value.trim() || $('init').dataset.cwd || '';
    $('check-submit').disabled = true;
    try {
        await pickFolderFor(start, $('browse-open'), async (folder) => {
            $('cwd').value = folder;
            hideMsg($('init-result'));
            await loadCheck();
        });
    } finally {
        $('check-submit').disabled = false;
    }
});

$('browse-up').addEventListener('click', () => browse(browseParent).catch((e) => showMsg($('browse-error'), e.message, true)));
$('browse-close').addEventListener('click', () => {
    customFolderCallback = null;
    browser.close();
});
$('browse-choose').addEventListener('click', () => {
    if (browseCurrent === null) return;
    const chosen = browseCurrent;
    const cb = customFolderCallback;
    customFolderCallback = null;
    browser.close();
    if (cb) {
        cb(chosen);
        return;
    }
    $('cwd').value = chosen;
    hideMsg($('init-result'));
    loadCheck().catch((e) => {
        setStatus('error', e.message);
        if ($('check-error')) showMsg($('check-error'), e.message, true);
    });
});
