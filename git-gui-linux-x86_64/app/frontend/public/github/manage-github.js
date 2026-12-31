'use strict';

let ghPollTimer = null;
let ghCountdownTimer = null;
let ghPendingExpiresAt = 0;
let ghPollIntervalSec = 5;
let ghEditingClientId = false;
let ghAuthenticated = false;
let ghRepos = [];
let ghReposLoaded = false;
let ghReposSeq = 0;
let ghProfile = null;
let ghActiveRepo = null; // { owner, repo, branch, path, cloneUrl, htmlUrl, entries }
let ghDetailSeq = 0;

const GH_LANG_COLORS = {
    PHP: '#4F5D95',
    JavaScript: '#f1e05a',
    TypeScript: '#3178c6',
    HTML: '#e34c26',
    CSS: '#563d7c',
    SCSS: '#c6538c',
    Nix: '#7e7eff',
    Dockerfile: '#384d54',
    Shell: '#89e051',
    Python: '#3572A5',
    Rust: '#dea584',
    Go: '#00ADD8',
    Java: '#b07219',
    'C#': '#178600',
    'C++': '#f34b7d',
    C: '#555555',
    Ruby: '#701516',
    Vue: '#41b883',
    Svelte: '#ff3e00',
    SQL: '#e38c00',
    PowerShell: '#012456',
};

function stopGitHubPolling() {
    if (ghPollTimer !== null) {
        clearTimeout(ghPollTimer);
        ghPollTimer = null;
    }
    if (ghCountdownTimer !== null) {
        clearInterval(ghCountdownTimer);
        ghCountdownTimer = null;
    }
}

function updateDeviceCountdown() {
    const statusEl = $('github-device-status');
    if (!statusEl || !ghPendingExpiresAt) return;
    const left = Math.max(0, Math.ceil((ghPendingExpiresAt - Date.now()) / 1000));
    const min = String(Math.floor(left / 60)).padStart(2, '0');
    const sec = String(left % 60).padStart(2, '0');
    statusEl.textContent = left > 0
        ? `Đang chờ bạn xác nhận trên trình duyệt… (còn ${min}:${sec})`
        : 'Mã xác nhận đã hết hạn.';
}

function showPendingDevice(device) {
    $('github-device-form').hidden = true;
    $('github-device-box').hidden = false;
    $('github-device-code').textContent = device.userCode;
    const link = $('github-device-link');
    const safeUrl = /^https:\/\//i.test(device.verificationUri || '')
        ? device.verificationUri
        : 'https://github.com/login/device';
    link.href = safeUrl;

    ghPollIntervalSec = Math.max(5, Number(device.interval) || 5);
    ghPendingExpiresAt = device.expiresAt ? Date.parse(device.expiresAt) : (Date.now() + 900_000);
    updateDeviceCountdown();
    if (ghCountdownTimer !== null) clearInterval(ghCountdownTimer);
    ghCountdownTimer = setInterval(updateDeviceCountdown, 1000);
    scheduleDevicePoll(ghPollIntervalSec);
}

function hidePendingDevice() {
    stopGitHubPolling();
    ghPendingExpiresAt = 0;
    $('github-device-box').hidden = true;
    $('github-device-form').hidden = false;
}

function scheduleDevicePoll(delaySec) {
    if (ghPollTimer !== null) clearTimeout(ghPollTimer);
    ghPollTimer = setTimeout(runDevicePoll, Math.max(5, delaySec) * 1000);
}

async function runDevicePoll() {
    ghPollTimer = null;
    if ($('github-device-box').hidden) return;
    try {
        const data = await api('/api/github/device/poll', {});
        if (data.status === 'authorized' && data.github) {
            hidePendingDevice();
            renderGitHubState(data.github);
            await finishGitHubLoginUi(data.github);
            return;
        }
        ghPollIntervalSec = Math.max(5, Number(data.interval) || ghPollIntervalSec);
        if (data.expiresAt) ghPendingExpiresAt = Date.parse(data.expiresAt);
        scheduleDevicePoll(ghPollIntervalSec);
    } catch (err) {
        hidePendingDevice();
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    }
}

