
<?php
/*
 * ============================================================================
 * FILE: frontend/views/workspace.php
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
      <section id="side-explorer" class="side-section">
        <div class="side-head">
          <span class="side-title">EXPLORER</span>
          <span id="explorer-count" class="muted"></span>
          <button id="explorer-refresh" class="row-act" type="button">↻</button>
        </div>
        <div class="side-body">
          <input id="explorer-filter" class="filter-input" type="search" placeholder="Lọc tệp...">
          <div id="explorer-error" class="msg-error" hidden></div>
          <ul id="explorer-tree" class="tree-list"></ul>
          <div id="explorer-empty" class="muted" hidden>Không có tệp nào.</div>
        </div>
      </section>

<?php /* Sidebar 2.2: Quản lý thay đổi (Xung đột, Đã stage, Chưa stage, Tệp mới) & khung nhập Commit (changes/manage-changes.js) */ ?>
      <section id="side-changes" class="side-section is-hidden">
        <div class="side-head">
          <span class="side-title">CHANGES</span>
          <button id="status-refresh" class="row-act" type="button">↻</button>
          <button id="add-all" class="row-act" type="button">Add tất cả</button>
        </div>
        <div class="side-body">
          <div class="muted" style="margin-bottom:6px;">
            <strong id="commit-branch">HEAD</strong> · <span id="commit-counts"></span>
          </div>
          <div class="scope-bar" role="tablist" aria-label="Lọc trạng thái">
            <button class="scope-btn active" data-changes-scope="all" type="button">Tất cả</button>
            <button class="scope-btn" data-changes-scope="unstaged" type="button">Chưa stage</button>
            <button class="scope-btn" data-changes-scope="staged" type="button">Đã stage</button>
          </div>
          <div id="group-conflicted" hidden>
            <div class="grp-title"><span>Xung đột</span><span id="count-conflicted">0</span></div>
            <ul id="list-conflicted" class="file-list"></ul>
          </div>
          <div id="group-staged">
            <div class="grp-title"><span>Đã stage</span><span id="count-staged">0</span></div>
            <ul id="list-staged" class="file-list"></ul>
          </div>
          <div id="group-unstaged">
            <div class="grp-title"><span>Chưa stage</span><span id="count-unstaged">0</span></div>
            <ul id="list-unstaged" class="file-list"></ul>
          </div>
          <div id="group-untracked">
            <div class="grp-title"><span>Tệp mới</span><span id="count-untracked">0</span></div>
            <ul id="list-untracked" class="file-list"></ul>
          </div>
        </div>
        <div class="commit-box">
          <textarea id="commit-message" placeholder="Nội dung commit (Ctrl+Enter)..."></textarea>
          <button id="commit" class="btn btn-commit" type="button" disabled>Commit</button>
          <div id="commit-hint" class="muted"></div>
          <div id="commit-result" class="msg-ok" hidden></div>
        </div>
      </section>

<?php /* Sidebar 2.3: Lịch sử các commit của kho hiện tại (history/read-history.js) */ ?>
      <section id="side-history" class="side-section is-hidden">
        <div class="side-head">
          <span class="side-title">HISTORY</span>
          <button id="history-refresh" class="row-act" type="button">↻</button>
        </div>
        <div class="side-body">
          <div id="log-error" class="msg-error" hidden></div>
          <ul id="log-list" class="log-list"></ul>
          <div id="log-empty" class="muted" hidden>Chưa có commit.</div>
          <button id="log-more" class="btn" type="button" hidden>Tải thêm</button>
        </div>
      </section>

