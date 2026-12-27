  <div id="workspace" class="shell">
    <nav class="activity-bar" aria-label="Điều hướng">
      <button class="act-btn active" data-side-tab="explorer" title="Explorer"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></button>
      <button class="act-btn" data-side-tab="changes" title="Changes"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="8" r="2.5"/><path d="M6 8.5v7"/><path d="M18 10.5c0 4-3 5-9.5 6"/></svg><span id="badge-changes" class="act-badge" hidden>0</span></button>
      <button class="act-btn" data-side-tab="history" title="History"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg></button>
      <button class="act-btn" type="button" data-side-tab="analysis" title="Phân tích Codebase"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><line x1="8.2" y1="7.2" x2="10.8" y2="15.8"/><line x1="15.8" y1="7.2" x2="13.2" y2="15.8"/><line x1="8.5" y1="6" x2="15.5" y2="6"/></svg></button>
      <button class="act-btn" type="button" data-side-tab="github" title="GitHub"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.53 1.032 1.53 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0 1 12 6.844a9.59 9.59 0 0 1 2.504.337c1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.02 10.02 0 0 0 22 12.017C22 6.484 17.522 2 12 2Z"/></svg></button>
      <span class="act-spacer"></span>
      <button class="act-btn" type="button" onclick="document.getElementById('repo-modal').showModal()" title="Tài khoản / Repo">👤</button>
    </nav>

    <aside class="sidebar">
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
    </aside>

    <main class="main">
      <div class="main-tabs">
        <button class="main-tab active" data-main-tab="code" type="button">Code & Blame</button>
        <button class="main-tab" data-main-tab="diff" type="button">So sánh</button>
        <button class="main-tab" data-main-tab="restore" type="button">Khôi phục</button>
        <div class="main-tabs-right">
          <button id="code-stage-btn" class="btn" type="button">Stage tệp</button>
        </div>
      </div>

      <section id="view-code" class="view-pane">
        <form id="code-form" class="toolbar">
          <input id="code-file" type="text" aria-label="Đường dẫn tệp, nhấn Enter để mở" placeholder="Đường dẫn tệp..." style="min-width:220px;">
        </form>
        <div id="code-meta" class="muted">Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.</div>
        <div id="code-error" class="msg-error" hidden></div>
        <div id="code-output" hidden>
          <table class="code-table"><tbody id="code-body"></tbody></table>
        </div>
      </section>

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

      <section id="view-analysis" class="view-pane view-pane-analysis is-hidden">
        <div id="analysis-empty" class="empty-state">
          <div class="empty-card">
            <div class="empty-ico">📂</div>
            <h3>Chưa mở repository</h3>
            <p class="muted">Hãy mở một repository để phân tích sơ đồ codebase.</p>
            <div style="margin-top:12px;display:flex;gap:8px;justify-content:center;">
              <button id="analysis-choose-repo" class="btn btn-primary" type="button">Mở thư mục…</button>
            </div>
          </div>
        </div>
        <div id="analysis-ready" class="analysis-frame-wrap" hidden>
          <iframe id="analysis-frame" class="analysis-frame" title="Phân tích Codebase" src="about:blank"></iframe>
        </div>
      </section>

      <section id="view-github" class="view-pane is-hidden">
        <div class="gh-header-card">
          <div class="gh-header-main">
            <div>
              <h2 class="gh-title">GitHub &amp; Đồng bộ Remote</h2>
              <p id="gh-auth-summary" class="muted">Đang kiểm tra GitHub CLI (gh)...</p>
            </div>
            <div class="gh-header-actions">
              <span id="gh-auth-badge" class="gh-pill">Đang kiểm tra</span>
              <button id="gh-refresh" class="btn" type="button">↻ Làm mới</button>
            </div>
          </div>
          <div id="gh-auth-error" class="msg-error" hidden></div>
        </div>

        <div class="gh-grid">
          <div class="gh-col">
            <section class="gh-card">
              <div class="gh-card-head">
                <h3>Repository đang mở &amp; Đồng bộ</h3>
                <span id="gh-repo-badge" class="gh-pill">Chưa rõ</span>
              </div>
              <div id="gh-repo-summary" class="gh-kv"></div>
              <div id="gh-repo-error" class="muted" hidden></div>

              <div id="gh-sync-box" class="gh-subbox" hidden>
                <div class="gh-subhead">Đồng bộ Remote (Fetch / Pull / Push)</div>
                <div class="gh-form-row">
                  <label class="gh-field">
                    <span>Remote</span>
                    <select id="gh-sync-remote"></select>
                  </label>
                  <label class="gh-field">
                    <span>Nhánh</span>
                    <input id="gh-sync-branch" class="repo-input" type="text" placeholder="main">
                  </label>
                </div>
                <label class="gh-check">
                  <input id="gh-sync-upstream" type="checkbox">
                  Đặt upstream (<code>-u</code>) khi Push nhánh mới
                </label>
                <div class="gh-btn-row">
                  <button class="btn" type="button" data-sync-action="fetch">Fetch</button>
                  <button class="btn" type="button" data-sync-action="pull">Pull</button>
                  <button class="btn btn-primary" type="button" data-sync-action="push">Push</button>
                </div>
                <div id="gh-sync-ok" class="msg-ok" hidden></div>
                <div id="gh-sync-err" class="msg-error" hidden></div>
              </div>

              <div id="gh-publish-box" class="gh-subbox" hidden>
                <div class="gh-subhead">Đăng repository local lên GitHub</div>
                <form id="gh-publish-form" class="gh-stack">
                  <div class="gh-form-row">
                    <label class="gh-field">
                      <span>Tên repository</span>
                      <input id="gh-publish-name" class="repo-input" type="text" placeholder="ten-du-an" required>
                    </label>
                    <label class="gh-field">
                      <span>Quyền xem</span>
                      <select id="gh-publish-vis">
                        <option value="private">Private</option>
                        <option value="public">Public</option>
                      </select>
                    </label>
                  </div>
                  <label class="gh-check">
                    <input id="gh-publish-push" type="checkbox" checked>
                    Push commit hiện tại ngay sau khi tạo
                  </label>
                  <div>
                    <button id="gh-publish-btn" class="btn btn-primary" type="submit">Tạo trên GitHub</button>
                  </div>
                </form>
                <div id="gh-publish-ok" class="msg-ok" hidden></div>
                <div id="gh-publish-err" class="msg-error" hidden></div>
              </div>
            </section>
          </div>

          <div class="gh-col">
            <section class="gh-card">
              <div class="gh-card-head">
                <h3>Clone từ GitHub về máy</h3>
              </div>
              <form id="gh-clone-form" class="gh-stack">
                <label class="gh-field">
                  <span>Repository (owner/repo)</span>
                  <input id="gh-clone-repo" class="repo-input" type="text" placeholder="LoiHoRyan/Git-Gui" required>
                </label>
                <label class="gh-field">
                  <span>Thư mục chứa</span>
                  <div class="gh-inline">
                    <input id="gh-clone-parent" class="repo-input" type="text" placeholder="Thư mục đích..." required>
                    <button id="gh-clone-pick" class="btn" type="button">Chọn…</button>
                  </div>
                </label>
                <label class="gh-field">
                  <span>Tên thư mục mới (tùy chọn)</span>
                  <input id="gh-clone-folder" class="repo-input" type="text" placeholder="Mặc định theo tên repo">
                </label>
                <div>
                  <button id="gh-clone-btn" class="btn btn-primary" type="submit">Clone &amp; Mở repo</button>
                </div>
              </form>
              <div id="gh-clone-ok" class="msg-ok" hidden></div>
              <div id="gh-clone-err" class="msg-error" hidden></div>

              <div class="gh-subbox">
                <div class="gh-subhead gh-inline-between">
                  <span>Repository của bạn trên GitHub</span>
                  <button id="gh-repos-refresh" class="row-act" type="button">↻ Tải lại</button>
                </div>
                <input id="gh-repo-filter" class="filter-input" type="search" placeholder="Tìm nhanh repository...">
                <div id="gh-repos-error" class="msg-error" hidden></div>
                <ul id="gh-repo-list" class="gh-repo-list"></ul>
              </div>
            </section>
          </div>
        </div>
      </section>

    </main>
  </div>

      <div id="not-repo-card" class="empty-state" hidden>
        <div class="empty-card">
          <div class="empty-ico">📄</div>
          <h3>Chưa mở repository Git</h3>
          <p class="muted">Thư mục <code id="not-repo-path"></code> chưa phải git repo.</p>
          <label><input id="init-add" type="checkbox"> Stage toàn bộ tệp sau khi init</label>
          <div style="margin-top:12px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap;">
            <button id="init" class="btn btn-primary" type="button">Khởi tạo repo</button>
            <button class="btn" type="button" onclick="document.getElementById('browse-open').click()">Mở thư mục khác...</button>
            <button id="not-repo-github" class="btn" type="button">Clone từ GitHub…</button>
          </div>
          <div id="init-result" class="msg-ok" hidden></div>
        </div>
      </div>
</div>
