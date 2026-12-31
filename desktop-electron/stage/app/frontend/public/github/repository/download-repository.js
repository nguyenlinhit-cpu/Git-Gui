'use strict';

function setGitHubCodeMenuOpen(open) {
    const menu = $('gh-code-menu');
    const btn = $('gh-detail-code-btn');
    if (!menu || !btn) return;
    menu.hidden = !open;
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}


function parseFilenameFromDisposition(header, fallback) {
    if (typeof header === 'string' && header !== '') {
        // Ưu tiên tên tệp mã hóa UTF-8 (hỗ trợ ký tự tiếng Việt / Unicode).
        const utf8Match = header.match(/filename\*\s*=\s*UTF-8''([^;\r\n]+)/i);
        if (utf8Match && utf8Match[1]) {
            try { return decodeURIComponent(utf8Match[1].trim()); } catch {}
        }
        const plainMatch = header.match(/filename\s*=\s*"([^"]+)"/i);
        if (plainMatch && plainMatch[1]) return plainMatch[1].trim();
    }
    return fallback;
}


function showGitHubCloneSuccess(clone) {
    const box = $('gh-detail-result');
    box.replaceChildren();
    const row = document.createElement('div');
    row.className = 'gh-result-row';

    const text = document.createElement('span');
    text.textContent = `Đã clone nhánh "${clone.branch}" vào: ${clone.path}`;

    const openBtn = document.createElement('button');
    openBtn.type = 'button';
    openBtn.className = 'btn btn-primary';
    openBtn.textContent = 'Mở repo này';
    openBtn.addEventListener('click', () => {
        $('cwd').value = clone.path;
        switchSideTab('explorer');
        loadCheck().catch((e) => setStatus('error', e.message));
    });

    row.append(text, openBtn);
    box.appendChild(row);
    box.style.color = '';
    box.hidden = false;
}


$('gh-detail-code-btn').addEventListener('click', (event) => {
    event.stopPropagation();
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen($('gh-code-menu').hidden);
});

// Bấm chuột ra ngoài menu Code sẽ tự đóng menu.

document.addEventListener('click', (event) => {
    const wrap = $('gh-code-menu-wrap');
    if (wrap && !wrap.contains(event.target)) {
        setGitHubCodeMenuOpen(false);
    }
});

// Nhấn phím Escape ở bất kỳ đâu sẽ đóng menu Code nếu đang mở.

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setGitHubCodeMenuOpen(false);
    }
});


$('gh-code-clone-btn').addEventListener('click', async () => {
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen(false);
    hideMsg($('gh-detail-error'));
    hideMsg($('gh-detail-result'));

    const codeBtn = $('gh-detail-code-btn');
    const cloneBtn = $('gh-code-clone-btn');
    const origText = codeBtn.textContent;
    codeBtn.disabled = true;
    cloneBtn.disabled = true;
    codeBtn.textContent = 'Đang clone…';
    setStatus('busy', `Đang clone nhánh ${ghActiveRepo.branch} vào thư mục Downloads…`);

    try {
        const { clone } = await api('/api/github/clone', {
            owner: ghActiveRepo.owner,
            repo: ghActiveRepo.repo,
            ref: ghActiveRepo.branch,
        });
        showGitHubCloneSuccess(clone);
        setStatus('ok', `Đã clone nhánh ${clone.branch} vào ${clone.path}`);
    } catch (err) {
        showMsg($('gh-detail-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        codeBtn.disabled = false;
        cloneBtn.disabled = false;
        codeBtn.textContent = origText;
    }
});


$('gh-code-zip-btn').addEventListener('click', async () => {
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen(false);
    hideMsg($('gh-detail-error'));

    const codeBtn = $('gh-detail-code-btn');
    const zipBtn = $('gh-code-zip-btn');
    const fallbackName = `${buildGitHubBranchLabel(ghActiveRepo.repo, ghActiveRepo.branch)}.zip`;
    const origText = codeBtn.textContent;
    codeBtn.disabled = true;
    zipBtn.disabled = true;
    codeBtn.textContent = 'Đang tải ZIP…';
    setStatus('busy', `Đang tải ${fallbackName}…`);

    try {
        const params = new URLSearchParams({
            owner: ghActiveRepo.owner,
            repo: ghActiveRepo.repo,
            ref: ghActiveRepo.branch,
        });
        const res = await fetch('/api/github/zip?' + params);
        if (!res.ok) {
            let errMsg = `Không tải được tệp ZIP (HTTP ${res.status}).`;
            try {
                const errJson = await res.json();
                if (errJson && errJson.error) errMsg = errJson.error;
            } catch {}
            throw new Error(errMsg);
        }
        const blob = await res.blob();
        const filename = parseFilenameFromDisposition(res.headers.get('Content-Disposition'), fallbackName);
        // Tạo liên kết tạm trỏ tới Blob trong bộ nhớ để kích hoạt hộp thoại tải tệp của trình duyệt.
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        setStatus('ok', `Đã tải tệp ZIP: ${filename}`);
    } catch (err) {
        showMsg($('gh-detail-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        codeBtn.disabled = false;
        zipBtn.disabled = false;
        codeBtn.textContent = origText;
    }
});