<?php /* Sidebar 2.4: Tài khoản GitHub (đăng nhập OAuth Device Flow / PAT, thẻ hồ sơ và các nút thao tác nhanh trên repo) */ ?>
      <section id="side-github" class="side-section is-hidden">
        <div class="side-head">
          <span class="side-title">GITHUB</span>
          <button id="github-refresh" class="row-act" type="button" title="Làm mới trạng thái">↻</button>
        </div>
        <div class="side-body">
          <div id="github-logged-out">
            <p class="muted gh-intro">Đăng nhập GitHub qua trình duyệt giống GitHub CLI (nhận mã một lần và xác nhận trên <code>github.com/login/device</code>).</p>

            <form id="github-device-form" class="gh-form">
              <div id="github-client-id-wrap" class="gh-form">
                <label for="github-client-id" class="muted">GitHub OAuth Client ID</label>
                <input id="github-client-id" class="filter-input" type="text" autocomplete="off" spellcheck="false" placeholder="Ov23li... (hoặc đặt biến GITHUB_CLIENT_ID)">
                <div class="muted gh-hint">Tạo miễn phí tại <code>github.com/settings/developers</code> → OAuth Apps → bật <strong>Enable Device Flow</strong>.</div>
              </div>
              <label class="gh-check">
                <input id="github-sync-identity" type="checkbox" checked>
                <span>Đồng bộ tên &amp; email sang Git config</span>
              </label>
              <button id="github-device-start-btn" class="btn btn-primary" type="submit">Đăng nhập bằng trình duyệt</button>
              <button id="github-edit-client-btn" class="btn" type="button" hidden>Đổi OAuth Client ID</button>
            </form>

            <div id="github-device-box" class="gh-device-box" hidden>
              <div class="muted">1. Sao chép mã xác nhận một lần:</div>
              <div class="gh-code-row">
                <code id="github-device-code" class="gh-device-code">----</code>
                <button id="github-copy-code" class="btn" type="button">Chép mã</button>
              </div>
              <div class="muted">2. Mở trình duyệt và nhập mã trên GitHub:</div>
              <a id="github-device-link" class="btn btn-primary gh-open-browser" href="https://github.com/login/device" target="_blank" rel="noopener noreferrer">Mở trình duyệt GitHub ↗</a>
              <div id="github-device-status" class="muted gh-meta-time">Đang chờ xác nhận trên trình duyệt…</div>
              <button id="github-device-cancel" class="btn" type="button" style="width:100%;">Hủy đăng nhập</button>
            </div>

            <details class="gh-pat-details">
              <summary class="muted">Hoặc đăng nhập bằng Token (PAT)</summary>
              <form id="github-login-form" class="gh-form" style="margin-top:8px;">
                <label for="github-token" class="muted">Personal Access Token</label>
                <div class="gh-token-row">
                  <input id="github-token" class="filter-input" type="password" autocomplete="off" spellcheck="false" placeholder="ghp_... hoặc github_pat_...">
                  <button id="github-toggle-token" class="btn" type="button" title="Hiện/ẩn token">Hiện</button>
                </div>
                <button id="github-login-btn" class="btn" type="submit">Đăng nhập bằng Token</button>
              </form>
            </details>
          </div>

          <div id="github-logged-in" hidden>
            <div class="gh-card">
              <img id="github-avatar" class="gh-avatar" alt="Avatar GitHub" hidden>
              <div class="gh-profile-meta">
                <div class="gh-name-row">
                  <strong id="github-name"></strong>
                  <span class="gh-status-pill">Đã đăng nhập</span>
                </div>
                <div id="github-login" class="muted"></div>
                <div id="github-email" class="muted"></div>
              </div>
            </div>
            <div id="github-logged-at" class="muted gh-meta-time"></div>
            <div id="github-account-actions" class="gh-form">
              <button id="github-create-repo" class="btn btn-primary" type="button">Tạo repo</button>
              <button id="github-find-repo" class="btn" type="button">Tìm repo</button>
              <button id="github-logout-btn" class="btn btn-danger" type="button" style="width:100%;">Đăng xuất</button>
            </div>
            <div id="github-repo-actions" class="gh-form" hidden>
              <button id="github-push-btn" class="btn btn-primary" type="button" hidden disabled title="Chưa có commit để push">Push</button>
              <button id="github-branch-btn" class="btn" type="button" hidden disabled title="Mở repository để quản lý nhánh">Branch</button>
              <button id="github-issue-btn" class="btn" type="button" disabled title="Mở repository để xem Issues và Labels">Issue</button>
              <button id="github-fork-btn" class="btn" type="button" disabled hidden>Fork</button>
              <div id="github-manage-wrap" class="gh-manage-wrap" hidden><button id="github-manage-btn" class="btn" type="button" aria-haspopup="menu" aria-expanded="false" disabled title="Quản lý repository">Manage ▾</button><div id="github-manage-menu" class="gh-manage-menu" role="menu" hidden><button id="github-collaborators-btn" type="button" role="menuitem">Collaborators</button></div></div>
            </div>
          </div>

          <div id="github-result" class="msg-ok" hidden></div>
          <div id="github-error" class="msg-error" hidden></div>
        </div>
      </section>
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
      <section id="view-code" class="view-pane">
        <form id="code-form" class="toolbar">
          <input id="code-file" type="text" aria-label="Đường dẫn tệp, nhấn Enter để mở" placeholder="Đường dẫn tệp..." style="min-width:220px;">
          <button id="code-edit-btn" class="btn" type="button" hidden>Chỉnh sửa</button>
          <button id="code-save-btn" class="btn btn-primary" type="button" hidden disabled>Lưu</button>
          <button id="code-cancel-btn" class="btn" type="button" hidden>Hủy</button>
        </form>
        <div id="code-meta" class="muted">Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.</div>
        <div id="code-error" class="msg-error" hidden></div>
        <div id="code-result" class="msg-ok" hidden></div>
        <div id="code-output" hidden>
          <table class="code-table"><tbody id="code-body"></tbody></table>
        </div>
        <div id="code-editor-wrap" class="code-editor-wrap" hidden>
          <textarea id="code-editor" class="code-editor" spellcheck="false" aria-label="Nội dung mã nguồn đang chỉnh sửa"></textarea>
        </div>
      </section>

