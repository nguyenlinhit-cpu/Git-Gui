<?php
/**
 * Làm gì: Hiển thị danh sách công việc trên GitHub cùng bộ lọc và chuyển trang.
 */

?>
<?php /* Màn hình danh sách Issue: thanh tìm kiếm/lọc, hộp danh sách Open/Closed và phân trang */ ?>
<div id="gh-issue-list-pane">
  <div class="gh-issue-list-heading"><h3>Issues</h3><button id="gh-issue-new" class="btn btn-commit" type="button" disabled>New issue</button></div>
<?php /* Thanh lọc tìm kiếm issue theo từ khóa, label, tác giả, assignee và loại issue */ ?>
  <form id="gh-issue-search-form" class="toolbar gh-issue-search">
    <input id="gh-issue-query" type="search" placeholder="Tìm trong tiêu đề và nội dung issue…" aria-label="Tìm issue">
    <select id="gh-issue-label-filter" aria-label="Lọc theo label"><option value="">Tất cả label</option></select>
    <input id="gh-issue-author-filter" type="text" aria-label="Lọc theo tác giả" placeholder="Author">
    <select id="gh-issue-assignee-filter" aria-label="Lọc theo assignee"><option value="">Assignees: tất cả</option><option value="none">Chưa giao</option></select>
    <select id="gh-issue-type-filter" aria-label="Lọc theo loại issue" hidden><option value="">Types: tất cả</option></select>
    <button class="btn" type="submit">Tìm kiếm</button>
    <button id="gh-issue-refresh" class="btn" type="button" title="Tải lại">↻</button>
  </form>
<?php /* Khung danh sách: chuyển nhanh giữa Open / Closed, chọn kiểu sắp xếp và các dòng issue */ ?>
  <div class="gh-issue-box">
    <div class="gh-issue-box-bar" role="group" aria-label="Trạng thái issue">
      <button id="gh-issue-open-tab" class="btn" type="button" aria-pressed="true">◉ Open <span id="gh-issue-open-count">0</span></button>
      <button id="gh-issue-closed-tab" class="btn" type="button" aria-pressed="false">✓ Closed <span id="gh-issue-closed-count">0</span></button>
      <select id="gh-issue-sort" aria-label="Sắp xếp issue"><option value="created-desc">Newest</option><option value="created-asc">Oldest</option><option value="updated-desc">Recently updated</option><option value="comments-desc">Most commented</option></select>
    </div>
    <div id="gh-issue-list-status" class="gh-issue-empty muted" role="status"></div>
    <ul id="gh-issue-list" class="gh-issue-rows"></ul>
  </div>
<?php /* Thanh phân trang di chuyển giữa các trang danh sách issue */ ?>
  <div class="gh-issue-pagination"><button id="gh-issue-prev" class="btn" type="button" disabled>‹ Previous</button><span id="gh-issue-page" class="muted">1</span><button id="gh-issue-next" class="btn" type="button" disabled>Next ›</button></div>
</div>
