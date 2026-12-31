'use strict';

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
    // Chỉ cho phép đường dẫn HTTPS để đảm bảo an toàn khi người dùng bấm mở trình duyệt.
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
