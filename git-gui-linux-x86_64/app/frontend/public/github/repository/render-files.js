'use strict';

function formatBytes(size) {
    if (!Number.isFinite(size) || size <= 0) return '';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}


function renderGitHubBreadcrumb(owner, repo, branch, currentPath) {
    const nav = $('gh-detail-breadcrumb');
    if (!currentPath) {
        nav.hidden = true;
        nav.replaceChildren();
        return;
    }
    nav.hidden = false;
    nav.replaceChildren();

    const rootBtn = document.createElement('button');
    rootBtn.type = 'button';
    rootBtn.className = 'gh-crumb-btn';
    rootBtn.textContent = repo;
    rootBtn.addEventListener('click', () => openGitHubRepo(owner, repo, branch, ''));
    nav.appendChild(rootBtn);

    const parts = currentPath.split('/').filter(Boolean);
    parts.forEach((part, index) => {
        const sep = document.createElement('span');
        sep.className = 'muted';
        sep.textContent = '/';
        nav.appendChild(sep);

        const targetPath = parts.slice(0, index + 1).join('/');
        if (index === parts.length - 1) {
            const strong = document.createElement('strong');
            strong.textContent = part;
            nav.appendChild(strong);
        } else {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'gh-crumb-btn';
            btn.textContent = part;
            btn.addEventListener('click', () => openGitHubRepo(owner, repo, branch, targetPath));
            nav.appendChild(btn);
        }
    });
}


function renderGitHubEntries() {
    const ul = $('gh-detail-entries');
    ul.replaceChildren();
    if (!ghActiveRepo) return;

    const { owner, repo, branch, path, entries } = ghActiveRepo;
    const q = ($('gh-detail-file-filter').value || '').trim().toLowerCase();
    const list = q ? entries.filter((e) => e.name.toLowerCase().includes(q)) : entries;

    // Thêm hàng ".." để quay về thư mục cha khi đang đứng sâu bên trong cây thư mục.
    if (path && !q) {
        const parentPath = path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : '';
        const upLi = document.createElement('li');
        upLi.className = 'gh-entry-row';
        upLi.innerHTML = '<span class="muted">📁</span><span class="gh-entry-name">..</span>';
        upLi.addEventListener('click', () => openGitHubRepo(owner, repo, branch, parentPath));
        ul.appendChild(upLi);
    }

    if (list.length === 0) {
        const empty = document.createElement('li');
        empty.className = 'gh-entries-empty muted';
        empty.textContent = entries.length === 0 ? 'Thư mục này chưa có tệp nào.' : 'Không tìm thấy tệp khớp bộ lọc.';
        ul.appendChild(empty);
        return;
    }

    for (const entry of list) {
        const li = document.createElement('li');
        li.className = 'gh-entry-row';

        const ico = document.createElement('img');
        ico.className = 'tree-ico';
        ico.width = 16;
        ico.height = 16;
        ico.alt = '';
        ico.src = 'shared/icons/' + (entry.type === 'dir'
            ? 'default_folder.svg'
            : (typeof fileIconCode === 'function' ? fileIconCode(entry.name) : 'default_file.svg'));

        const nameEl = document.createElement('span');
        nameEl.className = 'gh-entry-name';
        nameEl.textContent = entry.name;

        const sizeEl = document.createElement('span');
        sizeEl.className = 'gh-entry-size';
        sizeEl.textContent = entry.type === 'dir' ? 'Thư mục' : formatBytes(entry.size);

        li.append(ico, nameEl, sizeEl);
        li.addEventListener('click', () => {
            if (entry.type === 'dir') openGitHubRepo(owner, repo, branch, entry.path);
            else openGitHubFile(owner, repo, branch, entry.path);
        });
        ul.appendChild(li);
    }
}


function buildGitHubBranchLabel(repo, branch) {
    const clean = String(branch || '')
        .trim()
        .replace(/[\/\\:*?"<>|\x00-\x1f]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^[ .\t\r\n-]+|[ .\t\r\n-]+$/g, '');
    return `${repo}-${clean || 'branch'}`;
}
