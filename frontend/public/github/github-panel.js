'use strict';

let ghSeq = 0;
let ghReposCache = [];
let ghLoadedOnce = false;

function setGhPill(el, text, kind = '') {
    el.className = 'gh-pill' + (kind ? ` is-${kind}` : '');
    el.textContent = text;
}

function createGhLink(url, text) {
    if (typeof url === 'string' && (url.startsWith('https://') || url.startsWith('http://'))) {
        const a = document.createElement('a');
        a.className = 'gh-link';
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.textContent = text;
        return a;
    }
    const span = document.createElement('span');
    span.textContent = text;
    return span;
}

function renderGhKv(container, rows) {
    container.replaceChildren();
    for (const [label, value] of rows) {
        const row = document.createElement('div');
        row.className = 'gh-kv-row';
        const k = document.createElement('span');
        k.className = 'muted';
        k.textContent = label;
        const v = document.createElement('span');
        v.className = 'gh-kv-val';
        if (value instanceof Node) v.appendChild(value);
        else v.textContent = value;
        row.append(k, v);
        container.appendChild(row);
    }
}

function renderGhRepoList(repos) {
    const list = $('gh-repo-list');
    const query = ($('gh-repo-filter').value || '').trim().toLowerCase();
    list.replaceChildren();

    const filtered = query === ''
        ? repos
        : repos.filter((r) => r.nameWithOwner.toLowerCase().includes(query) || r.description.toLowerCase().includes(query));

    if (filtered.length === 0) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.style.padding = '8px 4px';
        li.textContent = repos.length === 0 ? 'Chưa có repository nào.' : 'Không khớp từ khóa tìm kiếm.';
        list.appendChild(li);
        return;
    }

    for (const repo of filtered) {
        const li = document.createElement('li');
        li.className = 'gh-repo-item';

        const top = document.createElement('div');
        top.className = 'gh-repo-top';

        const nameLink = createGhLink(repo.url, repo.nameWithOwner);
        const cloneBtn = document.createElement('button');
        cloneBtn.type = 'button';
        cloneBtn.className = 'row-act';
        cloneBtn.textContent = 'Chọn để Clone';
        cloneBtn.addEventListener('click', () => {
            $('gh-clone-repo').value = repo.nameWithOwner;
            $('gh-clone-folder').value = '';
            hideMsg($('gh-clone-ok'));
            hideMsg($('gh-clone-err'));
            $('gh-clone-btn').focus();
        });

        top.append(nameLink, cloneBtn);
        li.appendChild(top);

        const meta = document.createElement('div');
        meta.className = 'gh-repo-meta';
        const visTag = document.createElement('span');
        visTag.className = 'gh-tag';
        visTag.textContent = repo.isPrivate ? 'Private' : 'Public';
        meta.appendChild(visTag);
        if (repo.isFork) {
            const forkTag = document.createElement('span');
            forkTag.className = 'gh-tag';
            forkTag.textContent = 'Fork';
            meta.appendChild(forkTag);
        }
        if (repo.defaultBranch) {
            const brTag = document.createElement('span');
            brTag.className = 'gh-tag';
            brTag.textContent = repo.defaultBranch;
            meta.appendChild(brTag);
        }
        li.appendChild(meta);

        if (repo.description) {
            const desc = document.createElement('div');
            desc.className = 'muted gh-repo-desc';
            desc.textContent = repo.description;
            li.appendChild(desc);
        }

        list.appendChild(li);
    }
}

async function loadGitHubRepos() {
    hideMsg($('gh-repos-error'));
    const btn = $('gh-repos-refresh');
    btn.disabled = true;
    try {
        const data = await api('/api/github/repos?limit=30');
        ghReposCache = data.repos || [];
        renderGhRepoList(ghReposCache);
    } catch (e) {
        ghReposCache = [];
        $('gh-repo-list').replaceChildren();
        showMsg($('gh-repos-error'), e.message, true);
    } finally {
        btn.disabled = false;
    }
}

