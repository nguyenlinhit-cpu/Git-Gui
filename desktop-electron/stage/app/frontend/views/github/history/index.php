<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/history/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp giao diện xem lịch sử commit trực tuyến của một kho GitHub gồm 3 phần:
 *   1. Màn hình danh sách commit (`#gh-history-list-pane`): lọc theo nhánh, tác giả,
 *      khoảng thời gian và phân trang "Load more".
 *   2. Màn hình chi tiết 1 commit (`#gh-history-detail-pane`): xem thông điệp đầy
 *      đủ, mã SHA, commit cha, chữ ký Verified, cây tệp thay đổi bên trái và bảng
 *      diff có thanh tìm kiếm văn bản bên phải.
 *   3. Hộp thoại Checks (`#gh-history-checks-dialog`): xem trạng thái kiểm tra CI/CD.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào `#gh-repo-detail` trong `frontend/views/shared/workspace.php`.
 *   - Được điều khiển bởi các script trong `frontend/public/github/history/`:
 *     `read-history.js`, `commit-checks.js`, `commit-detail.js`, `commit-files.js`
 *     và trang trí bởi `frontend/public/github/history/history.css`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Khi người dùng bấm nút "◷ History" trong chi tiết kho GitHub, `#gh-history-page`
 *   hiện ra ở chế độ danh sách; bấm vào 1 commit sẽ chuyển sang `#gh-history-detail-pane`.
 * ============================================================================
 */
?>
<?php /* Trang lịch sử commit GitHub (chứa cả chế độ danh sách commit và chế độ xem chi tiết từng commit) */ ?>
<section id="gh-history-page" class="gh-history-page" aria-labelledby="gh-history-title" hidden>
  <header class="gh-history-heading"><h2 id="gh-history-title" tabindex="-1">Commits</h2><button id="gh-history-close" class="btn" type="button">← Repository</button></header>
<?php /* Chế độ 1: Danh sách commit theo dòng thời gian kèm bộ lọc nhánh, tác giả và khoảng ngày */ ?>
  <div id="gh-history-list-pane">
    <div class="gh-history-toolbar">
      <select id="gh-history-branch" aria-label="Chọn nhánh lịch sử"></select>
      <div class="gh-history-filters">
        <select id="gh-history-author" aria-label="Lọc tác giả commit"><option value="">All users</option></select>
        <select id="gh-history-time" aria-label="Lọc thời gian commit"><option value="">All time</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last year</option><option value="custom">Custom range…</option></select>
      </div>
    </div>
    <form id="gh-history-dates" class="gh-history-dates" hidden><label>From <input id="gh-history-since" type="date" required></label><label>To <input id="gh-history-until" type="date" required></label><button class="btn" type="submit">Apply</button></form>
    <p id="gh-history-context" class="muted"></p>
    <div class="gh-history-options-status"><span id="gh-history-options-warning" class="muted" role="status"></span><button id="gh-history-options-retry" class="btn" type="button" hidden>↻ Tải lại bộ lọc</button></div>
    <p id="gh-history-error" class="msg-error" role="alert" hidden></p>
    <p id="gh-history-copy-status" class="muted" role="status"></p>
    <div id="gh-history-list" class="gh-history-timeline"></div>
    <p id="gh-history-status" class="muted" role="status"></p>
    <div class="gh-history-actions"><button id="gh-history-retry" class="btn" type="button" hidden>↻ Thử lại</button><button id="gh-history-more" class="btn" type="button" hidden>Load more</button></div>
  </div>
<?php /* Chế độ 2: Chi tiết một commit (thông tin tác giả/SHA/thống kê, cây tệp thay đổi bên trái và diff bên phải) */ ?>
  <div id="gh-history-detail-pane" hidden>
    <header class="gh-commit-heading">
      <h2 id="gh-history-detail-title" tabindex="-1"></h2>
      <div class="gh-commit-heading-actions"><button id="gh-history-detail-back" class="btn" type="button">← Commits</button><button id="gh-history-detail-browse" class="btn" type="button" disabled>▧ Browse files</button></div>
    </header>
    <div class="gh-commit-author"><span id="gh-history-detail-avatar"></span><span id="gh-history-detail-meta" class="muted"></span><span id="gh-history-detail-verified" class="gh-history-verified" hidden>Verified</span><button id="gh-history-detail-checks" class="gh-history-checks" type="button" aria-label="Xem checks của commit">⋯</button></div>
    <div class="gh-commit-summary">
      <pre id="gh-history-detail-message" class="gh-history-full-message"></pre>
      <div class="gh-commit-reference-row"><code id="gh-history-detail-branch" class="gh-commit-branch"></code><div id="gh-history-detail-parents"></div><span class="muted">commit</span><code id="gh-history-detail-sha"></code><button id="gh-history-detail-copy" class="gh-history-icon-button" type="button" aria-label="Chép SHA đầy đủ">⧉</button></div>
      <div class="gh-commit-stats"><strong id="gh-history-detail-count"></strong><span id="gh-history-detail-stats"></span><span id="gh-history-detail-meter" class="gh-commit-change-meter" aria-hidden="true"></span></div>
    </div>
    <p id="gh-history-detail-copy-status" class="muted" role="status"></p>
    <p id="gh-history-detail-error" class="msg-error" role="alert" hidden></p>
    <div id="gh-history-detail-layout" class="gh-commit-layout">
