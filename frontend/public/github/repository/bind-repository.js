/**
 * Làm gì: Gắn thao tác quay lại, đổi nhánh và lọc tệp trong trang xem kho GitHub.
 * Dùng đến:
 * - frontend/public/github/discovery/find-github.js: gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';

$('gh-detail-back').addEventListener('click', () => {
    showGitHubReposList();
    if (ghProfile && !ghRepos.length) loadGitHubProfile(ghProfile.login);
    else if (!ghProfile && !ghReposLoaded) loadGitHubRepos();
});

// Khi đổi nhánh trong màn hình chi tiết repo: mở lại thư mục gốc ở nhánh mới chọn.

$('gh-detail-branch').addEventListener('change', () => {
    if (!ghActiveRepo) return;
    openGitHubRepo(ghActiveRepo.owner, ghActiveRepo.repo, $('gh-detail-branch').value, '');
});

// Khi gõ vào ô lọc tệp trong thư mục hiện tại: vẽ lại danh sách tệp/thư mục khớp từ khóa.

$('gh-detail-file-filter').addEventListener('input', renderGitHubEntries);

// Nút "Quay lại" trong trình xem nội dung tệp: trở lại đúng thư mục chứa tệp đó.

$('gh-file-back').addEventListener('click', () => {
    if (!ghActiveRepo) return;
    openGitHubRepo(ghActiveRepo.owner, ghActiveRepo.repo, ghActiveRepo.branch, ghActiveRepo.path);
});

// Nút "Code": bật/tắt menu chứa hai lựa chọn Clone nhánh và Tải tệp ZIP.