async function loadRemoteInfo() {
    const syncBox = $('gh-sync-box');
    const publishBox = $('gh-publish-box');
    hideMsg($('gh-sync-ok'));
    hideMsg($('gh-sync-err'));
    hideMsg($('gh-publish-ok'));
    hideMsg($('gh-publish-err'));

    if (repoCwd === null) {
        syncBox.hidden = true;
        publishBox.hidden = true;
        return;
    }

    const { remote } = await api('/api/remote/sync?cwd=' + encodeURIComponent(repoCwd));
    const remotes = remote.remotes || [];
    const select = $('gh-sync-remote');
    select.replaceChildren();

    for (const item of remotes) {
        const opt = document.createElement('option');
        opt.value = item.name;
        opt.textContent = `${item.name} (${item.fetchUrl || item.pushUrl})`;
        select.appendChild(opt);
    }

    if (remote.branch) {
        $('gh-sync-branch').value = remote.branch;
    }

    syncBox.hidden = remotes.length === 0;
    publishBox.hidden = remotes.length > 0;
    if (remotes.length === 0 && !$('gh-publish-name').value) {
        const parts = repoCwd.replace(/[\\/]+$/, '').split(/[\\/]/);
        $('gh-publish-name').value = parts[parts.length - 1] || '';
    }
}

async function loadGitHubPanel() {
    const seq = ++ghSeq;
    ghLoadedOnce = true;

    if (!$('gh-clone-parent').value && Array.isArray(window.allowedRoots) && window.allowedRoots.length > 0) {
        $('gh-clone-parent').value = window.allowedRoots[1] || window.allowedRoots[0];
    }

    const refreshBtn = $('gh-refresh');
    refreshBtn.disabled = true;
    hideMsg($('gh-auth-error'));
    hideMsg($('gh-repo-error'));
    setGhPill($('gh-auth-badge'), 'Đang kiểm tra...');
    setGhPill($('gh-repo-badge'), 'Đang kiểm tra...');

    try {
        const q = repoCwd ? '?cwd=' + encodeURIComponent(repoCwd) : '';
        const { github } = await api('/api/github/check' + q);
        if (seq !== ghSeq) return;

        if (!github.installed) {
            setGhPill($('gh-auth-badge'), 'Chưa cài gh', 'err');
            $('gh-auth-summary').textContent = 'Chưa cài đặt GitHub CLI (gh) trên máy.';
            showMsg($('gh-auth-error'), github.authMessage || 'Hãy cài GitHub CLI (gh).', true);
            setGhPill($('gh-repo-badge'), 'Chưa sẵn sàng', 'warn');
            $('gh-repo-summary').replaceChildren();
            await loadRemoteInfo().catch(() => {});
            return;
        }

        if (!github.authenticated) {
            setGhPill($('gh-auth-badge'), `gh v${github.version} · Chưa đăng nhập`, 'warn');
            $('gh-auth-summary').textContent = 'Chạy lệnh `gh auth login` trong terminal để đăng nhập GitHub.';
            if (github.authMessage) showMsg($('gh-auth-error'), github.authMessage, true);
        } else {
            const acc = github.account ? `@${github.account}` : 'Đã đăng nhập';
            setGhPill($('gh-auth-badge'), `${acc} · gh v${github.version}`, 'ok');
            $('gh-auth-summary').textContent = `Host: ${github.host || 'github.com'} · Giao thức: ${github.protocol || 'https'} · Quyền: ${github.scopes || 'mặc định'}`;
        }

        if (github.repo) {
            setGhPill($('gh-repo-badge'), github.repo.isPrivate ? 'Private' : 'Public', 'ok');
            const flags = [github.repo.isPrivate ? 'Private' : 'Public'];
            if (github.repo.isFork) flags.push('Fork');
            if (github.repo.viewerPermission) flags.push(`Quyền: ${github.repo.viewerPermission}`);
            renderGhKv($('gh-repo-summary'), [
                ['Repository', createGhLink(github.repo.url, github.repo.nameWithOwner)],
                ['Nhánh mặc định', github.repo.defaultBranch || 'main'],
                ['Trạng thái', flags.join(' · ')],
            ]);
        } else {
            setGhPill($('gh-repo-badge'), repoCwd ? 'Chưa gắn GitHub' : 'Chưa mở repo', 'warn');
            $('gh-repo-summary').replaceChildren();
            showMsg($('gh-repo-error'), github.repoError || 'Chưa mở repository Git hợp lệ.', false);
        }

        await loadRemoteInfo();
        if (github.authenticated) {
            await loadGitHubRepos();
        } else {
            ghReposCache = [];
            $('gh-repo-list').replaceChildren();
        }
    } catch (e) {
        if (seq !== ghSeq) return;
        setGhPill($('gh-auth-badge'), 'Lỗi', 'err');
        showMsg($('gh-auth-error'), e.message, true);
    } finally {
        refreshBtn.disabled = false;
    }
}

