'use strict';

const browser = $('browser');
let browseCurrent = null;
let browseParent = null;
let browseCallback = null;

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

async function openWebBrowser(start, onChoose = null) {
    browseCallback = onChoose;
    browser.showModal();
    try {
        await browse(start);
    } catch {
        await browse(null).catch((e) => showMsg($('browse-error'), e.message, true));
    }
}

/**
 * Mở hộp thoại chọn thư mục (ưu tiên hộp thoại hệ điều hành, fallback sang trình duyệt thư mục web)
 * và trả về đường dẫn đã chọn (hoặc null nếu người dùng hủy).
 */
async function pickDirectoryPath(start = '') {
    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start }),
        });
        let data;
        try {
            data = await res.json();
        } catch {
            data = { ok: false, unsupported: true };
        }
        if (data.ok) {
            return data.folder || null;
        }
        if (!data.unsupported && res.status !== 404 && res.status !== 405) {
            throw new Error(data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
        }
    } catch (e) {
        if (e instanceof Error && e.message && !e.message.includes('Failed to fetch')) {
            throw e;
        }
    }

    return new Promise((resolve) => {
        let settled = false;
        const finish = (value) => {
            if (settled) return;
            settled = true;
            browseCallback = null;
            resolve(value);
        };
        const onClose = () => {
            browser.removeEventListener('close', onClose);
            finish(null);
        };
        browser.addEventListener('close', onClose);
        openWebBrowser(start, (chosen) => {
            browser.removeEventListener('close', onClose);
            browser.close();
            finish(chosen);
        });
    });
}

$('browse-open').addEventListener('click', async () => {
    const start = $('cwd').value.trim() || $('init').dataset.cwd || '';
    const originalText = $('browse-open').textContent;
    $('browse-open').disabled = true;
    $('check-submit').disabled = true;
    $('browse-open').textContent = 'Đang mở hộp thoại…';

    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start }),
        });
        let data;
        try {
            data = await res.json();
        } catch {
            if (res.status === 200 || res.status === 404 || res.status === 405) {
                await openWebBrowser(start);
                return;
            }
            throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
        }
        if (data.ok) {
            if (data.folder) {
                $('cwd').value = data.folder;
                hideMsg($('init-result'));
                await loadCheck();
            }
            return;
        }
        if (data.unsupported || res.status === 404) {
            await openWebBrowser(start);
            return;
        }
        setStatus('error', data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
    } catch (e) {
        setStatus('error', e.message);
    } finally {
        $('browse-open').disabled = false;
        $('check-submit').disabled = false;
        $('browse-open').textContent = originalText;
    }
});

$('browse-up').addEventListener('click', () => browse(browseParent).catch((e) => showMsg($('browse-error'), e.message, true)));
$('browse-close').addEventListener('click', () => browser.close());
$('browse-choose').addEventListener('click', () => {
    if (browseCurrent === null) return;
    if (typeof browseCallback === 'function') {
        const cb = browseCallback;
        browseCallback = null;
        cb(browseCurrent);
        return;
    }
    $('cwd').value = browseCurrent;
    browser.close();
    hideMsg($('init-result'));
    loadCheck().catch((e) => {
        setStatus('error', e.message);
        if ($('check-error')) showMsg($('check-error'), e.message, true);
    });
});
