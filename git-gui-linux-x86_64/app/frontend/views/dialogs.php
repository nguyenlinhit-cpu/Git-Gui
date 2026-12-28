  <dialog id="repo-modal">
    <h3>Cấu hình Repository & Danh tính</h3>
    <p id="roots" class="muted"></p>
    <table id="info" class="code-table" hidden></table>
    <p id="modal-init-hint" class="warn-text" hidden>Thư mục hiện tại chưa phải repo Git.</p>
    <form id="identity" style="display:flex;flex-direction:column;gap:8px;margin-top:10px;">
      <input id="identity-name" class="repo-input" type="text" placeholder="user.name">
      <input id="identity-email" class="repo-input" type="email" placeholder="user.email">
      <div id="identity-badge" class="warn-text" hidden>Chưa cấu hình danh tính</div>
      <div id="identity-status" class="muted"></div>
      <div id="identity-error" class="msg-error" hidden></div>
      <div style="display:flex;gap:8px;justify-content:flex-end;">
        <button class="btn btn-primary" type="submit">Lưu danh tính</button>
        <button id="repo-modal-close" class="btn" type="button">Đóng</button>
      </div>
    </form>
  </dialog>

  <dialog id="browser">
    <h3>Chọn thư mục</h3>
    <div id="browse-path" class="muted"></div>
    <div id="browse-error" class="msg-error" hidden></div>
    <ul id="browse-list" class="browse-list"></ul>
    <div style="display:flex;gap:8px;justify-content:flex-end;">
      <button id="browse-up" class="btn" type="button">Lên</button>
      <button id="browse-choose" class="btn btn-primary" type="button">Chọn</button>
      <button id="browse-close" class="btn" type="button">Đóng</button>
    </div>
  </dialog>

  <dialog id="restore-dialog">
    <h3>Xác nhận khôi phục</h3>
    <p>Repo: <code id="rd-cwd"></code></p>
    <p>Phạm vi: <strong id="rd-scope"></strong></p>
    <p>Commit: <code id="rd-hash"></code></p>
    <ul id="rd-files" class="restore-tree" aria-label="Tệp sẽ khôi phục" hidden></ul>
    <div style="display:flex;gap:8px;justify-content:flex-end;">
      <button id="rd-cancel" class="btn" type="button">Huỷ</button>
      <button id="rd-confirm" class="btn btn-primary" type="button">Xác nhận</button>
    </div>
  </dialog>

  <dialog id="status-detail-dialog">
    <h3>Chi tiết trạng thái</h3>
    <pre id="status-detail-text" class="diff-output"></pre>
    <div style="display:flex;justify-content:flex-end;margin-top:8px;">
      <button id="status-detail-close" class="btn" type="button">Đóng</button>
    </div>
  </dialog>