async function finishGitHubLoginUi(github) {
    let message = `Đã đăng nhập GitHub với tài khoản @${github.user.login}.`;
    if (github.identitySynced) {
        message += ' Đã đồng bộ tên và email vào Git config.';
        await loadIdentity().catch(() => {});
        if (repoCwd !== null) await loadCommitState().catch(() => {});
    } else if (github.identityHint) {
        message += '\n' + github.identityHint;
    }
    showMsg($('github-result'), message, false);
    setStatus('ok', `Đã đăng nhập GitHub (@${github.user.login}).`);
    await loadGitHubRepos(true);
}

function renderGitHubRepos() {
    const listEl = $('gh-repos-list');
    const emptyEl = $('gh-repos-empty');
    const summaryEl = $('gh-repos-summary');
    const filterInput = $('gh-repos-filter');
    const visSelect = $('gh-repos-visibility');
    const refreshBtn = $('gh-repos-refresh');
    if (!listEl || !emptyEl) return;

    if (refreshBtn) refreshBtn.disabled = !ghAuthenticated;
    if (filterInput) filterInput.disabled = !ghAuthenticated;
    if (visSelect) visSelect.disabled = !ghAuthenticated;

    if (!ghAuthenticated) {
        listEl.replaceChildren();
        listEl.hidden = true;
        emptyEl.hidden = false;
        $('gh-repos-empty-title').textContent = 'Chưa đăng nhập GitHub';
        $('gh-repos-empty-desc').textContent = 'Hãy đăng nhập tài khoản GitHub ở bảng bên trái để liệt kê repository của bạn và repository được cấp quyền cộng tác.';
        if (summaryEl) summaryEl.textContent = 'Đăng nhập GitHub ở cột bên trái để xem danh sách repository.';
        return;
    }

    const query = (filterInput?.value || '').trim().toLowerCase();
    const q = query.includes('/') || query.startsWith('@') ? '' : query;
    const vis = visSelect?.value || 'all';
    const filtered = ghRepos.filter((r) => {
        if (vis === 'public' && r.private) return false;
        if (vis === 'private' && !r.private) return false;
        if (!q) return true;
        return r.name.toLowerCase().includes(q)
            || r.fullName.toLowerCase().includes(q)
            || (r.description && r.description.toLowerCase().includes(q))
            || (r.language && r.language.toLowerCase().includes(q));
    });

    if (summaryEl) {
        summaryEl.textContent = q || vis !== 'all'
            ? `Hiển thị ${filtered.length} / ${ghRepos.length} repository`
            : (ghProfile ? `Đã tải ${ghRepos.length} repository công khai` : `Tổng cộng ${ghRepos.length} repository có quyền truy cập`);
    }

    listEl.replaceChildren();
    if (filtered.length === 0) {
        listEl.hidden = true;
        emptyEl.hidden = false;
        $('gh-repos-empty-title').textContent = ghRepos.length === 0 ? 'Chưa có repository nào' : 'Không tìm thấy repository phù hợp';
        $('gh-repos-empty-desc').textContent = ghRepos.length === 0
            ? (ghProfile ? 'Không có repository công khai để hiển thị.' : 'Chưa có repository được GitHub cho phép truy cập.')
            : 'Thử đổi từ khóa tìm kiếm hoặc bộ lọc Public/Private.';
        return;
    }

    emptyEl.hidden = true;
    listEl.hidden = false;

    for (const repo of filtered) {
        const li = document.createElement('li');
        li.className = 'gh-repo-card';
        const [ownerName, repoName] = repo.fullName.includes('/')
            ? repo.fullName.split('/', 2)
            : ['', repo.name];
        const openDetail = () => {
            if (ownerName && repoName) openGitHubRepo(ownerName, repoName, repo.defaultBranch || null, '');
        };
        li.addEventListener('click', openDetail);

        const top = document.createElement('div');
        top.className = 'gh-repo-top';
        const titleBtn = document.createElement('button');
        titleBtn.type = 'button';
        titleBtn.className = 'gh-repo-name';
        titleBtn.textContent = repo.name;
        titleBtn.addEventListener('click', (ev) => { ev.stopPropagation(); openDetail(); });
        const badge = document.createElement('span');
        badge.className = 'gh-repo-badge' + (repo.private ? ' is-private' : '');
        badge.textContent = repo.private ? 'Private' : 'Public';
        top.append(titleBtn, badge);
        if (repo.fork) {
            const forkBadge = document.createElement('span');
            forkBadge.className = 'gh-repo-badge';
            forkBadge.textContent = 'Fork';
            top.appendChild(forkBadge);
        }
        li.appendChild(top);

        if (repo.description) {
            const desc = document.createElement('p');
            desc.className = 'gh-repo-desc';
            desc.textContent = repo.description;
            li.appendChild(desc);
        }

        const meta = document.createElement('div');
        meta.className = 'gh-repo-meta';
        const parts = [];
        if (repo.language) parts.push(repo.language);
        if (repo.defaultBranch) parts.push('branch: ' + repo.defaultBranch);
        if (repo.stars > 0) parts.push('★ ' + repo.stars);
        if (repo.updatedAt) parts.push('Cập nhật: ' + new Date(repo.updatedAt).toLocaleDateString('vi-VN'));
        for (const text of parts) {
            const span = document.createElement('span');
            span.textContent = text;
            meta.appendChild(span);
        }
        li.appendChild(meta);
        listEl.appendChild(li);
    }
}

