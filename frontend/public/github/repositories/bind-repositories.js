/**
 * Làm gì: Gắn thao tác tìm, lọc và tải lại danh sách kho GitHub.
 * Dùng đến:
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';

$('github-find-repo').addEventListener('click', () => {
    showGitHubReposList();
    $('gh-repos-filter').focus();
});

// Khi đổi bộ lọc Public/Private thì lọc và vẽ lại danh sách repo ngay lập tức.

$('gh-repos-visibility').addEventListener('change', renderGitHubRepos);

// Nút tải lại danh sách repository và báo kết quả tương ứng lên thanh trạng thái.

$('gh-repos-refresh').addEventListener('click', async () => {
    await loadGitHubRepos(true);
    const error = $('gh-repos-error');
    setStatus(error.hidden ? 'ok' : 'error', error.hidden ? 'Đã tải lại danh sách repository GitHub.' : error.textContent);
});

// Nút "Quay lại" trong màn hình chi tiết repo: trở về danh sách repo (tự tải lại nếu danh sách đang rỗng).
