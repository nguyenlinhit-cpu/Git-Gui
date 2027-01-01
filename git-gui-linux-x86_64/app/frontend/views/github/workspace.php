<?php
/**
 * Làm gì: Ghép các màn hình GitHub và hiển thị danh sách kho, tìm kiếm, chi tiết kho.
 * Dùng đến:
 * - frontend/views/github/issues/index.php: ghép phần giao diện này.
 * - frontend/views/github/collaborators/index.php: ghép phần giao diện này.
 * - frontend/views/github/forks/index.php: ghép phần giao diện này.
 * - frontend/views/github/branches/index.php: ghép phần giao diện này.
 * - frontend/views/github/push/index.php: ghép phần giao diện này.
 * - frontend/views/github/repositories/create.php: ghép phần giao diện này.
 */
?>
      <section id="view-github" class="view-pane is-hidden">
        <?php require __DIR__ . '/issues/index.php'; ?>
        <?php require __DIR__ . '/collaborators/index.php'; ?>
        <?php require __DIR__ . '/forks/index.php'; ?>
        <?php require __DIR__ . '/branches/index.php'; ?>
        <?php require __DIR__ . '/push/index.php'; ?>
        <?php require __DIR__ . '/repositories/create.php'; ?>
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
          <?php require __DIR__ . "/history/index.php"; ?>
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