<?php /* Cột trái: Bộ lọc và cây các tệp thay đổi trong commit */ ?>
      <aside id="gh-history-detail-sidebar" class="gh-commit-sidebar" aria-label="Tệp thay đổi">
        <div class="gh-commit-file-filters"><input id="gh-history-detail-filter" type="search" placeholder="Filter files…" aria-label="Lọc đường dẫn tệp"><details><summary class="btn" aria-label="Lọc loại thay đổi" title="Lọc loại thay đổi">☷</summary><div class="gh-commit-file-filter-popup"><label for="gh-history-detail-file-state">File status</label><select id="gh-history-detail-file-state"><option value="">All files</option><option value="added">Added</option><option value="modified">Modified</option><option value="removed">Deleted</option><option value="renamed">Renamed</option><option value="copied">Copied</option><option value="changed">Changed</option></select></div></details></div>
        <ul id="gh-history-detail-tree" class="gh-commit-file-tree"></ul><p id="gh-history-detail-tree-empty" class="muted" hidden>Không có tệp phù hợp.</p>
      </aside>
<?php /* Cột phải: Thanh tìm kiếm trong mã patch, tùy chọn Match case / Wrap lines và danh sách khung diff */ ?>
      <div class="gh-commit-diffs">
        <div id="gh-history-detail-notice" class="gh-commit-notice" role="status" hidden><div><strong>⚠ Some content is hidden</strong><p id="gh-history-detail-notice-text"></p></div><button id="gh-history-detail-notice-close" class="gh-history-icon-button" type="button" aria-label="Ẩn thông báo">×</button></div>
        <div class="gh-commit-code-toolbar">
          <button id="gh-history-detail-toggle-tree" class="btn" type="button" aria-controls="gh-history-detail-sidebar" aria-expanded="true" title="Ẩn/hiện cây tệp">◧</button>
          <form id="gh-history-detail-search-form" class="gh-commit-code-search"><input id="gh-history-detail-search" type="search" placeholder="Search within code" aria-label="Tìm trong patch đã tải"><button class="btn" type="submit">Find</button></form>
          <button id="gh-history-detail-search-prev" class="btn" type="button" title="Kết quả trước" aria-label="Kết quả trước" disabled>↑</button><button id="gh-history-detail-search-next" class="btn" type="button" title="Kết quả tiếp" aria-label="Kết quả tiếp" disabled>↓</button>
          <details class="gh-commit-settings"><summary class="gh-history-icon-button" aria-label="Thiết lập diff">⚙</summary><div><label><input id="gh-history-detail-match-case" type="checkbox"> Match case</label><label><input id="gh-history-detail-wrap" type="checkbox" checked> Wrap lines</label></div></details>
          <span id="gh-history-detail-search-status" class="muted" role="status"></span>
        </div>
        <p id="gh-history-detail-filter-status" class="muted" role="status"></p>
        <div id="gh-history-detail-files"></div>
        <p id="gh-history-detail-status" class="muted" role="status"></p>
        <div class="gh-history-actions"><button id="gh-history-detail-retry" class="btn" type="button" hidden>↻ Thử lại</button><button id="gh-history-detail-more" class="btn" type="button" hidden>Load more files</button></div>
      </div>
    </div>
  </div>
</section>
<?php /* Hộp thoại hiển thị kết quả các bước kiểm tra tự động (GitHub Actions / Checks) của commit */ ?>
<dialog id="gh-history-checks-dialog" aria-labelledby="gh-history-checks-title"><div class="gh-history-heading"><h3 id="gh-history-checks-title">Checks</h3><button id="gh-history-checks-close" class="btn" type="button">Đóng</button></div><p id="gh-history-checks-warning" class="muted" role="status"></p><ul id="gh-history-checks-list"></ul><button id="gh-history-checks-retry" class="btn" type="button">↻ Refresh checks</button></dialog>
