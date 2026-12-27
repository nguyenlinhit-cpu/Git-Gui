'use strict';

let ghPollTimer = null;
let ghCountdownTimer = null;
let ghPendingExpiresAt = 0;
let ghPollIntervalSec = 5;
let ghEditingClientId = false;
let ghReposCache = [];
let ghReposLoadedForLogin = null;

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
    loadGitHubWorkspaceExtras(github.user.login).catch(() => {});
}

function renderGitHubState(github) {
    const loggedIn = Boolean(github && github.authenticated && github.user);
    $('badge-github').hidden = !loggedIn;
    $('github-logged-out').hidden = loggedIn;
    $('github-logged-in').hidden = !loggedIn;

    const cliAvailable = Boolean(github && github.cliAvailable);
    const deviceReady = Boolean(github && github.deviceFlowReady);
    const hasEnvClient = Boolean(github && github.hasEnvClientId);
    $('github-client-id-wrap').hidden = deviceReady && !ghEditingClientId;
    $('github-edit-client-btn').hidden = cliAvailable || !deviceReady || hasEnvClient || ghEditingClientId;

    if (!loggedIn) {
        $('github-avatar').hidden = true;
        $('github-avatar').removeAttribute('src');
        $('github-name').textContent = '';
        $('github-login').textContent = '';
        $('github-email').textContent = '';
        $('github-profile-link').textContent = '';
        $('github-profile-link').removeAttribute('href');
        $('github-logged-at').textContent = '';

        if (github && github.pendingDevice) {
            showPendingDevice(github.pendingDevice);
        } else {
            hidePendingDevice();
        }
        ghReposCache = [];
        ghReposLoadedForLogin = null;
        $('gh-repo-list').replaceChildren();
        $('gh-sync-box').hidden = true;
        $('gh-publish-box').hidden = true;
        return;
    }

    hidePendingDevice();
    const user = github.user;
    $('github-name').textContent = user.name || user.login;
    $('github-login').textContent = '@' + user.login;
    $('github-email').textContent = user.email ? user.email : 'Email đang ở chế độ riêng tư';

    const link = $('github-profile-link');
    if (user.profileUrl && /^https:\/\//i.test(user.profileUrl)) {
        link.href = user.profileUrl;
        link.textContent = user.profileUrl;
        link.hidden = false;
    } else {
        link.removeAttribute('href');
        link.textContent = '';
        link.hidden = true;
    }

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

    if (!$('gh-clone-parent').value && Array.isArray(window.allowedRoots) && window.allowedRoots.length > 0) {
        $('gh-clone-parent').value = window.allowedRoots[1] || window.allowedRoots[0];
    }
    loadGitHubWorkspaceExtras(user.login).catch(() => {});
}

async function loadGitHubStatus() {
    hideMsg($('github-error'));
    const { github } = await api('/api/github/status');
    renderGitHubState(github);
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
    ghReposLoadedForLogin = null;
    loadGitHubStatus()
        .then(() => setStatus('ok', 'Đã làm mới trạng thái GitHub.'))
        .catch((e) => {
            showMsg($('github-error'), e.message, true);
            setStatus('error', e.message);
        });
});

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
        li.style.padding = '6px 2px';
        li.textContent = repos.length === 0 ? 'Chưa có repository nào.' : 'Không khớp từ khóa.';
        list.appendChild(li);
        return;
    }

    for (const repo of filtered) {
        const li = document.createElement('li');
        li.className = 'gh-repo-item';

        const top = document.createElement('div');
        top.className = 'gh-repo-top';

        let nameEl;
        if (/^https:\/\//i.test(repo.url || '')) {
            nameEl = document.createElement('a');
            nameEl.className = 'gh-link';
            nameEl.href = repo.url;
            nameEl.target = '_blank';
            nameEl.rel = 'noopener noreferrer';
            nameEl.textContent = repo.nameWithOwner;
        } else {
            nameEl = document.createElement('span');
            nameEl.textContent = repo.nameWithOwner;
        }

        const pickBtn = document.createElement('button');
        pickBtn.type = 'button';
        pickBtn.className = 'row-act';
        pickBtn.textContent = 'Clone';
        pickBtn.addEventListener('click', () => {
            $('gh-clone-repo').value = repo.nameWithOwner;
            $('gh-clone-folder').value = '';
            hideMsg($('gh-clone-ok'));
            hideMsg($('gh-clone-err'));
            $('gh-clone-btn').focus();
        });

        top.append(nameEl, pickBtn);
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

async function loadGitHubReposList(force = false) {
    hideMsg($('gh-repos-error'));
    const btn = $('gh-repos-refresh');
    btn.disabled = true;
    try {
        const { repos } = await api('/api/github/repos?limit=30');
        ghReposCache = repos || [];
        renderGhRepoList(ghReposCache);
    } catch (err) {
        if (force) showMsg($('gh-repos-error'), err.message, true);
        ghReposCache = [];
        $('gh-repo-list').replaceChildren();
    } finally {
        btn.disabled = false;
    }
}

async function loadRemoteSyncSection() {
    const syncBox = $('gh-sync-box');
    const publishBox = $('gh-publish-box');
    hideMsg($('gh-sync-ok'));
    hideMsg($('gh-sync-err'));
    hideMsg($('gh-publish-ok'));
    hideMsg($('gh-publish-err'));

    if (repoCwd === null || $('github-logged-in').hidden) {
        syncBox.hidden = true;
        publishBox.hidden = true;
        return;
    }

    try {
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
    } catch {
        syncBox.hidden = true;
        publishBox.hidden = true;
    }
}

async function loadGitHubWorkspaceExtras(login) {
    await loadRemoteSyncSection();
    if (login && ghReposLoadedForLogin !== login) {
        ghReposLoadedForLogin = login;
        await loadGitHubReposList(false);
    }
}

function syncGitHubWorkspaceState() {
    if (!$('gh-clone-parent').value && Array.isArray(window.allowedRoots) && window.allowedRoots.length > 0) {
        $('gh-clone-parent').value = window.allowedRoots[1] || window.allowedRoots[0];
    }
    loadRemoteSyncSection();
}

$('gh-repos-refresh').addEventListener('click', () => loadGitHubReposList(true));
$('gh-repo-filter').addEventListener('input', () => renderGhRepoList(ghReposCache));

$('gh-clone-pick').addEventListener('click', () => {
    const start = $('gh-clone-parent').value.trim() || (window.allowedRoots?.[0] ?? '');
    pickFolderFor(start, $('gh-clone-pick'), (folder) => {
        $('gh-clone-parent').value = folder;
    });
});

$('gh-clone-form').addEventListener('submit', async (event) => {
    event.preventDefault();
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

$('gh-publish-form').addEventListener('submit', async (event) => {
    event.preventDefault();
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
        showMsg($('gh-publish-ok'), publish.output || `Đã tạo ${publish.name}.`);
        ghReposLoadedForLogin = null;
        await loadRemoteSyncSection();
        await loadGitHubReposList(false);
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

        const allBtns = document.querySelectorAll('[data-sync-action]');
        allBtns.forEach((b) => { b.disabled = true; });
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
            allBtns.forEach((b) => { b.disabled = false; });
        }
    });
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