function formatBytes(size) {
    if (!Number.isFinite(size) || size <= 0) return '';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

function showGitHubReposList() {
    if (typeof resetGitHubFork === 'function') resetGitHubFork();
    if (typeof syncGitHubRepoActions === 'function') syncGitHubRepoActions(null);
    if (typeof closeGitHubSuggestions === 'function') closeGitHubSuggestions();
    if(typeof resetGitHubCollaborators==='function')resetGitHubCollaborators();
    $('github-manage-btn').disabled=true;
    if(typeof resetGitHubHistory==='function')resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    $('github-issue-btn').disabled = true;
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    $('github-branch-btn').disabled = true;
    $('gh-push-panel').hidden = true;
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('github-account-actions').hidden = false;
    $('github-repo-actions').hidden = true;
    $('gh-create-panel').hidden = true;
    ghActiveRepo = null;
    ghDetailSeq++;
    $('gh-repo-detail').hidden = true;
    $('gh-repos-panel').hidden = false;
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
        ico.src = 'files/icons/' + (entry.type === 'dir'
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

function setGitHubCodeMenuOpen(open) {
    const menu = $('gh-code-menu');
    const btn = $('gh-detail-code-btn');
    if (!menu || !btn) return;
    menu.hidden = !open;
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}

function parseFilenameFromDisposition(header, fallback) {
    if (typeof header === 'string' && header !== '') {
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

async function openGitHubRepo(owner, repo, ref = null, path = '') {
    if (typeof resetGitHubFork === 'function') resetGitHubFork();
    if (typeof syncGitHubRepoActions === 'function') syncGitHubRepoActions(null);
    if (typeof closeGitHubSuggestions === 'function') closeGitHubSuggestions();
    ghReposSeq++;
    if(typeof resetGitHubCollaborators==='function')resetGitHubCollaborators();
    $('github-manage-btn').disabled=true;
    if(typeof resetGitHubHistory==='function')resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    $('github-issue-btn').disabled = true;
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    $('github-branch-btn').disabled = true;
    $('gh-push-panel').hidden = true;
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    ghActiveRepo = null;
    $('gh-commit-history').disabled=true;
    $('github-account-actions').hidden = true;
    $('github-repo-actions').hidden = false;
    $('gh-create-panel').hidden = true;
    const seq = ++ghDetailSeq;
    setGitHubCodeMenuOpen(false);
    $('gh-repos-panel').hidden = true;
    $('gh-repo-detail').hidden = false;
    $('gh-detail-files-box').hidden = false;
    $('gh-detail-file-viewer').hidden = true;
    $('gh-detail-readme-card').hidden = true;
    $('gh-detail-loading').hidden = false;
    $('gh-detail-entries').replaceChildren();
    $('gh-detail-file-filter').value = '';
    hideMsg($('gh-detail-error'));
    hideMsg($('gh-detail-result'));
    $('gh-detail-name').textContent = repo;

    const params = new URLSearchParams({ owner, repo });
    if (ref) params.set('ref', ref);
    if (path) params.set('path', path);

    try {
        const data = await api('/api/github/repo?' + params);
        if (seq !== ghDetailSeq) return;

        $('gh-commit-history').disabled=false;
        const info = data.repository;
        ghActiveRepo = {
            owner: info.owner,
            repo: info.name,
            branch: data.branch,
            path: data.path || '',
            cloneUrl: info.cloneUrl,
            htmlUrl: info.htmlUrl,
            entries: Array.isArray(data.entries) ? data.entries : [],
            isOwner: info.isOwner === true,
            canPush: info.canPush === true,
            canFork: info.canFork !== false,
        };
        $('github-manage-btn').disabled = false;
        $('github-branch-btn').disabled = false;
        $('github-issue-btn').disabled = false;
        if (typeof syncGitHubRepoActions === 'function') syncGitHubRepoActions(ghActiveRepo);
        if (typeof refreshGitHubPushStatus === 'function') refreshGitHubPushStatus();

        // Header
        const avatar = $('gh-detail-avatar');
        if (info.ownerAvatar && /^https:\/\//i.test(info.ownerAvatar)) {
            avatar.src = info.ownerAvatar;
            avatar.hidden = false;
        } else {
            avatar.hidden = true;
        }
        $('gh-detail-name').textContent = info.name;
        const vis = $('gh-detail-vis');
        vis.textContent = info.private ? 'Private' : 'Public';
        vis.className = 'gh-repo-badge' + (info.private ? ' is-private' : '');
        $('gh-pill-watch').textContent = String(info.watchers ?? 0);
        $('gh-pill-fork').textContent = String(info.forks ?? 0);
        $('gh-pill-star').textContent = String(info.stars ?? 0);
        // Branch select & counts
        const branchSel = $('gh-detail-branch');
        branchSel.replaceChildren();
        const branches = Array.isArray(data.branches) && data.branches.length > 0 ? data.branches : [data.branch];
        for (const b of branches) branchSel.appendChild(new Option(b, b));
        branchSel.value = data.branch;
        syncGitHubBranchPickers();
        $('gh-detail-branches-count').textContent = `${branches.length} Branches`;
        $('gh-detail-tags-count').textContent = `${data.tagsCount ?? 0} Tags`;
        $('gh-code-branch').textContent = data.branch;
        $('gh-code-zip-name').textContent = `${buildGitHubBranchLabel(info.name, data.branch)}.zip`;

        // Latest commit bar
        const commit = data.latestCommit;
        const commitBar = $('gh-detail-commit');
        if (commit) {
            commitBar.hidden = false;
            const cAvatar = $('gh-commit-avatar');
            if (commit.authorAvatar && /^https:\/\//i.test(commit.authorAvatar)) {
                cAvatar.src = commit.authorAvatar;
                cAvatar.hidden = false;
            } else {
                cAvatar.hidden = true;
            }
            $('gh-commit-author').textContent = commit.author || info.owner;
            $('gh-commit-msg').textContent = commit.message || '';
            $('gh-commit-sha').textContent = commit.shortSha || '';
            $('gh-commit-date').textContent = commit.date ? new Date(commit.date).toLocaleDateString('vi-VN') : '';
        } else {
            commitBar.hidden = true;
        }

        // Breadcrumb & entries
        renderGitHubBreadcrumb(info.owner, info.name, data.branch, data.path || '');
        $('gh-detail-loading').hidden = true;
        renderGitHubEntries();

        renderGitHubDocuments(data);

        // Right sidebar: About
        $('gh-about-desc').textContent = info.description || 'Chưa có mô tả cho repository này.';
        $('gh-about-readme-row').hidden = !data.readme;
        $('gh-about-license-row').hidden = !info.license;
        $('gh-about-license').textContent = info.license || '';
        $('gh-about-stars').textContent = String(info.stars ?? 0);
        $('gh-about-watching').textContent = String(info.watchers ?? 0);
        $('gh-about-forks').textContent = String(info.forks ?? 0);

        // Contributors
        const contribList = $('gh-about-contributors');
        contribList.replaceChildren();
        const contribs = Array.isArray(data.contributors) ? data.contributors : [];
        $('gh-contrib-count').textContent = String(contribs.length);
        if (contribs.length === 0) {
            const li = document.createElement('li');
            li.className = 'muted';
            li.textContent = 'Chưa có dữ liệu đóng góp.';
            contribList.appendChild(li);
        } else {
            for (const c of contribs) {
                const li = document.createElement('li');
                li.className = 'gh-contrib-item';
                if (c.avatarUrl && /^https:\/\//i.test(c.avatarUrl)) {
                    const img = document.createElement('img');
                    img.className = 'gh-mini-avatar';
                    img.src = c.avatarUrl;
                    img.alt = '';
                    li.appendChild(img);
                }
                const name = document.createElement('span');
                name.textContent = c.login;
                li.appendChild(name);
                contribList.appendChild(li);
            }
        }

        // Languages stacked bar & legend
        const langs = Array.isArray(data.languages) ? data.languages : [];
        const langBlock = $('gh-lang-block');
        const langBar = $('gh-lang-bar');
        const langList = $('gh-lang-list');
        langBar.replaceChildren();
        langList.replaceChildren();
        if (langs.length === 0) {
            langBlock.hidden = true;
        } else {
            langBlock.hidden = false;
            for (const lang of langs) {
                const color = (lang.color && /^#[0-9a-f]{3,8}$/i.test(lang.color))
                    ? lang.color
                    : (GH_LANG_COLORS[lang.name] || '#8b949e');
                const seg = document.createElement('span');
                seg.className = 'gh-lang-seg';
                seg.style.width = `${lang.percent}%`;
                seg.style.background = color;
                seg.title = `${lang.name} ${lang.percent}%`;
                langBar.appendChild(seg);

                const item = document.createElement('li');
                item.className = 'gh-lang-item';
                const dot = document.createElement('span');
                dot.className = 'gh-lang-dot';
                dot.style.background = color;
                const label = document.createElement('strong');
                label.textContent = lang.name;
                const pct = document.createElement('span');
                pct.className = 'muted';
                pct.textContent = `${lang.percent}%`;
                item.append(dot, label, pct);
                langList.appendChild(item);
            }
        }
    } catch (err) {
        if (seq !== ghDetailSeq) return;
        $('gh-detail-loading').hidden = true;
        showMsg($('gh-detail-error'), err.message, true);
    }
}

async function openGitHubFile(owner, repo, branch, filePath) {
    const seq = ++ghDetailSeq;
    hideMsg($('gh-detail-error'));
    $('gh-detail-files-box').hidden = true;
    $('gh-detail-readme-card').hidden = true;
    $('gh-detail-file-viewer').hidden = false;
    $('gh-file-title').textContent = filePath;
    $('gh-file-meta').textContent = 'Đang tải…';
    $('gh-file-content-wrap').replaceChildren();
    renderGitHubBreadcrumb(owner, repo, branch, filePath);

    try {
        const params = new URLSearchParams({ owner, repo, path: filePath, ref: branch });
        const { file } = await api('/api/github/file?' + params);
        if (seq !== ghDetailSeq) return;

        $('gh-file-title').textContent = file.name;
        const wrap = $('gh-file-content-wrap');
        if (file.isBinary) {
            $('gh-file-meta').textContent = `${formatBytes(file.size)} · Tệp nhị phân`;
            const note = document.createElement('div');
            note.className = 'gh-entries-empty muted';
            note.textContent = 'Tệp nhị phân không hỗ trợ hiển thị mã nguồn trực tiếp.';
            wrap.replaceChildren(note);
            return;
        }

        const text = String(file.content ?? '');
        const lines = text === '' ? [] : (text.match(/[^\n]*\n|[^\n]+$/g) ?? []);
        $('gh-file-meta').textContent = `${lines.length} dòng · ${formatBytes(file.size)}`;
        const highlighted = typeof highlightCodeLines === 'function' ? highlightCodeLines(text, file.path) : null;

        const table = document.createElement('table');
        table.className = 'code-table';
        const tbody = document.createElement('tbody');
        lines.forEach((line, idx) => {
            const tr = tbody.insertRow();
            const ln = tr.insertCell();
            ln.className = 'ln';
            ln.textContent = String(idx + 1);
            const codeCell = tr.insertCell();
            if (highlighted) codeCell.innerHTML = highlighted[idx];
            else codeCell.textContent = line;
        });
        table.appendChild(tbody);
        wrap.replaceChildren(table);
    } catch (err) {
        if (seq !== ghDetailSeq) return;
        $('gh-file-meta').textContent = '';
        showMsg($('gh-detail-error'), err.message, true);
    }
}

async function loadGitHubRepos(force = false) {
    if (ghAuthenticated && ghProfile) return loadGitHubProfile(ghProfile.login);
    if (!ghAuthenticated) {
        ghRepos = [];
        ghReposLoaded = false;
        hideMsg($('gh-repos-error'));
        renderGitHubRepos();
        return;
    }
    if (ghReposLoaded && !force) {
        renderGitHubRepos();
        return;
    }

    const seq = ++ghReposSeq;
    hideMsg($('gh-repos-error'));
    const summaryEl = $('gh-repos-summary');
    if (summaryEl) summaryEl.textContent = 'Đang tải danh sách repository từ GitHub…';
    const refreshBtn = $('gh-repos-refresh');
    if (refreshBtn) refreshBtn.disabled = true;

    try {
        const { repos } = await api('/api/github/repos');
        if (seq !== ghReposSeq) return;
        ghRepos = Array.isArray(repos) ? repos : [];
        ghReposLoaded = true;
        renderGitHubRepos();
    } catch (err) {
        if (seq !== ghReposSeq) return;
        ghRepos = [];
        ghReposLoaded = false;
        $('gh-repos-list').hidden = true;
        $('gh-repos-empty').hidden = true;
        if (summaryEl) summaryEl.textContent = 'Không tải được danh sách repository.';
        showMsg($('gh-repos-error'), err.message, true);
    } finally {
        if (refreshBtn && seq === ghReposSeq) refreshBtn.disabled = !ghAuthenticated;
    }
}

function renderGitHubState(github) {
    const loggedIn = Boolean(github && github.authenticated && github.user);
    ghAuthenticated = loggedIn;
    if (typeof syncGitHubDiscovery === 'function') syncGitHubDiscovery();
    $('badge-github').hidden = !loggedIn;
    $('github-logged-out').hidden = loggedIn;
    $('github-logged-in').hidden = !loggedIn;

    const cliAvailable = Boolean(github && github.cliAvailable);
    const deviceReady = Boolean(github && github.deviceFlowReady);
    const hasEnvClient = Boolean(github && github.hasEnvClientId);
    $('github-client-id-wrap').hidden = deviceReady && !ghEditingClientId;
    $('github-edit-client-btn').hidden = cliAvailable || !deviceReady || hasEnvClient || ghEditingClientId;

    if (!loggedIn) {
        if (typeof resetGitHubDiscovery === 'function') resetGitHubDiscovery();
        showGitHubReposList();
        $('gh-create-form').reset();
        $('gh-create-description-count').textContent = '0 / 350 characters';
        hideMsg($('gh-create-error'));
        ghRepos = [];
        ghReposLoaded = false;
        hideMsg($('gh-repos-error'));
        renderGitHubRepos();
        $('github-avatar').hidden = true;
        $('github-avatar').removeAttribute('src');
        $('github-name').textContent = '';
        $('github-login').textContent = '';
        $('github-email').textContent = '';
        $('github-logged-at').textContent = '';

        if (github && github.pendingDevice) {
            showPendingDevice(github.pendingDevice);
        } else {
            hidePendingDevice();
        }
        return;
    }

    hidePendingDevice();
    const user = github.user;
    $('github-name').textContent = user.name || user.login;
    $('github-login').textContent = '@' + user.login;
    $('github-email').textContent = user.email ? user.email : 'Email đang ở chế độ riêng tư';

    const avatar = $('github-avatar');
    if (user.avatarUrl && /^https:\/\//i.test(user.avatarUrl)) {
        avatar.src = user.avatarUrl;
        avatar.hidden = false;
    } else {
        avatar.removeAttribute('src');
        avatar.hidden = true;
    }

    $('github-logged-at').textContent = github.loggedInAt
        ? 'Đăng nhập lúc: ' + new Date(github.loggedInAt).toLocaleString('vi-VN')
        : '';
    renderGitHubRepos();
}

async function loadGitHubStatus(fetchRepos = false) {
    hideMsg($('github-error'));
    const { github } = await api('/api/github/status');
    renderGitHubState(github);
    if (fetchRepos && ghAuthenticated) {
        await loadGitHubRepos(false);
    }
    return github;
}

$('github-edit-client-btn').addEventListener('click', () => {
    ghEditingClientId = true;
    $('github-client-id-wrap').hidden = false;
    $('github-edit-client-btn').hidden = true;
    $('github-client-id').focus();
});

$('github-device-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    hideMsg($('github-error'));
    hideMsg($('github-result'));

    const btn = $('github-device-start-btn');
    const origText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Đang lấy mã xác nhận…';
    setStatus('busy', 'Đang khởi tạo đăng nhập GitHub qua trình duyệt…');

    try {
        const clientIdInput = $('github-client-id');
        const payload = {
            syncIdentity: $('github-sync-identity').checked,
        };
        if (clientIdInput && clientIdInput.value.trim() !== '') {
            payload.clientId = clientIdInput.value.trim();
        }
        const { device } = await api('/api/github/device/start', payload);
        ghEditingClientId = false;
        showPendingDevice(device);
        setStatus('busy', `Nhập mã ${device.userCode} tại ${device.verificationUri} để xác nhận.`);
    } catch (err) {
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = origText;
    }
});

$('github-copy-code').addEventListener('click', async () => {
    const code = $('github-device-code').textContent.trim();
    if (!code) return;
    try {
        await navigator.clipboard.writeText(code);
        const btn = $('github-copy-code');
        btn.textContent = 'Đã chép';
        setTimeout(() => { btn.textContent = 'Chép mã'; }, 1500);
    } catch {
        setStatus('warn', `Hãy chép thủ công mã: ${code}`);
    }
});

$('github-device-cancel').addEventListener('click', async () => {
    hideMsg($('github-error'));
    hidePendingDevice();
    await api('/api/github/device/cancel', {}).catch(() => {});
    setStatus('ok', 'Đã hủy phiên đăng nhập GitHub.');
});

$('github-toggle-token').addEventListener('click', () => {
    const input = $('github-token');
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    $('github-toggle-token').textContent = showing ? 'Hiện' : 'Ẩn';
});

$('github-refresh').addEventListener('click', () => {
    hideMsg($('github-result'));
    loadGitHubStatus(false)
        .then(() => ghAuthenticated ? loadGitHubRepos(true) : undefined)
        .then(() => setStatus('ok', 'Đã làm mới trạng thái GitHub.'))
        .catch((e) => {
            showMsg($('github-error'), e.message, true);
            setStatus('error', e.message);
        });
});

$('github-find-repo').addEventListener('click', () => {
    showGitHubReposList();
    $('gh-repos-filter').focus();
});

$('gh-repos-visibility').addEventListener('change', renderGitHubRepos);
$('gh-repos-refresh').addEventListener('click', async () => {
    await loadGitHubRepos(true);
    const error = $('gh-repos-error');
    setStatus(error.hidden ? 'ok' : 'error', error.hidden ? 'Đã tải lại danh sách repository GitHub.' : error.textContent);
});
$('gh-detail-back').addEventListener('click', () => {
    showGitHubReposList();
    if (ghProfile && !ghRepos.length) loadGitHubProfile(ghProfile.login);
    else if (!ghProfile && !ghReposLoaded) loadGitHubRepos();
});
$('gh-detail-branch').addEventListener('change', () => {
    if (!ghActiveRepo) return;
    openGitHubRepo(ghActiveRepo.owner, ghActiveRepo.repo, $('gh-detail-branch').value, '');
});
$('gh-detail-file-filter').addEventListener('input', renderGitHubEntries);
$('gh-file-back').addEventListener('click', () => {
    if (!ghActiveRepo) return;
    openGitHubRepo(ghActiveRepo.owner, ghActiveRepo.repo, ghActiveRepo.branch, ghActiveRepo.path);
});
$('gh-detail-code-btn').addEventListener('click', (event) => {
    event.stopPropagation();
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen($('gh-code-menu').hidden);
});

document.addEventListener('click', (event) => {
    const wrap = $('gh-code-menu-wrap');
    if (wrap && !wrap.contains(event.target)) {
        setGitHubCodeMenuOpen(false);
    }
});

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

$('github-login-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    hideMsg($('github-error'));
    hideMsg($('github-result'));

    const tokenInput = $('github-token');
    const token = tokenInput.value.trim();
    if (!token) {
        showMsg($('github-error'), 'Vui lòng nhập GitHub Personal Access Token.', true);
        tokenInput.focus();
        return;
    }

    const btn = $('github-login-btn');
    const originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Đang xác thực…';
    setStatus('busy', 'Đang đăng nhập GitHub…');

    try {
        const syncIdentity = $('github-sync-identity').checked;
        const { github } = await api('/api/github/login', { token, syncIdentity });
        tokenInput.value = '';
        tokenInput.type = 'password';
        $('github-toggle-token').textContent = 'Hiện';
        renderGitHubState(github);
        await finishGitHubLoginUi(github);
    } catch (err) {
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
    }
});

$('github-logout-btn').addEventListener('click', async () => {
    hideMsg($('github-error'));
    hideMsg($('github-result'));
    const btn = $('github-logout-btn');
    btn.disabled = true;
    setStatus('busy', 'Đang đăng xuất GitHub…');
    try {
        const { github } = await api('/api/github/logout', {});
        renderGitHubState(github);
        showMsg($('github-result'), 'Đã đăng xuất khỏi GitHub.', false);
        setStatus('ok', 'Đã đăng xuất GitHub.');
    } catch (err) {
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
    }
});