<?php /* Màn hình 3.2: So sánh thay đổi 2 cột Trước/Sau theo chế độ Worktree / Staged / 1 Commit / A → B (history/compare-changes.js & render-diff.js) */ ?>
      <section id="view-diff" class="view-pane is-hidden">
        <form id="diff-form" class="toolbar">
          <select id="diff-mode">
            <option value="worktree">Chưa stage (Worktree)</option>
            <option value="staged">Đã stage (Index)</option>
            <option value="commit">Một commit</option>
            <option value="commits" selected>So sánh A → B</option>
          </select>
          <span id="diff-from-wrap">
            <label for="diff-from-choice">Commit A</label>
            <select id="diff-from-choice">
              <option value="">Chọn mã commit</option>
              <option value=":manual:">Nhập mã khác…</option>
            </select>
            <input id="diff-from" type="text" aria-label="Nhập mã commit A" placeholder="Mã commit A" hidden>
          </span>
          <span id="diff-to-wrap" hidden>
            <label id="diff-to-label" for="diff-to-choice">Commit B</label>
            <select id="diff-to-choice">
              <option value="">Chọn mã commit</option>
              <option value=":manual:">Nhập mã khác…</option>
            </select>
            <input id="diff-to" type="text" aria-label="Nhập mã commit B" placeholder="Mã commit B" hidden>
          </span>
          <label id="diff-file-filter" class="diff-file-filter">
            <input id="diff-selected-only" type="checkbox" disabled>
            Chỉ tệp đang chọn
          </label>
        </form>
        <div id="diff-commit-bar" class="muted" hidden>
          <span id="diff-commit-meta"></span>
        </div>
        <div id="diff-summary" class="muted"></div>
        <div id="diff-error" class="msg-error" hidden></div>
        <div id="diff-output" class="diff-results" hidden></div>
      </section>

<?php /* Màn hình 3.3: Khôi phục 1 tệp, nhiều tệp hoặc toàn bộ kho về một commit cũ (files/restore-files.js) */ ?>
      <section id="view-restore" class="view-pane is-hidden">
        <form id="restore-form" class="toolbar">
          <select id="restore-scope">
            <option value="file">Một tệp (file)</option>
            <option value="files">Nhiều tệp</option>
            <option value="repo">Toàn bộ repository (repo)</option>
          </select>
          <select id="restore-commit-select"></select>
          <input id="restore-hash" type="text" placeholder="Hash commit đầy đủ">
          <span id="restore-file-wrap"><input id="restore-file" type="text" placeholder="Đường dẫn tệp"></span>
          <button class="btn btn-primary" type="submit">Khôi phục</button>
        </form>
        <div id="restore-tree" class="restore-tree" hidden></div>
        <div id="restore-result" class="msg-ok" hidden></div>
        <div id="restore-error" class="msg-error" hidden></div>
      </section>

<?php /* Màn hình 3.4: Sơ đồ phân tích kiến trúc Codebase nhúng qua iframe (điều khiển bởi app.js) */ ?>
      <section id="view-analysis" class="view-pane view-pane-analysis is-hidden">
        <div id="analysis-empty" class="empty-state" hidden>
          <div class="empty-card">
            <div class="empty-ico">📂</div>
            <h3>Chưa mở repository</h3>
            <p class="muted">Hãy mở một repository để phân tích sơ đồ codebase.</p>
            <div style="margin-top:12px;display:flex;gap:8px;justify-content:center;">
              <button id="analysis-choose-repo" class="btn btn-primary" type="button">Mở thư mục…</button>
            </div>
          </div>
        </div>
        <iframe id="analysis-frame" class="analysis-frame" title="Codebase Constellation"></iframe>
      </section>

