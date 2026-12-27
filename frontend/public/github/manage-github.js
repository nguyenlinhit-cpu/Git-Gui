'use strict';

let ghPollTimer = null;
let ghCountdownTimer = null;
let ghPendingExpiresAt = 0;
let ghPollIntervalSec = 5;
let ghEditingClientId = false;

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
    loadGitHubStatus()
        .then(() => setStatus('ok', 'Đã làm mới trạng thái GitHub.'))
        .catch((e) => {
            showMsg($('github-error'), e.message, true);
            setStatus('error', e.message);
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
