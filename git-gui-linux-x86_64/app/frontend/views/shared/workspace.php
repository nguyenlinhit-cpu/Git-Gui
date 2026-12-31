
<?php
/*
 * ============================================================================
 * FILE: frontend/views/shared/workspace.php
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "khu vực làm việc trung tâm" chiếm gần như toàn bộ màn hình ứng dụng.
 *   Nó chia làm 3 cột từ trái sang phải (giống giao diện VS Code):
 *   1. Thanh biểu tượng ngoài cùng bên trái (Activity Bar): chuyển giữa 5 khu vực
 *      Explorer, Changes, History, Phân tích Codebase và GitHub.
 *   2. Cột thanh bên (Sidebar): hiển thị nội dung tương ứng với nút đang chọn
 *      (cây tệp, danh sách thay đổi + khung Commit, lịch sử commit, hoặc tài khoản GitHub).
 *   3. Khu vực nội dung chính (Main): hiển thị Xem mã nguồn & Blame, So sánh Diff,
 *      Khôi phục tệp, khung iframe Phân tích Codebase, và toàn bộ màn hình GitHub.
 *   Ngoài ra còn có thẻ `#not-repo-card` hiện ra khi thư mục đang chọn chưa phải kho Git.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng bởi `frontend/public/index.php`.
 *   - Tự nhúng tiếp 7 file giao diện con của GitHub: `github/issues/index.php`,
 *     `github/collaborators/index.php`, `github/forks/index.php`, `github-branches.php`,
 *     `github-push.php`, `github-create.php`, và `github/history/index.php`.
 *   - Được điều khiển bởi `app.js` (chuyển tab) cùng toàn bộ các script trong
 *     `frontend/public/files/`, `changes/`, `history/`, `repository/` và `github/`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Tất cả các màn hình con được dựng sẵn trong HTML và ẩn/hiện tức thì bằng lớp
 *   `is-hidden` hoặc thuộc tính `hidden` khi người dùng chuyển tab hoặc mở kho.
 * ============================================================================
 */
?>
<div id="workspace" class="shell">
<?php /* Khối 1: Thanh biểu tượng điều hướng bên trái (Explorer, Changes, History, Analysis, GitHub) */ ?>
    <nav class="activity-bar" aria-label="Điều hướng">
      <button class="act-btn active" data-side-tab="explorer" title="Explorer"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></button>
      <button class="act-btn" data-side-tab="changes" title="Changes"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="8" r="2.5"/><path d="M6 8.5v7"/><path d="M18 10.5c0 4-3 5-9.5 6"/></svg><span id="badge-changes" class="act-badge" hidden>0</span></button>
      <button class="act-btn" data-side-tab="history" title="History"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg></button>
      <button class="act-btn" type="button" data-side-tab="analysis" title="Phân tích Codebase"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><line x1="8.2" y1="7.2" x2="10.8" y2="15.8"/><line x1="15.8" y1="7.2" x2="13.2" y2="15.8"/><line x1="8.5" y1="6" x2="15.5" y2="6"/></svg></button>
      <button class="act-btn" type="button" data-side-tab="github" title="GitHub"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 19c-5 1.5-5-2.5-7-3m14 6v-3.87a3.37 3.37 0 0 0-.94-2.61c3.14-.35 6.44-1.54 6.44-7A5.44 5.44 0 0 0 20 4.77 5.07 5.07 0 0 0 19.91 1S18.73.65 16 2.48a13.38 13.38 0 0 0-7 0C6.27.65 5.09 1 5.09 1A5.07 5.07 0 0 0 5 4.77a5.44 5.44 0 0 0-1.5 3.78c0 5.42 3.3 6.61 6.44 7A3.37 3.37 0 0 0 9 18.13V22"/></svg><span id="badge-github" class="gh-dot" hidden></span></button>
      <span class="act-spacer"></span>
    </nav>

<?php /* Khối 2: Cột thanh bên (Sidebar) chứa 4 bảng con: Explorer, Changes, History và GitHub */ ?>
    <aside class="sidebar">
