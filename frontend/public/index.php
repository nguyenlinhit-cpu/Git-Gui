<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Git GUI</title>
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('git-gui-theme');
        if (saved === 'light') document.documentElement.setAttribute('data-theme', 'light');
      } catch (e) {}
    })();
  </script>
  <style>
    :root {
      --bg: #0b0f17;
      --panel: #0f1622;
      --panel-2: #131c2b;
      --bar: #0a0e16;
      --border: #1e293b;
      --text: #e2e8f0;
      --muted: #94a3b8;
      --accent: #3b82f6;
      --accent-2: #2563eb;
      --ok: #22c55e;
      --commit-bg: #16a34a;
      --commit-hover: #15803d;
      --warn: #eab308;
      --err: #ef4444;
      --dot: #f59e0b;
      --hover: rgba(148, 163, 184, 0.10);
      --active: rgba(59, 130, 246, 0.18);
      --mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
      --sans: system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    }
    html[data-theme="light"] {
      --bg: #f8fafc;
      --panel: #ffffff;
      --panel-2: #f1f5f9;
      --bar: #e2e8f0;
      --border: #cbd5e1;
      --text: #0f172a;
      --muted: #475569;
      --accent: #2563eb;
      --accent-2: #1d4ed8;
      --hover: rgba(15, 23, 42, 0.06);
      --active: rgba(37, 99, 235, 0.14);
    }
    * { box-sizing: border-box; }
    html, body {
      margin: 0;
      height: 100%;
      background: var(--bg);
      color: var(--text);
      font-family: var(--sans);
      font-size: 13px;
    }
    .is-hidden { display: none !important; }
    .muted { color: var(--muted); }
    .warn-text { color: var(--warn); }

    .topbar {
      height: 46px;
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 0 12px;
      background: var(--bar);
      border-bottom: 1px solid var(--border);
    }
    .brand { display: flex; align-items: center; gap: 8px; font-weight: 600; white-space: nowrap; }
    .repo-form { flex: 1; display: flex; align-items: center; gap: 6px; min-width: 0; }
    .repo-input {
      flex: 1;
      min-width: 140px;
      height: 30px;
      padding: 0 10px;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: var(--panel);
      color: var(--text);
      font-family: var(--mono);
      font-size: 12px;
    }
    .btn {
      height: 30px;
      padding: 0 11px;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: var(--panel-2);
      color: var(--text);
      font-size: 12px;
      cursor: pointer;
      white-space: nowrap;
    }
    .btn:hover:not(:disabled) { background: var(--hover); }
    .btn:disabled { opacity: .45; cursor: not-allowed; }
    .btn-primary { background: var(--accent); border-color: var(--accent); color: #fff; font-weight: 500; }
    .btn-primary:hover:not(:disabled) { background: var(--accent-2); }
    .btn-commit { background: var(--commit-bg); border-color: var(--commit-bg); color: #fff; font-weight: 600; }
    .btn-commit:hover:not(:disabled) { background: var(--commit-hover); }

    .shell { height: calc(100% - 46px - 26px); display: flex; min-height: 0; }
    .activity-bar {
      width: 46px;
      background: var(--bar);
      border-right: 1px solid var(--border);
      display: flex;
      flex-direction: column;
      align-items: center;
      padding: 8px 0;
      gap: 6px;
      flex-shrink: 0;
    }
    .act-btn {
      position: relative;
      width: 36px;
      height: 36px;
      border-radius: 8px;
      border: 0;
      background: transparent;
      color: var(--muted);
      cursor: pointer;
      display: grid;
      place-items: center;
      font-size: 16px;
    }
    .act-btn:hover { background: var(--hover); color: var(--text); }
    .act-btn.active { color: var(--text); background: var(--active); box-shadow: inset 2px 0 0 var(--accent); }
    .act-badge {
      position: absolute;
      top: 3px;
      right: 3px;
      min-width: 15px;
      height: 15px;
      padding: 0 3px;
      border-radius: 999px;
      background: var(--accent);
      color: #fff;
      font-size: 10px;
      line-height: 15px;
      text-align: center;
    }
    .act-spacer { flex: 1; }

    .sidebar {
      width: 300px;
      min-width: 230px;
      max-width: 440px;
      background: var(--panel);
      border-right: 1px solid var(--border);
      display: flex;
      flex-direction: column;
      min-height: 0;
    }
    .side-section { display: flex; flex-direction: column; height: 100%; min-height: 0; }
    .side-head {
      padding: 9px 12px;
      font-size: 11px;
      font-weight: 600;
      letter-spacing: .05em;
      text-transform: uppercase;
      color: var(--muted);
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .side-title { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .side-body { flex: 1; overflow: auto; padding: 6px; }
    .filter-input {
      width: 100%;
      height: 28px;
      padding: 0 8px;
      margin-bottom: 6px;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: var(--bg);
      color: var(--text);
      font-size: 12px;
    }
    .scope-bar { display: flex; gap: 6px; margin-bottom: 8px; }
    .scope-btn {
      flex: 1;
      height: 26px;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: var(--panel-2);
      color: var(--muted);
      font-size: 11px;
      cursor: pointer;
    }
    .scope-btn.active { color: var(--text); border-color: var(--accent); background: var(--active); }

    .tree-list, .file-list, .log-list { list-style: none; margin: 0; padding: 0; }
    .tree-btn, .file-row {
      width: 100%;
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 4px 8px;
      border-radius: 5px;
      border: 0;
      background: transparent;
      color: var(--text);
      text-align: left;
      cursor: pointer;
      font-size: 12px;
    }
    .tree-btn:hover, .file-row:hover { background: var(--hover); }
    .tree-btn.selected, .file-row.selected { background: var(--active); }
    .tree-arrow { width: 12px; color: var(--muted); font-size: 10px; flex-shrink: 0; }
    .tree-ico {
      width: 16px;
      font-family: var(--mono);
      font-size: 10px;
      font-weight: 700;
      text-align: center;
      color: var(--muted);
      flex-shrink: 0;
    }
    .tree-name { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dir-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--dot); flex-shrink: 0; }
    .st-tag { font-family: var(--mono); font-size: 11px; font-weight: 700; width: 16px; text-align: center; flex-shrink: 0; }
    .st-staged { color: var(--ok); }
    .st-unstaged { color: var(--warn); }
    .st-untracked { color: #38bdf8; }
    .st-conflicted { color: var(--err); }
    .file-link {
      flex: 1; border: 0; background: transparent; color: inherit;
      text-align: left; cursor: pointer; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 0; font-size: 12px;
    }
    .row-act {
      border: 1px solid var(--border); background: var(--panel-2); color: var(--text);
      border-radius: 4px; padding: 2px 6px; font-size: 11px; cursor: pointer;
    }
    .grp-title { display: flex; justify-content: space-between; font-size: 11px; font-weight: 600; color: var(--muted); padding: 8px 4px 4px; }
    .commit-box { border-top: 1px solid var(--border); padding: 8px; background: var(--panel-2); display: flex; flex-direction: column; gap: 6px; }
    .commit-box textarea {
      width: 100%; min-height: 64px; resize: vertical; border-radius: 6px;
      border: 1px solid var(--border); background: var(--bg); color: var(--text); padding: 7px 8px; font-family: var(--sans); font-size: 12px;
    }

    .main { flex: 1; display: flex; flex-direction: column; min-width: 0; background: var(--bg); }
    .main-tabs { height: 38px; display: flex; align-items: center; border-bottom: 1px solid var(--border); background: var(--panel); padding: 0 8px; gap: 4px; }
    .main-tab { height: 36px; padding: 0 12px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--muted); cursor: pointer; font-size: 12px; font-weight: 500; }
    .main-tab.active { color: var(--text); border-bottom-color: var(--accent); }
    .main-tabs-right { margin-left: auto; display: flex; align-items: center; gap: 6px; }
    .view-pane { flex: 1; overflow: auto; padding: 14px; }

    .empty-state { height: 100%; display: grid; place-items: center; text-align: center; padding: 24px; }
    .empty-card { max-width: 420px; padding: 28px; border-radius: 10px; border: 1px solid var(--border); background: var(--panel); }
    .empty-ico { font-size: 32px; margin-bottom: 10px; }

    .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; }
    .toolbar input, .toolbar select { height: 30px; padding: 0 8px; border-radius: 6px; border: 1px solid var(--border); background: var(--panel); color: var(--text); font-size: 12px; }
    table.code-table { width: 100%; border-collapse: collapse; font-family: var(--mono); font-size: 12px; background: var(--panel); border: 1px solid var(--border); border-radius: 6px; overflow: hidden; }
    table.code-table td { padding: 2px 10px; vertical-align: top; white-space: pre-wrap; word-break: break-word; }
    table.code-table td.ln { width: 52px; color: var(--muted); text-align: right; user-select: none; border-right: 1px solid var(--border); }
    .diff-output { font-family: var(--mono); font-size: 12px; background: var(--panel); border: 1px solid var(--border); border-radius: 6px; padding: 10px; overflow: auto; }
    .diff-line { display: block; white-space: pre-wrap; }
    .diff-line-add { background: rgba(34, 197, 94, .14); color: #86efac; }
    .diff-line-del { background: rgba(239, 68, 68, .14); color: #fca5a5; }
    .diff-line-hunk { color: #93c5fd; }
    .diff-line-meta, .diff-line-file { color: var(--muted); font-weight: 600; }
    .stat-add { color: var(--ok); }
    .stat-del { color: var(--err); }

    .log-card { width: 100%; text-align: left; border: 1px solid var(--border); background: var(--panel-2); color: var(--text); border-radius: 6px; padding: 8px; margin-bottom: 6px; cursor: pointer; }
    .log-card.active { border-color: var(--accent); background: var(--active); }
    .hash-chip { font-family: var(--mono); color: #93c5fd; margin-right: 6px; }

    .msg-ok, .msg-error { padding: 8px 10px; border-radius: 6px; margin: 8px 0; white-space: pre-wrap; font-size: 12px; }
    .msg-ok { background: rgba(34, 197, 94, .15); border: 1px solid rgba(34, 197, 94, .4); }
    .msg-error { background: rgba(239, 68, 68, .15); border: 1px solid rgba(239, 68, 68, .4); }

    .statusbar { height: 26px; padding: 0 10px; background: var(--bar); border-top: 1px solid var(--border); display: flex; align-items: center; gap: 10px; font-size: 11px; color: var(--muted); }
    .status-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ok); }
    .status-dot.busy { background: var(--warn); }
    .status-dot.error { background: var(--err); }
    .status-right { margin-left: auto; display: flex; gap: 12px; font-family: var(--mono); }

    dialog { border: 1px solid var(--border); border-radius: 10px; background: var(--panel); color: var(--text); padding: 16px; max-width: 560px; width: calc(100% - 24px); }
    dialog::backdrop { background: rgba(0, 0, 0, .6); }
    .browse-list { list-style: none; margin: 8px 0; padding: 0; max-height: 280px; overflow: auto; }
    .browse-list button { width: 100%; text-align: left; padding: 6px 8px; border: 0; background: transparent; color: var(--text); cursor: pointer; }
    .browse-list button:hover { background: var(--hover); }
  .view-pane { flex: 1; min-height: 0; overflow: auto; padding: 14px; }
.toolbar { flex-shrink: 0; }
.toolbar .btn, .toolbar input, .toolbar select { flex-shrink: 0; height: 30px; }
#not-repo-card { height: calc(100% - 46px - 26px); }
      [hidden] { display: none !important; }
    html, body { height: 100%; overflow: hidden; }
    body { display: flex; flex-direction: column; }
    .topbar, .statusbar { flex-shrink: 0; }
    #workspace.shell, #not-repo-card { flex: 1; min-height: 0; height: auto; }
      /* zig-badge-v2 */
    .act-badge {
      top: -3px;
      right: -4px;
      min-width: 19px;
      height: 19px;
      padding: 0 5px;
      font-size: 10.5px;
      font-weight: 700;
      line-height: 15px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border: 2px solid var(--bar);
      background: #f97316;
      color: #fff;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.55);
    }
    .act-badge.is-danger { background: #ef4444; box-shadow: 0 0 0 1px rgba(239, 68, 68, 0.55), 0 2px 10px rgba(239, 68, 68, 0.55); }
    .act-badge.is-warn   { background: #f97316; box-shadow: 0 0 0 1px rgba(249, 115, 22, 0.55), 0 2px 10px rgba(249, 115, 22, 0.55); }
    .act-badge.is-staged { background: #16a34a; box-shadow: 0 0 0 1px rgba(22, 163, 74, 0.55), 0 2px 10px rgba(22, 163, 74, 0.50); }
    @keyframes badgePop {
      0% { transform: scale(1); }
      45% { transform: scale(1.25); }
      100% { transform: scale(1); }
    }
    .act-badge.badge-pop { animation: badgePop 0.28s ease-out; }

    .grp-title { align-items: center; }
    .grp-title > span:last-child {
      min-width: 22px;
      height: 18px;
      padding: 0 7px;
      border-radius: 999px;
      background: var(--panel-2);
      border: 1px solid var(--border);
      color: var(--muted);
      font-size: 11px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    #count-conflicted.has-count { background: #ef4444; border-color: #ef4444; color: #fff; }
    #count-staged.has-count     { background: #16a34a; border-color: #16a34a; color: #fff; }
    #count-unstaged.has-count   { background: #f59e0b; border-color: #f59e0b; color: #0b0f17; }
    #count-untracked.has-count  { background: #0284c7; border-color: #0284c7; color: #fff; }

    .cnt-chip { font-weight: 700; }
    .cnt-staged { color: #22c55e; }
    .cnt-unstaged { color: #f59e0b; }
    .cnt-untracked { color: #38bdf8; }
    .cnt-zero { color: var(--muted); font-weight: 400; }
  </style>
</head>
<body>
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

  <div id="workspace" class="shell">
    <nav class="activity-bar" aria-label="Điều hướng">
      <button class="act-btn active" data-side-tab="explorer" title="Explorer"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></button>
      <button class="act-btn" data-side-tab="changes" title="Changes"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="8" r="2.5"/><path d="M6 8.5v7"/><path d="M18 10.5c0 4-3 5-9.5 6"/></svg><span id="badge-changes" class="act-badge" hidden>0</span></button>
      <button class="act-btn" data-side-tab="history" title="History"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg></button>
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
          <input id="code-file" type="text" placeholder="Đường dẫn tệp..." style="min-width:220px;">
          <button id="code-mode-code" class="btn active" type="button">Code</button>
          <button id="code-mode-blame" class="btn" type="button">Blame theo dòng</button>
          <span id="blame-range" hidden>
            <input id="blame-start" type="number" min="1" placeholder="Từ dòng" style="width:84px;">
            <input id="blame-end" type="number" min="1" placeholder="Đến dòng" style="width:84px;">
          </span>
          <button class="btn btn-primary" type="submit">Tải</button>
          <button id="code-restore-btn" class="btn" type="button">Khôi phục tệp</button>
          <button id="code-copy-btn" class="btn" type="button">Chép đường dẫn</button>
        </form>
        <div id="code-meta" class="muted">Chọn một tệp trong Explorer để xem mã nguồn và tác giả từng dòng.</div>
        <div id="code-error" class="msg-error" hidden></div>
        <div id="code-output" hidden>
          <table class="code-table"><tbody id="code-body"></tbody></table>
        </div>
        <table id="blame-table" class="code-table" hidden><tbody id="blame-body"></tbody></table>
      </section>

      <section id="view-diff" class="view-pane is-hidden">
        <form id="diff-form" class="toolbar">
          <select id="diff-mode">
            <option value="worktree">Chưa stage (Worktree)</option>
            <option value="staged">Đã stage (Index)</option>
            <option value="commit">Một commit</option>
            <option value="commits">So sánh A → B</option>
          </select>
          <span id="diff-from-wrap" hidden><input id="diff-from" type="text" placeholder="Hash A"></span>
          <span id="diff-to-wrap" hidden>
            <label id="diff-to-label" for="diff-to">Commit:</label>
            <input id="diff-to" type="text" placeholder="Hash B / Commit">
          </span>
          <input id="diff-path" type="text" placeholder="Lọc tệp (tuỳ chọn)">
          <button class="btn btn-primary" type="submit">Xem diff</button>
        </form>
        <div id="diff-commit-bar" class="muted" hidden>
          <span id="diff-commit-meta"></span>
          <button id="diff-set-a" class="row-act" type="button">Đặt làm A</button>
          <button id="diff-set-b" class="row-act" type="button">Đặt làm B</button>
          <button id="diff-restore-commit" class="row-act" type="button">Khôi phục repo</button>
        </div>
        <div id="diff-summary" class="muted"></div>
        <div id="diff-error" class="msg-error" hidden></div>
        <ul id="diff-files" class="file-list"></ul>
        <pre id="diff-output" class="diff-output" hidden></pre>
      </section>

      <section id="view-restore" class="view-pane is-hidden">
        <form id="restore-form" class="toolbar">
          <select id="restore-scope">
            <option value="file">Một tệp (file)</option>
            <option value="repo">Toàn bộ repository (repo)</option>
          </select>
          <select id="restore-commit-select"></select>
          <input id="restore-hash" type="text" placeholder="Hash commit đầy đủ">
          <span id="restore-file-wrap"><input id="restore-file" type="text" placeholder="Đường dẫn tệp"></span>
          <button class="btn btn-primary" type="submit">Khôi phục</button>
        </form>
        <div id="restore-result" class="msg-ok" hidden></div>
        <div id="restore-error" class="msg-error" hidden></div>
      </section>

    </main>
  </div>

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

  <footer class="statusbar">
    <span id="status-dot" class="status-dot"></span>
    <span id="status-text">Sẵn sàng.</span>
    <button id="status-detail-btn" class="row-act" type="button" hidden>Chi tiết</button>
    <div class="status-right">
      <span id="status-repo"></span>
      <span id="status-branch"></span>
      <span id="status-changes">0 tệp thay đổi</span>
      <span id="status-staged">0 đã stage</span>
    </div>
  </footer>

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
    <p id="rd-file-row" hidden>Tệp: <code id="rd-file"></code></p>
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

  <script src="app.js"></script>
</body>
</html>