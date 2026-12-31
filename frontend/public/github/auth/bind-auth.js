/**
 * Làm gì: Gắn các thao tác đăng nhập, hủy xác nhận, làm mới và đăng xuất GitHub vào giao diện.
 * Dùng đến:
 * - frontend/public/github/auth/device-flow.js: hiển thị mã đăng nhập GitHub và kiểm tra đến khi người dùng xác nhận hoặc mã hết hạn.
 * - frontend/public/github/auth/session.js: đồng bộ tài khoản GitHub đang dùng với giao diện và danh sách kho.
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/AuthController.php: nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 */
'use strict';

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

// Nút "Tìm repository" ở cột tài khoản: quay về danh sách repo và đưa con trỏ vào ô tìm kiếm.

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
        // Xóa ngay token vừa nhập khỏi DOM sau khi xác thực thành công để bảo mật.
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
