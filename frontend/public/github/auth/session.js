/**
 * Làm gì: Đồng bộ tài khoản GitHub đang dùng với giao diện và danh sách kho.
 * Dùng đến:
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/repository/open-repository.js: mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * - frontend/public/github/auth/device-flow.js: hiển thị mã đăng nhập GitHub và kiểm tra đến khi người dùng xác nhận hoặc mã hết hạn.
 * - frontend/public/github/discovery/find-github.js: gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/AuthController.php: nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 */
'use strict';

/**
 * Làm gì: Cập nhật giao diện sau khi đăng nhập GitHub thành công.
 * Cách làm:
 * 1. Đưa tài khoản mới về trạng thái dùng được trên giao diện.
 * 2. Làm mới danh tính Git và trạng thái kho trên máy nếu cần.
 * 3. Đọc danh sách kho GitHub cho tài khoản vừa đăng nhập.
 * Dùng đến:
 * - frontend/public/git/changes/manage-changes.js: hiển thị thay đổi, chọn tệp chuẩn bị lưu và tạo bản lưu Git theo nội dung người dùng nhập.
 * - frontend/public/git/repository/open-repository.js: mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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


/**
 * Làm gì: Hiển thị tài khoản GitHub đang dùng hoặc phần yêu cầu đăng nhập.
 * Cách làm:
 * 1. Ghi nhận trạng thái tài khoản và đóng lần chờ không còn phù hợp.
 * 2. Cập nhật tên, email, ảnh và các nút được.
 * 3. Nếu đã đăng xuất thì dọn dữ liệu cũ để không hiển thị nhầm kho của tài khoản trước.
 * Dùng đến:
 * - frontend/public/github/auth/device-flow.js: hiển thị mã đăng nhập GitHub và kiểm tra đến khi người dùng xác nhận hoặc mã hết hạn.
 * - frontend/public/github/discovery/find-github.js: gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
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


/**
 * Làm gì: Đọc lại trạng thái đăng nhập và làm mới phần hiển thị.
 * Cách làm:
 * 1. Hỏi phần xử lý về tài khoản GitHub đang.
 * 2. Cập nhật giao diện và tải danh sách kho nếu nơi gọi yêu cầu.
 * Dùng đến:
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/AuthController.php: nhận yêu cầu đăng nhập, đăng xuất và kiểm tra tài khoản GitHub.
 */
async function loadGitHubStatus(fetchRepos = false) {
    hideMsg($('github-error'));
    const { github } = await api('/api/github/status');
    renderGitHubState(github);
    if (fetchRepos && ghAuthenticated) {
        await loadGitHubRepos(false);
    }
    return github;
}
