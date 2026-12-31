<?php
/**
 * Làm gì: Hiển thị tài khoản GitHub và các lựa chọn đăng nhập, đăng xuất.
 */
?>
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