<?php /* Sidebar 2.1: Cây thư mục Explorer & ô tìm kiếm tệp (điều khiển bởi files/browse-files.js) */ ?>
<?php require __DIR__ . '/../git/files/sidebar.php'; ?>

<?php /* Sidebar 2.2: Quản lý thay đổi (Xung đột, Đã stage, Chưa stage, Tệp mới) & khung nhập Commit (changes/manage-changes.js) */ ?>
<?php require __DIR__ . '/../git/changes/sidebar.php'; ?>

<?php /* Sidebar 2.3: Lịch sử các commit của kho hiện tại (history/read-history.js) */ ?>
<?php require __DIR__ . '/../git/history/sidebar.php'; ?>

<?php /* Sidebar 2.4: Tài khoản GitHub (đăng nhập OAuth Device Flow / PAT, thẻ hồ sơ và các nút thao tác nhanh trên repo) */ ?>
<?php require __DIR__ . '/../github/auth/sidebar.php'; ?>
    </aside>

<?php /* Khối 3: Vùng nội dung chính bên phải (Main Area) */ ?>
    <main class="main">
<?php /* Thanh chuyển 3 tab nội dung cục bộ (Code & Blame, So sánh, Khôi phục) và nút Stage nhanh */ ?>
      <div class="main-tabs">
        <button class="main-tab active" data-main-tab="code" type="button">Code & Blame</button>
        <button class="main-tab" data-main-tab="diff" type="button">So sánh</button>
        <button class="main-tab" data-main-tab="restore" type="button">Khôi phục</button>
        <div class="main-tabs-right">
          <button id="code-stage-btn" class="btn" type="button">Stage tệp</button>
        </div>
      </div>

<?php /* Màn hình 3.1: Xem mã nguồn có tô màu cú pháp, chỉnh sửa/lưu và thông tin tác giả từng dòng (files/read-file.js) */ ?>
<?php require __DIR__ . '/../git/files/index.php'; ?>

<?php /* Màn hình 3.2: So sánh thay đổi 2 cột Trước/Sau theo chế độ Worktree / Staged / 1 Commit / A → B (history/compare-changes.js & render-diff.js) */ ?>
<?php require __DIR__ . '/../git/history/diff.php'; ?>

<?php /* Màn hình 3.3: Khôi phục 1 tệp, nhiều tệp hoặc toàn bộ kho về một commit cũ (files/restore-files.js) */ ?>
<?php require __DIR__ . '/../git/files/restore.php'; ?>

<?php /* Màn hình 3.4: Sơ đồ phân tích kiến trúc Codebase nhúng qua iframe (điều khiển bởi app.js) */ ?>
<?php require __DIR__ . '/../code-analysis/index.php'; ?>

<?php /* Màn hình 3.5: Toàn bộ không gian làm việc GitHub (nhúng các màn hình con Issues, Collaborators, Forks, Branches, Push, Create, Danh sách & Chi tiết repo) */ ?>
<?php require __DIR__ . '/../github/workspace.php'; ?>

    </main>
  </div>

<?php /* Khối 4: Màn hình nhắc khởi tạo kho Git (`git init`) hiện ra khi thư mục người dùng chọn chưa phải repo Git */ ?>
      <div id="not-repo-card" class="empty-state" hidden>
        <div class="empty-card">
          <div class="empty-ico">📄</div>
          <h3>Chưa mở repository Git</h3>
          <p class="muted">Thư mục <code id="not-repo-path"></code> chưa phải git repo.</p>
          <label><input id="init-add" type="checkbox"> Stage toàn bộ tệp sau khi init</label>
          <div style="margin-top:12px;display:flex;gap:8px;justify-content:center;">
            <button id="init" class="btn btn-primary" type="button">Khởi tạo repo</button>
            <button class="btn" type="button" onclick="document.getElementById('browse-open').click()">Mở thư mục khác...</button>
          </div>
          <div id="init-result" class="msg-ok" hidden></div>
        </div>
      </div>
</div>
