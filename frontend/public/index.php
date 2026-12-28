<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Git GUI</title>
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('git-gui-theme');
        if (saved === 'light') document.documentElement.setAttribute('data-theme', 'light');
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="github/issues/issues.css">
  <link rel="stylesheet" href="github/collaborators/collaborators.css">
  <link rel="stylesheet" href="github/discovery/discovery.css">
  <link rel="stylesheet" href="github/forks/forks.css">
  <link rel="stylesheet" href="github/history/history.css">
  <link rel="stylesheet" href="files/syntax/dracula.css">
</head>
<body>
<?php require __DIR__ . '/../views/repository-bar.php'; ?>

<?php require __DIR__ . '/../views/workspace.php'; ?>

<?php require __DIR__ . '/../views/status-bar.php'; ?>

<?php require __DIR__ . '/../views/dialogs.php'; ?>

  <script src="app.js" defer></script>
  <script src="files/syntax/highlight.min.js" defer></script>
  <script src="files/syntax/highlight-code.js" defer></script>
  <script src="repository/open-repository.js" defer></script>
  <script src="repository/choose-folder.js" defer></script>
  <script src="changes/manage-changes.js" defer></script>
  <script src="history/read-history.js" defer></script>
  <script src="history/render-diff.js" defer></script>
  <script src="history/compare-changes.js" defer></script>
  <script src="files/browse-files.js" defer></script>
  <script src="files/read-file.js" defer></script>
  <script src="files/restore-files.js" defer></script>
  <script src="github/manage-github.js" defer></script>
  <script src="github/discovery/find-github.js" defer></script>
  <script src="github/forks/create-fork.js" defer></script>
  <script src="github/branch-picker.js" defer></script>
  <script src="github/repository-documents.js" defer></script>
  <script src="github/history/read-history.js" defer></script>
  <script src="github/history/commit-checks.js" defer></script>
  <script src="github/history/commit-detail.js" defer></script>
  <script src="github/history/commit-files.js" defer></script>
  <script src="github/create-repository.js" defer></script>
  <script src="github/push-commits.js" defer></script>
  <script src="github/manage-branches.js" defer></script>
  <script src="github/collaborators/manage-collaborators.js" defer></script>
  <script src="github/issues/markdown.js" defer></script>
  <script src="github/issues/issue-view.js" defer></script>
  <script src="github/issues/issue-detail.js" defer></script>
  <script src="github/issues/issue-editor.js" defer></script>
  <script src="github/labels/manage-labels.js" defer></script>
</body>
</html>