function syncGitHubPanelState() {
    const view = $('view-github');
    if (view && !view.classList.contains('is-hidden')) {
        loadGitHubPanel();
    } else if (ghLoadedOnce) {
        ghLoadedOnce = false;
    }
}

$('gh-refresh').addEventListener('click', () => loadGitHubPanel());
$('gh-repos-refresh').addEventListener('click', () => loadGitHubRepos());
$('gh-repo-filter').addEventListener('input', () => renderGhRepoList(ghReposCache));

$('gh-clone-pick').addEventListener('click', () => {
    const start = $('gh-clone-parent').value.trim() || (window.allowedRoots?.[0] ?? '');
    pickFolderFor(start, $('gh-clone-pick'), (folder) => {
        $('gh-clone-parent').value = folder;
    });
});

$('gh-clone-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    hideMsg($('gh-clone-ok'));
    hideMsg($('gh-clone-err'));
    const btn = $('gh-clone-btn');
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Đang clone…';
    setStatus('busy', 'Đang clone repository từ GitHub…');

    try {
        const { clone } = await api('/api/github/clone', {
            repo: $('gh-clone-repo').value.trim(),
            parentDir: $('gh-clone-parent').value.trim(),
            folderName: $('gh-clone-folder').value.trim() || null,
        });
        showMsg($('gh-clone-ok'), `Đã clone về ${clone.path}`);
        $('cwd').value = clone.path;
        await loadCheck();
        switchSideTab('explorer');
        setStatus('ok', `Đã clone & mở repo: ${clone.path}`);
    } catch (err) {
        showMsg($('gh-clone-err'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
});

$('gh-publish-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (repoCwd === null) return;
    hideMsg($('gh-publish-ok'));
    hideMsg($('gh-publish-err'));
    const btn = $('gh-publish-btn');
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Đang tạo…';
    setStatus('busy', 'Đang tạo repository trên GitHub…');

    try {
        const { publish } = await api('/api/github/publish', {
            cwd: repoCwd,
            name: $('gh-publish-name').value.trim(),
            visibility: $('gh-publish-vis').value,
            push: $('gh-publish-push').checked,
        });
        showMsg($('gh-publish-ok'), publish.output || `Đã tạo ${publish.name} (${publish.visibility}).`);
        await loadGitHubPanel();
        setStatus('ok', `Đã đăng repo lên GitHub: ${publish.name}`);
    } catch (err) {
        showMsg($('gh-publish-err'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = orig;
    }
});

document.querySelectorAll('[data-sync-action]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        if (repoCwd === null) return;
        const action = btn.dataset.syncAction;
        hideMsg($('gh-sync-ok'));
        hideMsg($('gh-sync-err'));

        const allSyncBtns = document.querySelectorAll('[data-sync-action]');
        allSyncBtns.forEach((b) => { b.disabled = true; });
        setStatus('busy', `Đang chạy git ${action}…`);

        try {
            const { sync } = await api('/api/remote/sync', {
                cwd: repoCwd,
                action,
                remote: $('gh-sync-remote').value || 'origin',
                branch: $('gh-sync-branch').value.trim() || null,
                setUpstream: $('gh-sync-upstream').checked,
            });
            showMsg($('gh-sync-ok'), sync.output || `Đã ${action} thành công (${sync.remote}).`);
            await loadCheck();
            setStatus('ok', `git ${action} thành công (${sync.remote}).`);
        } catch (err) {
            showMsg($('gh-sync-err'), err.message, true);
            setStatus('error', err.message);
        } finally {
            allSyncBtns.forEach((b) => { b.disabled = false; });
        }
    });
});