<?php /* Màn hình 3.5: Toàn bộ không gian làm việc GitHub (nhúng các màn hình con Issues, Collaborators, Forks, Branches, Push, Create, Danh sách & Chi tiết repo) */ ?>
      <section id="view-github" class="view-pane is-hidden">
        <?php require __DIR__ . '/github/issues/index.php'; ?>
        <?php require __DIR__ . '/github/collaborators/index.php'; ?>
        <?php require __DIR__ . '/github/forks/index.php'; ?>
        <?php require __DIR__ . '/github-branches.php'; ?>
        <?php require __DIR__ . '/github-push.php'; ?>
        <?php require __DIR__ . '/github-create.php'; ?>
<?php /* Panel danh sách kho GitHub của bạn + ô tìm kiếm khám phá repository/tài khoản GitHub */ ?>
        <div id="gh-repos-panel">
          <div id="gh-profile" class="gh-profile" hidden></div>
          <div class="gh-repos-header">
            <div>
              <h3 id="gh-repos-title" class="gh-repos-title">Repository GitHub của bạn</h3>
              <div id="gh-repos-summary" class="muted">Đăng nhập GitHub ở cột bên trái để xem danh sách repository.</div>
            </div>
            <div class="gh-repos-controls toolbar" style="margin:0;">
              <button id="gh-profile-back" class="btn" type="button" hidden>Repo của tôi</button>
              <form id="gh-discovery-form" class="gh-discovery-form" role="search">
                <div class="gh-discovery-field">
                  <input id="gh-repos-filter" class="filter-input" type="search" placeholder="Tên repo, username hoặc link GitHub…" aria-label="Tìm repository, tài khoản hoặc link GitHub" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="gh-discovery-options" aria-expanded="false" aria-describedby="gh-discovery-hint">
                  <div id="gh-discovery-popup" class="gh-discovery-popup" hidden>
                    <div id="gh-discovery-status" class="muted" role="status"></div>
                    <div id="gh-discovery-options" role="listbox" aria-label="Gợi ý repository và tài khoản"></div>
                  </div>
                </div>
                <button id="gh-discovery-submit" class="btn btn-primary" type="submit">Tìm</button>
              </form>
              <select id="gh-repos-visibility" aria-label="Lọc chế độ hiển thị">
                <option value="all">Tất cả</option>
                <option value="public">Public</option>
                <option value="private">Private</option>
              </select>
              <button id="gh-repos-refresh" class="btn" type="button">↻ Tải lại</button>
            </div>
          </div>
          <p id="gh-discovery-hint" class="muted gh-discovery-hint">Nhập tên để lọc và xem gợi ý GitHub; dùng owner/repo hoặc @username rồi Enter để mở trực tiếp.</p>
          <div id="gh-repos-error" class="msg-error" hidden></div>
          <div id="gh-repos-empty" class="empty-state" hidden>
            <div class="empty-card">
              <div class="empty-ico">📦</div>
              <h3 id="gh-repos-empty-title">Chưa đăng nhập GitHub</h3>
              <p id="gh-repos-empty-desc" class="muted">Hãy đăng nhập tài khoản GitHub ở bảng bên trái để liệt kê các repository đã tạo.</p>
            </div>
          </div>
          <ul id="gh-repos-list" class="gh-repos-grid" hidden></ul>
          <button id="gh-profile-more" class="btn" type="button" hidden>Tải thêm repo</button>
        </div>

