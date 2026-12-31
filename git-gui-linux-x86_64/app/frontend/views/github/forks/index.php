<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/forks/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Hiển thị biểu mẫu tạo bản sao (Fork) từ một repository GitHub sang tài khoản
 *   cá nhân hoặc một tổ chức (organization) của người dùng, cho phép đặt lại tên
 *   kho, mô tả và chọn chỉ sao chép nhánh mặc định hay tất cả các nhánh.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào `#view-github` trong `frontend/views/shared/workspace.php`.
 *   - Được điều khiển bởi `frontend/public/github/forks/create-fork.js` và trang
 *     trí bởi `frontend/public/github/forks/forks.css`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Panel `#gh-fork-panel` mặc định ẩn; khi bấm nút "Fork" trên một repo GitHub,
 *   panel tải danh sách tài khoản/tổ chức đích, mở khóa form để gửi yêu cầu tạo
 *   fork, và hiện nút "Kiểm tra lại fork" / "Mở fork" sau khi gửi.
 * ============================================================================
 */
?>
<?php /* Panel tạo Fork: thông tin kho nguồn, form cấu hình bản sao và nhóm nút kiểm tra/mở fork sau khi tạo */ ?>
<div id="gh-fork-panel" class="gh-create gh-fork" hidden>
  <button id="gh-fork-back" class="btn" type="button">← Repository</button>
  <h2>Create a new fork</h2>
  <p class="muted">Tạo bản sao repository trong tài khoản của bạn hoặc một tổ chức.</p>
  <p id="gh-fork-source"></p>
  <p id="gh-fork-loading" class="muted" role="status"></p>
  <button id="gh-fork-options-retry" class="btn" type="button" hidden>Tải lại lựa chọn</button>
  <div id="gh-fork-warning" class="msg-ok" role="status" hidden></div>
<?php /* Biểu mẫu chọn tài khoản đích, tên kho mới, mô tả và tùy chọn chỉ copy nhánh mặc định */ ?>
  <form id="gh-fork-form">
    <fieldset id="gh-fork-fields" class="gh-create-step" disabled>
      <legend>General</legend>
      <div class="gh-create-name-row">
        <label>Owner *<select id="gh-fork-owner" required></select></label>
        <span class="muted gh-create-slash">/</span>
        <label class="gh-create-name">Repository name *<input id="gh-fork-name" class="filter-input" type="text" required maxlength="100" pattern="[A-Za-z0-9_.\-]+" autocomplete="off"></label>
      </div>
      <label>Description<input id="gh-fork-description" class="filter-input" type="text" maxlength="350"></label>
      <p id="gh-fork-visibility" class="muted"></p>
      <label class="gh-fork-branch"><input id="gh-fork-default-only" type="checkbox" checked><span id="gh-fork-default-label">Copy the default branch only</span></label>
    </fieldset>
    <div id="gh-fork-error" class="msg-error" role="alert" hidden></div>
    <p id="gh-fork-progress" class="muted" role="status"></p>
    <div class="gh-create-submit"><button id="gh-fork-submit" class="btn btn-commit" type="submit" disabled>Create fork</button></div>
  </form>
<?php /* Hành động sau khi gửi lệnh fork bất đồng bộ trên GitHub */ ?>
  <div class="gh-fork-pending-actions">
    <button id="gh-fork-check" class="btn" type="button" hidden>Kiểm tra lại fork</button>
    <button id="gh-fork-open" class="btn btn-primary" type="button" hidden>Mở fork</button>
  </div>
</div>
