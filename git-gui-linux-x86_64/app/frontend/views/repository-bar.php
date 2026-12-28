  <header class="topbar">
    <div class="brand"><span>⎇</span><span>Git GUI</span></div>
    <form id="pick" class="repo-form">
      <input id="cwd" class="repo-input" type="text" placeholder="Nhập đường dẫn repository...">
      <button id="browse-open" class="btn" type="button">Chọn thư mục...</button>
      <button id="check-submit" class="btn btn-primary" type="submit">Kiểm tra</button>
    </form>
    <button id="open-meta" class="btn" type="button">⚙ Cấu hình Repo</button>
    <button id="toggle-theme" class="btn" type="button">☀️ Light</button>
  </header>
  <div id="check-error" class="msg-error" style="margin:6px 12px 0;flex-shrink:0;" hidden></div>
