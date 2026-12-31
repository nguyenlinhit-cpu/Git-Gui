'use strict';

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
        // Chống race condition: bỏ qua nếu người dùng đã bấm mở repo/thư mục khác trước khi request này về.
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
                // Kiểm tra mã màu hex hợp lệ trước khi gán CSS; nếu không thì tra bảng màu GH_LANG_COLORS.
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
