/**
 * Làm gì: Hiển thị mã đăng nhập GitHub và kiểm tra đến khi người dùng xác nhận hoặc mã hết hạn.
 * Dùng đến:
 * - frontend/public/github/auth/session.js: đồng bộ tài khoản GitHub đang dùng với giao diện và danh sách kho.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/AuthController.php: nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 */
'use strict';

/**
 * Làm gì: Dừng các lần hỏi trạng thái và đếm ngược đăng nhập GitHub.
 * Cách làm:
 * 1. Hủy lượt kiểm tra đã hẹn nếu còn.
 * 2. Hủy đồng hồ đếm ngược và xóa dấu ghi nhớ để không chạy tiếp.
 */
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


/**
 * Làm gì: Hiển thị thời gian còn lại để xác nhận đăng nhập.
 * Cách làm:
 * 1. Tính thời gian còn lại từ thời điểm hết hạn đã ghi nhận.
 * 2. Hiện số phút, giây hoặc thông báo mã xác nhận đã hết hạn.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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


/**
 * Làm gì: Hiện mã đăng nhập và bắt đầu chờ người dùng xác nhận.
 * Cách làm:
 * 1. Ẩn biểu mẫu cũ, hiện mã và chỉ cho mở địa chỉ được mã hóa an toàn.
 * 2. Ghi thời hạn, nhịp kiểm tra và cập nhật đồng hồ.
 * 3. Hẹn lần kiểm tra tiếp theo để biết khi nào đăng nhập xong.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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


/**
 * Làm gì: Ẩn lần đăng nhập đang chờ để quay lại biểu mẫu.
 * Cách làm:
 * 1. Dừng việc hỏi trạng thái và đếm ngược.
 * 2. Xóa thời hạn đã giữ rồi đổi lại vùng đăng nhập.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function hidePendingDevice() {
    stopGitHubPolling();
    ghPendingExpiresAt = 0;
    $('github-device-box').hidden = true;
    $('github-device-form').hidden = false;
}


/**
 * Làm gì: Hẹn lần kiểm tra đăng nhập tiếp theo, cách nhau ít nhất năm giây.
 */
function scheduleDevicePoll(delaySec) {
    if (ghPollTimer !== null) clearTimeout(ghPollTimer);
    ghPollTimer = setTimeout(runDevicePoll, Math.max(5, delaySec) * 1000);
}


/**
 * Làm gì: Kiểm tra lần đăng nhập GitHub đang chờ.
 * Cách làm:
 * 1. Bỏ qua nếu người dùng đã đóng vùng xác nhận.
 * 2. Hỏi phần xử lý xem việc đăng nhập đã được chấp nhận chưa.
 * 3. Nếu xong thì cập nhật tài khoản; nếu chưa thì hẹn lại, còn lỗi thì dừng và báo người.
 * Dùng đến:
 * - frontend/public/github/auth/session.js: đồng bộ tài khoản GitHub đang dùng với giao diện và danh sách kho.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/AuthController.php: nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 */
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
