<?php
/**
 * Làm gì: Ghép trang chính, nạp kiểu dáng và phần xử lý các thao tác của ứng dụng.
 * Dùng đến:
 * - frontend/views/git/repository/bar.php: ghép phần giao diện này.
 * - frontend/views/shared/workspace.php: ghép phần giao diện này.
 * - frontend/views/shared/status-bar.php: ghép phần giao diện này.
 * - frontend/views/shared/dialogs.php: ghép phần giao diện này.
 */
declare(strict_types=1);


?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Git GUI</title>
  <script>
    /**
     * Làm gì: Áp dụng màu giao diện đã lưu trước khi trang xuất hiện để tránh chớp màu.
     * Cách làm:
     * 1. Đọc lựa chọn sáng hoặc tối đã lưu trên trình duyệt.
     * 2. Áp dụng lựa chọn đó; nếu trình duyệt chặn việc đọc thì giữ màu mặc định.
     */
    (function () {
      try {
        var saved = localStorage.getItem('git-gui-theme');
        if (saved === 'light') document.documentElement.setAttribute('data-theme', 'light');
      } catch (e) {}
    })();
  </script>
  <?php /* Nhóm file CSS: giao diện chung, các tính năng GitHub (issues, collaborators, discovery, forks, history) và bảng màu code */ ?>
  <link rel="stylesheet" href="shared/style.css">
  <link rel="stylesheet" href="git/workspace.css">
  <link rel="stylesheet" href="code-analysis/host.css">
  <link rel="stylesheet" href="github/auth/auth.css">
  <link rel="stylesheet" href="github/repositories/repositories.css">
  <link rel="stylesheet" href="github/repository/repository.css">
  <link rel="stylesheet" href="github/repositories/create.css">
  <link rel="stylesheet" href="github/branches/branches.css">
  <link rel="stylesheet" href="github/issues/issues.css">
  <link rel="stylesheet" href="github/collaborators/collaborators.css">
  <link rel="stylesheet" href="github/discovery/discovery.css">
  <link rel="stylesheet" href="github/forks/forks.css">
  <link rel="stylesheet" href="github/history/history.css">
  <link rel="stylesheet" href="shared/syntax/dracula.css">
</head>
<body>
<?php /* Khối 1: Thanh trên cùng để nhập đường dẫn, chọn thư mục và mở kho Git */ ?>
<?php require __DIR__ . '/../views/git/repository/bar.php'; ?>

<?php /* Khối 2: Khu vực làm việc chính (thanh biểu tượng bên trái, sidebar và màn hình nội dung ở giữa) */ ?>
<?php require __DIR__ . '/../views/shared/workspace.php'; ?>

<?php /* Khối 3: Thanh trạng thái dưới cùng hiển thị thông báo, đường dẫn repo, nhánh và số tệp thay đổi */ ?>
<?php require __DIR__ . '/../views/shared/status-bar.php'; ?>

<?php /* Khối 4: Tập hợp các hộp thoại bật lên (thông tin repo, trình duyệt thư mục, xác nhận khôi phục, chi tiết lỗi) */ ?>
<?php require __DIR__ . '/../views/shared/dialogs.php'; ?>

  <?php /* Nhóm script 1: Bộ khung lõi ứng dụng (`app.js`) và thư viện tô màu cú pháp mã nguồn */ ?>
  <script src="shared/app.js" defer></script>
  <script src="git/state.js" defer></script>
  <script src="code-analysis/host.js" defer></script>
  <script src="shared/navigation.js" defer></script>
  <script src="shared/syntax/highlight.min.js" defer></script>
  <script src="shared/syntax/highlight-code.js" defer></script>
  <?php /* Nhóm script 2: Thao tác với kho Git cục bộ (mở kho, chọn thư mục, commit, lịch sử, so sánh diff, duyệt/đọc/khôi phục file) */ ?>
  <script src="git/repository/open-repository.js" defer></script>
  <script src="machine/directories/choose-folder.js" defer></script>
  <script src="git/changes/manage-changes.js" defer></script>
  <script src="git/history/read-history.js" defer></script>
  <script src="git/history/render-diff.js" defer></script>
  <script src="git/history/compare-changes.js" defer></script>
  <script src="git/files/browse-files.js" defer></script>
  <script src="git/files/read-file.js" defer></script>
  <script src="git/files/restore-files.js" defer></script>
  <?php /* Nhóm script 3: Toàn bộ các tính năng làm việc với GitHub trực tuyến (đăng nhập, khám phá, fork, nhánh, lịch sử, tạo repo, push, cộng tác viên, issues, nhãn) */ ?>
  <script src="github/state.js" defer></script>
  <script src="github/auth/device-flow.js" defer></script>
  <script src="github/auth/session.js" defer></script>
  <script src="github/repositories/list-repositories.js" defer></script>
  <script src="github/repository/render-files.js" defer></script>
  <script src="github/repository/download-repository.js" defer></script>
  <script src="github/repository/open-repository.js" defer></script>
  <script src="github/repository/read-file.js" defer></script>
  <script src="github/auth/bind-auth.js" defer></script>
  <script src="github/repositories/bind-repositories.js" defer></script>
  <script src="github/repository/bind-repository.js" defer></script>
  <script src="github/discovery/find-github.js" defer></script>
  <script src="github/forks/create-fork.js" defer></script>
  <script src="github/branches/branch-picker.js" defer></script>
  <script src="github/repository/repository-documents.js" defer></script>
  <script src="github/history/read-history.js" defer></script>
  <script src="github/history/commit-checks.js" defer></script>
  <script src="github/history/commit-detail.js" defer></script>
  <script src="github/history/commit-files.js" defer></script>
  <script src="github/repositories/create-repository.js" defer></script>
  <script src="github/push/push-commits.js" defer></script>
  <script src="github/branches/manage-branches.js" defer></script>
  <script src="github/collaborators/manage-collaborators.js" defer></script>
  <script src="github/issues/markdown.js" defer></script>
  <script src="github/issues/issue-view.js" defer></script>
  <script src="github/issues/issue-detail.js" defer></script>
  <script src="github/issues/issue-editor.js" defer></script>
  <script src="github/labels/manage-labels.js" defer></script>
</body>
</html>