<?php /* Panel chi tiết một kho GitHub: cây thư mục, xem tệp, README, menu Clone/ZIP, lịch sử commit và cột About/Contributors/Languages */ ?>
        <div id="gh-repo-detail" hidden>
          <?php require __DIR__ . "/github/history/index.php"; ?>
          <div class="gh-detail-header">
            <div class="gh-detail-title-group">
              <button id="gh-detail-back" class="btn" type="button">← Danh sách</button>
              <img id="gh-detail-avatar" class="gh-detail-avatar" alt="" hidden>
              <h2 id="gh-detail-name" class="gh-detail-title"></h2>
              <span id="gh-detail-vis" class="gh-repo-badge"></span>
            </div>
            <div class="gh-detail-header-stats">
              <span class="gh-stat-pill">Watch <strong id="gh-pill-watch">0</strong></span>
              <span class="gh-stat-pill">Fork <strong id="gh-pill-fork">0</strong></span>
              <span class="gh-stat-pill">★ Star <strong id="gh-pill-star">0</strong></span>
            </div>
          </div>

          <div id="gh-detail-error" class="msg-error" hidden></div>
          <div id="gh-detail-result" class="msg-ok" hidden></div>

          <div class="gh-detail-layout">
            <div class="gh-detail-main">
              <div class="gh-detail-toolbar toolbar">
                <select id="gh-detail-branch" aria-label="Chọn nhánh"></select>
                <span id="gh-detail-branches-count" class="muted"></span>
                <span id="gh-detail-tags-count" class="muted"></span>
                <span style="flex:1;"></span>
                <input id="gh-detail-file-filter" type="search" placeholder="Go to file..." style="width:190px;">
                <div id="gh-code-menu-wrap" class="gh-code-menu-wrap">
                  <button id="gh-detail-code-btn" class="btn btn-commit" type="button" aria-haspopup="menu" aria-expanded="false">&lt;&gt; Code ▾</button>
                  <div id="gh-code-menu" class="gh-code-menu" role="menu" hidden>
                    <div class="gh-code-menu-head muted">Nhánh: <code id="gh-code-branch"></code></div>
                    <button id="gh-code-clone-btn" class="gh-code-menu-item" type="button" role="menuitem">
                      <strong>⬇ Clone</strong>
                      <span class="muted">Tự động git clone nhánh này vào thư mục Downloads</span>
                    </button>
                    <button id="gh-code-zip-btn" class="gh-code-menu-item" type="button" role="menuitem">
                      <strong>📦 Tải ZIP</strong>
                      <span id="gh-code-zip-name" class="muted"></span>
                    </button>
                  </div>
                </div>
              </div>

              <nav id="gh-detail-breadcrumb" class="gh-breadcrumb" aria-label="Đường dẫn thư mục" hidden></nav>

              <div id="gh-detail-files-box" class="gh-files-box">
                <div id="gh-detail-commit" class="gh-commit-bar">
                  <div class="gh-commit-left">
                    <img id="gh-commit-avatar" class="gh-mini-avatar" alt="" hidden>
                    <strong id="gh-commit-author"></strong>
                    <span id="gh-commit-msg" class="muted gh-commit-msg"></span>
                  </div>
                  <div class="gh-commit-right muted">
                    <code id="gh-commit-sha"></code>
                    <span id="gh-commit-date"></span>
                    <button id="gh-commit-history" class="row-act" type="button" disabled>◷ History</button>
                  </div>
                </div>
                <div id="gh-detail-loading" class="gh-entries-empty muted" hidden>Đang tải nội dung repository…</div>
                <ul id="gh-detail-entries" class="gh-entries-list"></ul>
              </div>

              <div id="gh-detail-file-viewer" class="gh-files-box" hidden>
                <div class="gh-commit-bar">
                  <div class="gh-commit-left">
                    <button id="gh-file-back" class="row-act" type="button">← Thư mục</button>
                    <strong id="gh-file-title"></strong>
                    <span id="gh-file-meta" class="muted"></span>
                  </div>
                </div>
                <div id="gh-file-content-wrap" class="gh-file-content-wrap"></div>
              </div>

              <div id="gh-detail-readme-card" class="gh-files-box" style="margin-top:14px;" hidden>
                <div class="gh-commit-bar">
                  <strong id="gh-detail-readme-title">README.md</strong>
                </div>
                <pre id="gh-detail-readme-body" class="gh-readme-body"></pre>
              </div>
            </div>

            <aside class="gh-detail-aside">
              <div class="gh-aside-block">
                <h4 class="gh-aside-title">About</h4>
                <p id="gh-about-desc" class="gh-about-desc muted"></p>
                <ul class="gh-about-meta">
                  <li id="gh-about-readme-row" hidden>📖 Readme</li>
                  <li id="gh-about-license-row" hidden>⚖️ <span id="gh-about-license"></span></li>
                  <li>★ <strong id="gh-about-stars">0</strong> stars</li>
                  <li>👁 <strong id="gh-about-watching">0</strong> watching</li>
                  <li>⑂ <strong id="gh-about-forks">0</strong> forks</li>
                </ul>
              </div>

              <div class="gh-aside-block">
                <h4 class="gh-aside-title">Contributors <span id="gh-contrib-count" class="gh-repo-badge">0</span></h4>
                <ul id="gh-about-contributors" class="gh-contrib-list"></ul>
              </div>

              <div id="gh-lang-block" class="gh-aside-block" hidden>
                <h4 class="gh-aside-title">Languages</h4>
                <div id="gh-lang-bar" class="gh-lang-bar"></div>
                <ul id="gh-lang-list" class="gh-lang-list"></ul>
              </div>
            </aside>
          </div>
        </div>
      </section>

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
