<?php
/*
 * ============================================================================
 * FILE: frontend/views/github/push/index.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp giao diện đẩy mã nguồn (Push commits) từ một thư mục Git trên máy
 *   tính lên một nhánh đích trên GitHub. Người dùng có thể chọn thư mục nguồn,
 *   nhánh đích, xem trước danh sách tệp, sửa thông điệp commit, và chọn gửi
 *   1 tệp / Toàn bộ tệp / Nhiều tệp tích chọn trên cây thư mục.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào `#view-github` trong `frontend/views/shared/workspace.php`.
 *   - Được điều khiển bởi `frontend/public/github/push/push-commits.js` và dùng
 *     hàm chọn thư mục từ `choose-folder.js`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Mặc định ẩn (`hidden`). Khi bấm nút "Push" ở cột GitHub, panel hiện ra để
 *   người dùng xem trước và xác nhận đẩy thay đổi lên nhánh GitHub đã chọn.
 * ============================================================================
 */
?>
<?php /* Panel Push commits lên GitHub: chọn thư mục nguồn, nhánh đích, nội dung commit và phạm vi tệp gửi */ ?>
<section id="gh-push-panel" class="gh-create" hidden aria-labelledby="gh-push-title">
  <button id="gh-push-back" class="btn" type="button">← Repository</button>
  <h2 id="gh-push-title">Push commits</h2>
  <p id="gh-push-summary" class="muted" role="status"></p>
  <form id="gh-push-form" class="gh-form">
<?php /* Chọn kho Git nguồn trên máy và nhánh đích trên GitHub */ ?>
    <label for="gh-push-source">Thư mục Git nguồn</label>
    <input id="gh-push-source" type="text" readonly placeholder="Chưa chọn thư mục nguồn">
    <button id="gh-push-choose-source" class="btn" type="button">Chọn thư mục nguồn…</button>
    <label for="gh-push-branch">Nhánh đích</label>
    <select id="gh-push-branch" required aria-label="Chọn nhánh đích để push"></select>
    <button id="gh-push-preview" class="btn" type="button">Tải bản xem trước</button>
<?php /* Ô chỉnh sửa nội dung commit sẽ tạo trên nhánh đích */ ?>
    <label for="gh-push-messages">Nội dung commit gần nhất</label>
    <textarea id="gh-push-messages" rows="7" required placeholder="Nội dung commit gần nhất sẽ hiện ở đây. Bạn có thể sửa trước khi Push."></textarea>
    <p class="muted">Tạo commit riêng trên nhánh đích từ các tệp được chọn, dùng nội dung đã nhập. Commit và các thay đổi trên máy được giữ nguyên.</p>
<?php /* Bộ chọn phạm vi tệp đẩy lên (1 tệp / Toàn bộ tệp / Nhiều tệp dạng cây tích chọn) */ ?>
    <fieldset id="gh-push-files-controls" style="border:0;padding:0;margin:0;min-width:0;">
    <div id="gh-push-file-modes" class="toolbar" role="group" aria-label="Chọn tệp để gửi">
      <button class="btn" type="button" data-push-file-scope="single" aria-pressed="false">1 tệp</button>
      <button class="btn active" type="button" data-push-file-scope="all" aria-pressed="true">Toàn bộ tệp</button>
      <button class="btn" type="button" data-push-file-scope="multiple" aria-pressed="false">Nhiều tệp</button>
    </div>
    <label id="gh-push-single-wrap" hidden>Chọn một tệp<select id="gh-push-single"></select></label>
    <div id="gh-push-tree" class="restore-tree" aria-label="Cây chọn tệp để gửi" hidden></div>
    <p id="gh-push-selection-count" class="muted" role="status"></p>
    </fieldset>
<?php /* Danh sách xem trước các tệp trong commit, thông báo lỗi/kết quả và nút Push */ ?>
    <details>
      <summary id="gh-push-files-summary">Tệp trong các commit</summary>
      <pre id="gh-push-files" style="white-space:pre-wrap;overflow-wrap:anywhere;"></pre>
    </details>
    <div id="gh-push-error" class="msg-error" role="alert" hidden></div>
    <div id="gh-push-result" class="msg-ok" role="status" hidden></div>
    <button id="gh-push-send" class="btn btn-commit" type="submit" disabled>Push</button>
  </form>
</section>
