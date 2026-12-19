<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$appName = 'Git GUI';
$defaultTheme = (isset($_GET['theme']) && $_GET['theme'] === 'light') ? 'light' : 'dark';
$appJsPath = __DIR__ . '/app.js';
$appJsVersion = is_file($appJsPath) ? (string) filemtime($appJsPath) : '1';

$safeAppName = htmlspecialchars($appName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeJsVersion = htmlspecialchars($appJsVersion, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="vi"<?= $defaultTheme === 'light' ? ' data-theme="light"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Git GUI</title>
</head>
<body>
    <!-- 1. THANH TIÊU ĐỀ CHUẨN GITHUB DESKTOP -->
    <header class="topbar">
        <div class="brand">
            <svg height="22" viewBox="0 0 16 16" width="22" aria-hidden="true">
                <path d="M8 0c4.42 0 8 3.58 8 8a8.013 8.013 0 0 1-5.45 7.59c-.4.08-.55-.17-.55-.38 0-.27.01-1.13.01-2.2 0-.75-.25-1.23-.54-1.48 1.78-.2 3.65-.88 3.65-3.95 0-.88-.31-1.59-.82-2.15.08-.2.36-1.02-.08-2.12 0 0-.67-.22-2.2.82-.64-.18-1.32-.27-2-.27-.68 0-1.36.09-2 .27-1.53-1.03-2.2-.82-2.2-.82-.44 1.1-.16 1.92-.08 2.12-.51.56-.82 1.28-.82 2.15 0 3.06 1.86 3.75 3.64 3.95-.23.2-.44.55-.51 1.07-.46.21-1.61.55-2.33-.66-.15-.24-.6-.83-1.23-.82-.67.01-.27.38.01.53.34.19.73.9.82 1.13.16.45.68 1.31 2.69.94 0 .67.01 1.3.01 1.49 0 .21-.15.45-.55.38A7.995 7.995 0 0 1 0 8c0-4.42 3.58-8 8-8Z"></path>
            </svg>
            <span>Git GUI</span>
        </div>

        <form id="pick" class="repo-picker">
            <label>
                <span class="repo-label">Thư mục dự án</span>
                <input id="cwd" placeholder="Để trống = thư mục chạy server">
            </label>
            <button type="button" id="browse-open" class="btn">Chọn thư mục…</button>
            <button type="submit" class="btn btn-primary">Kiểm tra</button>
        </form>

        <div class="topbar-actions">
            <button type="button" id="toggle-meta" class="btn" title="Ẩn/hiện thông tin Repo & Danh tính">⚙ Cấu hình Repo</button>
            <button type="button" id="toggle-theme" class="btn" title="Đổi giao diện Sáng / Tối"><?= $defaultTheme === 'light' ? '🌙 Dark' : '☀️ Light' ?></button>
        </div>
    </header>

     <div id="repo-state" role="status"></div>
    <p id="init-box" hidden>
        <button id="init" type="button" class="btn-success">Khởi tạo repo (git init)</button>
        <label><input id="init-add" type="checkbox" checked> Add tất cả file sau khi tạo (git add .)</label>
    </p>
    <p id="init-result" hidden></p>
    <pre id="error" hidden></pre>

    <!-- 2. BẢNG THÔNG TIN REPOSITORY & DANH TÍNH GIT -->
    <section id="meta-strip" class="status-strip" hidden>
        <div class="strip-card">
            <div class="strip-header">
                <span class="badge-dot"></span>
                <h3>Repository Info</h3>
            </div>
            <p id="roots"></p>
            <table id="info" hidden></table>
            
        </div>

        <div class="strip-card">
            <div class="strip-header">
                <span class="badge-dot blue"></span>
                <h3>Git Identity (Author)</h3>
            </div>
            <p id="identity-status"></p>
            <form id="identity" class="identity-row">
                <label>Name <input id="identity-name" required placeholder="Nguyễn Văn A"></label>
                <label>Email <input id="identity-email" type="email" required placeholder="ten@example.com"></label>
                <button type="submit" class="btn-success">Lưu cấu hình</button>
            </form>
            <pre id="identity-error" hidden></pre>
        </div>
    </section>

    <!-- 3. KHÔNG GIAN LÀM VIỆC 2 CỘT CHUẨN GITHUB DESKTOP -->
    <main class="workspace">
        <!-- Thanh công cụ và bảng bên trái -->
        <aside id="left-sidebar" class="sidebar" hidden>
            <nav id="activity" aria-label="Chuyển bảng bên trái">
                <button type="button" aria-controls="explorer-panel" aria-expanded="true" aria-label="Cây thư mục" title="Cây thư mục">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6V2H3v16h4M8 6h8l5 5v11H8zM16 6v5h5"/></svg>
                </button>
                <button type="button" aria-controls="git-tools" aria-expanded="false" aria-label="Commit và History" title="Commit &amp; History">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="6" cy="4.5" r="2.5"/><circle cx="6" cy="19.5" r="2.5"/><circle cx="18" cy="6" r="2.5"/><path d="M6 7v10M18 8.5c0 7-12 2-12 8.5"/></svg>
                </button>
            </nav>
            <section id="explorer-panel" class="side-panel">
                <div class="side-heading">Explorer <span id="repo-title"></span></div>
                <div id="tree"></div>
            </section>
            <div id="git-tools" class="side-panel" hidden>
            <div class="side-heading">Commit &amp; History</div>
            <section id="log-box" class="sidebar-pane" hidden>
                <div class="pane-toolbar">
                    <span class="section-caption">Commit History</span>
                    <button id="log-toggle" type="button" class="btn-sm">Xem lịch sử (git log)</button>
                </div>
                <div id="log-panel" hidden>
                    <table id="log-table">
                        <thead><tr><th>Mã</th><th>Nội dung</th><th>Tác giả</th><th>Thời gian</th></tr></thead>
                        <tbody></tbody>
                    </table>
                    <p id="log-empty" hidden>Chưa có commit nào.</p>
                    <button id="log-more" type="button" class="btn-full" hidden>Tải thêm commit cũ hơn</button>
                    <pre id="log-error" hidden></pre>
                    <button id="log-retry" type="button" class="btn-full" hidden>Thử lại</button>
                </div>
            </section>
            <section id="commit-box" class="sidebar-pane" hidden>
                <div class="pane-toolbar">
                    <span id="commit-summary"></span>
                    <button id="view-changes" type="button" class="btn-sm">Xem diff</button>
                    <button id="add-all" type="button" class="btn-sm">Add tất cả</button>
                </div>

                <div id="sync-error" role="status" hidden></div>
                <div class="staged-wrapper" hidden>
                    <div class="section-caption">Thay đổi chưa add</div>
                    <ul id="pending-list"></ul>
                </div>
                <div class="staged-wrapper">
                    <div class="section-caption">Staged Changes (Sẵn sàng commit)</div>
                    <ul id="commit-staged"></ul>
                </div>

                <div class="commit-composer">
                    <textarea id="commit-message" rows="3" placeholder="Summary (bắt buộc) — Nhập nội dung commit..."></textarea>
                    <button id="commit" type="button" class="btn-success">Commit to branch</button>
                    <span id="commit-hint"></span>
                    <pre id="commit-result" hidden></pre>
                </div>
            </section>


            </div>
        </aside>

        <!-- Khung phải: Trình xem Diff & Blame -->
        <div class="main-content files-mode">
            <section id="editor">
                <div id="editor-bar" hidden>
                    <button id="source" aria-pressed="true">Code &amp; Blame</button>
                    <button disabled id="compare" aria-pressed="false">So sánh</button>
                    <span id="filename"></span>
                </div>
                <div id="revisions" hidden>
                    <label>Bản A <select id="rev-a"></select></label>
                    <label id="target" hidden>Bản B <select id="rev-b"></select></label>
                    <button id="older">Tải thêm</button>
                    <button hidden id="restore-file">Khôi phục tệp về A</button>
                    <button id="restore-repo">Khôi phục repo về A</button>
                </div>
                <div id="notice" role="status"></div>
                <div id="viewer"><div class="empty">Chọn thư mục hoặc nhập đường dẫn rồi bấm Kiểm tra.</div></div>
            </section>
            <section id="diff-box" class="panel" hidden>
                <div class="panel-header">
                    <h2>Diff Viewer — So sánh thay đổi</h2>
                </div>
                <div class="panel-body">
                    <form id="diff-form" class="toolbar">
                        <label>Chế độ:
                            <select id="diff-mode">
                                <option value="worktree">Thay đổi chưa add (Worktree)</option>
                                <option value="staged">Thay đổi đã add (Staged)</option>
                                <option value="commits">Giữa 2 commit</option>
                            </select>
                        </label>
                        <span id="diff-range" hidden>
                            <label>Từ <input id="diff-from" size="10" placeholder="hash cũ"></label>
                            <label>đến <input id="diff-to" size="10" placeholder="hash mới"></label>
                        </span>
                        <label>File: <input id="diff-path" size="24" placeholder="tuỳ chọn, vd: src/a.php"></label>
                        <button type="submit" class="btn-primary">Xem diff</button>
                    </form>
                    <p id="diff-summary"></p>
                    <ul id="diff-files"></ul>
                    <pre id="diff-output" hidden></pre>
                    <pre id="diff-error" hidden></pre>
                </div>
            </section>

            <section id="blame-box" class="panel" hidden>
                <div class="panel-header">
                    <h2>Git Blame — Lịch sử từng dòng code</h2>
                </div>
                <div class="panel-body">
                    <form id="blame-form" class="toolbar">
                        <label>File: <input id="blame-file" size="30" required placeholder="vd: frontend/public/index.php"></label>
                        <label>Dòng <input id="blame-start" type="number" min="1" style="width:5.5em"></label>
                        <label>đến <input id="blame-end" type="number" min="1" style="width:5.5em"></label>
                        <button type="submit" class="btn-primary">Xem blame</button>
                    </form>
                    <div class="table-scroll">
                        <table id="blame-table" hidden>
                            <thead><tr><th>Dòng</th><th>Commit</th><th>Tác giả</th><th>Thời gian</th><th>Nội dung</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <pre id="blame-error" hidden></pre>
                </div>
            </section>
        </div>
    </main>

    <!-- 4. HỘP THOẠI CHỌN THƯ MỤC -->
    <dialog id="browser">
        <div class="dialog-header">
            <h3>Chọn thư mục làm Repository</h3>
            <button type="button" id="browse-up">⬆ Lên thư mục cha</button>
        </div>
        <div class="dialog-body">
            <div class="dialog-path"><strong>Đang ở:</strong> <span id="browse-path"></span></div>
            <ul id="browse-list"></ul>
            <pre id="browse-error" hidden></pre>
        </div>
        <div class="dialog-footer">
            <button type="button" id="browse-close">Huỷ</button>
            <button type="button" id="browse-choose" class="btn-success">Chọn thư mục này</button>
        </div>
    </dialog>

    <!-- KẾT NỐI LOGIC BACKEND -->
    <script src="editor.js?v=<?= filemtime(__DIR__ . '/editor.js') ?>"></script>
    <script src="app.js?v=<?= $safeJsVersion ?>"></script>

    <!-- ĐIỀU KHIỂN TAB & THEME GIAO DIỆN -->
    <script>
        (function () {
            const activities = document.querySelectorAll('#activity button');
            activities.forEach(button => {
                button.onclick = () => {
                    const opening = button.getAttribute('aria-expanded') !== 'true';
                    for (const item of activities) {
                        const active = opening && item === button;
                        item.setAttribute('aria-expanded', String(active));
                        document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
                    }
                };
            });
            document.getElementById('view-changes').onclick = () => {
                document.querySelector('.main-content').classList.remove('files-mode');
            };

            // Ẩn/hiện thanh thông tin Repo & Danh tính
            const metaStrip = document.getElementById('meta-strip');
            document.getElementById('toggle-meta').addEventListener('click', () => {
                metaStrip.hidden = !metaStrip.hidden;
            });

            // Chuyển đổi GitHub Dark / GitHub Light
            const themeBtn = document.getElementById('toggle-theme');
            themeBtn.addEventListener('click', () => {
                const isLight = document.documentElement.getAttribute('data-theme') === 'light';
                if (isLight) {
                    document.documentElement.removeAttribute('data-theme');
                    themeBtn.textContent = '☀️ Light';
                } else {
                    document.documentElement.setAttribute('data-theme', 'light');
                    themeBtn.textContent = '🌙 Dark';
                }
            });
        })();
    </script>

    <!-- BẢNG MÀU CHUẨN GITHUB PRIMER (DARK & LIGHT) -->
    <style>
        :root {
            --bg-header: #010409;
            --bg-canvas: #0d1117;
            --bg-surface: #161b22;
            --bg-overlay: #21262d;
            --bg-hover: #30363d;
            --border-default: #30363d;
            --border-muted: #21262d;
            --text-primary: #e6edf3;
            --text-secondary: #848d97;
            --accent-blue: #58a6ff;
            --accent-emphasis: #1f6feb;
            --accent-hover: #388bfd;
            --accent-orange: #f78166;
            --btn-green: #238636;
            --btn-green-hover: #2ea043;
            --danger-fg: #ff7b72;
            --danger-bg: rgba(248, 81, 73, 0.14);
            --font-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", "Noto Sans", Helvetica, Arial, sans-serif;
            --font-mono: "Cascadia Code", ui-monospace, SFMono-Regular, Consolas, monospace;
        }

        [data-theme="light"] {
            --bg-header: #24292f;
            --bg-canvas: #ffffff;
            --bg-surface: #f6f8fa;
            --bg-overlay: #f6f8fa;
            --bg-hover: #eaeef2;
            --border-default: #d0d7de;
            --border-muted: #d8dee4;
            --text-primary: #1f2328;
            --text-secondary: #656d76;
            --accent-blue: #0969da;
            --accent-emphasis: #0969da;
            --accent-hover: #0550ae;
            --accent-orange: #fd8c73;
            --btn-green: #1f883d;
            --btn-green-hover: #1a7f37;
            --danger-fg: #cf222e;
            --danger-bg: #ffebe9;
        }

        [hidden], .tab-hidden { display: none !important; }
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font: 13px/1.5 var(--font-sans);
            color: var(--text-primary);
            background: var(--bg-canvas);
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* --- Topbar chuẩn GitHub --- */
        .topbar {
            background: var(--bg-header);
            color: #f0f6fc;
            padding: 10px 16px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid var(--border-default);
            position: sticky;
            top: 0;
            z-index: 30;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 9px;
            font-weight: 600;
            font-size: 14px;
            padding-right: 12px;
            border-right: 1px solid #30363d;
            white-space: nowrap;
        }

        .brand svg { fill: #f0f6fc; }

        .repo-picker {
            display: flex;
            flex: 1;
            min-width: 280px;
            max-width: 780px;
            align-items: center;
            gap: 6px;
        }

        .repo-picker label {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
        }

        .repo-label {
            font-size: 11.5px;
            font-weight: 600;
            color: #848d97;
            white-space: nowrap;
        }

        .topbar input {
            background: #0d1117;
            border: 1px solid #30363d;
            color: #e6edf3;
            width: 100%;
            font-family: var(--font-mono);
        }

        .topbar input:focus { border-color: #58a6ff; box-shadow: 0 0 0 3px rgba(31, 111, 235, 0.3); }

        .topbar .btn {
            background: #21262d;
            color: #c9d1d9;
            border-color: rgba(240, 246, 252, 0.1);
            white-space: nowrap;
        }
        .topbar .btn:hover:not(:disabled) { background: #30363d; border-color: #8b949e; color: #ffffff; }
        .topbar .btn-primary { background: #1f6feb; color: #ffffff; }
        .topbar .btn-primary:hover:not(:disabled) { background: #388bfd; }

        .topbar-actions {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* --- Bảng thông tin Repo & Danh tính Git --- */
        .status-strip {
            background: var(--bg-surface);
            border-bottom: 1px solid var(--border-default);
            padding: 10px 16px;
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
            gap: 14px;
        }

        .strip-card {
            background: var(--bg-canvas);
            border: 1px solid var(--border-default);
            border-radius: 6px;
            padding: 10px 12px;
            min-width: 0;
        }

        .strip-header {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 6px;
        }

        .badge-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #3fb950;
            flex-shrink: 0;
        }
        .badge-dot.blue { background: var(--accent-blue); }

        .strip-card h3 {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0;
        }

        #roots, #identity-status { margin: 0 0 8px; font-size: 12px; word-break: break-all; }
        #roots { color: var(--text-secondary); font-size: 11.5px; }

        #info { width: 100%; border-collapse: collapse; font-size: 12px; background: var(--bg-surface); border-radius: 4px; overflow: hidden; }
        #info th, #info td { border: 1px solid var(--border-default); padding: 4px 8px; }
        #info th { width: 115px; background: var(--bg-overlay); color: var(--text-secondary); font-weight: 600; }
        #info td { font-family: var(--font-mono); word-break: break-all; }

        #init-box {
            margin: 8px 0 0;
            padding: 8px 10px;
            background: rgba(56, 139, 253, 0.12);
            border: 1px solid rgba(56, 139, 253, 0.4);
            border-radius: 6px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        #init-result { margin: 6px 0 0; font-size: 12px; color: #3fb950; }

        .identity-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .identity-row label { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--text-secondary); flex: 1; min-width: 140px; }
        .identity-row input { width: 100%; min-width: 0; }
        .identity-row button { white-space: nowrap; flex-shrink: 0; }

        /* --- Bố cục 2 cột kiểu GitHub Desktop --- */
        .workspace {
            display: flex;
            flex: 1;
            min-height: 0;
        }

        .sidebar {
            width: 350px;
            flex-shrink: 0;
            background: var(--bg-surface);
            border-right: 1px solid var(--border-default);
            display: flex;
            flex-direction: column;
        }

        .sidebar-pane {
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            flex: 1;
        }

        .pane-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .section-caption {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin-bottom: 6px;
        }

        #commit-summary {
            font-size: 12px;
            font-weight: 500;
            color: var(--accent-blue);
        }

        .staged-wrapper {
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-canvas);
            padding: 8px;
            flex: 1;
            min-height: 120px;
            max-height: 280px;
            overflow-y: auto;
        }

        #commit-staged { list-style: none; margin: 0; padding: 0; }
        #commit-staged:empty::after {
            content: "Chưa có file nào được stage. Bấm 'Add tất cả' để đưa file vào.";
            display: block;
            color: var(--text-secondary);
            font-size: 12px;
            padding: 12px 4px;
            text-align: center;
        }

        #commit-staged li {
            padding: 5px 8px;
            font: 12px var(--font-mono);
            border-bottom: 1px solid var(--border-muted);
            display: flex;
            align-items: center;
            gap: 6px;
            word-break: break-all;
        }
        #commit-staged li:last-child { border-bottom: none; }
        #commit-staged li::before { content: "M"; display: inline-flex; align-items: center; justify-content: center; width: 15px; height: 15px; border-radius: 3px; background: rgba(63, 185, 80, 0.18); color: #3fb950; font-size: 10px; font-weight: 700; flex-shrink: 0; }

        .commit-composer {
            margin-top: auto;
            padding-top: 10px;
            border-top: 1px solid var(--border-default);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        #commit-message { width: 100%; resize: vertical; min-height: 76px; }
        #commit { width: 100%; padding: 7px 12px; font-weight: 600; }
        #commit-hint { font-size: 11.5px; color: var(--text-secondary); }

        /* Danh sách History chuẩn GitHub */
        #log-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        #log-table thead { display: none; }
        #log-table tbody tr {
            display: block;
            padding: 9px 10px;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            margin-bottom: 6px;
            background: var(--bg-canvas);
            transition: border-color 0.15s, background 0.15s;
        }
        #log-table tbody tr:hover {
            background: var(--bg-overlay);
            border-color: var(--accent-blue);
        }
        #log-table td { display: block; padding: 0; }
        #log-table td:nth-child(1) {
            display: inline-block;
            background: rgba(56, 139, 253, 0.15);
            color: var(--accent-blue);
            border: 1px solid rgba(56, 139, 253, 0.35);
            padding: 1px 6px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 4px;
        }
        #log-table td:nth-child(2) { font-weight: 600; color: var(--text-primary); margin-bottom: 3px; }
        #log-table td:nth-child(3), #log-table td:nth-child(4) { font-size: 11px; color: var(--text-secondary); }

        /* --- Khung phải: Diff & Blame --- */
        .main-content {
            flex: 1;
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            min-width: 0;
            background: var(--bg-canvas);
        }

        .panel {
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-surface);
            overflow: hidden;
        }

        .panel-header {
            background: var(--bg-overlay);
            padding: 8px 12px;
            border-bottom: 1px solid var(--border-default);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .panel-header h2 { margin: 0; font-size: 13px; font-weight: 600; }
        .panel-body { padding: 12px; background: var(--bg-canvas); }

        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .toolbar label { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--text-secondary); }
        #diff-range { display: inline-flex; align-items: center; gap: 6px; }
        #diff-summary { margin: 10px 0 8px; font-size: 12px; font-weight: 600; color: var(--text-secondary); }

        #diff-files { list-style: none; margin: 0 0 10px; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
        #diff-files li {
            background: var(--bg-surface);
            border: 1px solid var(--border-default);
            border-radius: 6px;
            padding: 4px 8px;
            font: 12px var(--font-mono);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        #diff-files button { padding: 2px 8px; font-size: 11px; }

        #diff-output {
            margin: 0;
            background: var(--bg-canvas);
            border: 1px solid var(--border-default);
            border-radius: 6px;
            font: 12px/1.5 var(--font-mono);
            overflow: auto;
            max-height: 58vh;
        }
        #diff-output span { padding: 1px 12px; min-width: max-content; }

        /* Đồng bộ màu Diff & Blame của app.js sang GitHub Dark */
        :root:not([data-theme="light"]) #diff-output span[style*="#dafbe1"],
        :root:not([data-theme="light"]) #diff-output span[style*="218, 251, 225"] {
            background: rgba(46, 160, 67, 0.22) !important;
            color: #aff5b4 !important;
        }
        :root:not([data-theme="light"]) #diff-output span[style*="#ffebe9"],
        :root:not([data-theme="light"]) #diff-output span[style*="255, 235, 233"] {
            background: rgba(248, 81, 73, 0.22) !important;
            color: #ffdcd7 !important;
        }
        :root:not([data-theme="light"]) #diff-output span[style*="#0550ae"],
        :root:not([data-theme="light"]) #diff-output span[style*="5, 80, 174"] {
            color: #79c0ff !important;
            background: rgba(56, 139, 253, 0.08);
        }
        :root:not([data-theme="light"]) #diff-output span[style*="#8250df"],
        :root:not([data-theme="light"]) #diff-output span[style*="130, 80, 223"] {
            color: #d2a8ff !important;
            background: rgba(56, 139, 253, 0.14) !important;
        }
        :root:not([data-theme="light"]) #blame-table tr[style*="#fff8c5"],
        :root:not([data-theme="light"]) #blame-table tr[style*="255, 248, 197"] {
            background: rgba(187, 128, 9, 0.22) !important;
        }
        :root:not([data-theme="light"]) [style*="#b00"],
        :root:not([data-theme="light"]) [style*="187, 0, 0"] {
            color: var(--danger-fg) !important;
        }

        /* Bảng Blame */
        .table-scroll { overflow-x: auto; }
        #blame-table { width: 100%; margin-top: 10px; border-collapse: collapse; font-size: 12px; border: 1px solid var(--border-default); }
        #blame-table th { background: var(--bg-overlay); color: var(--text-secondary); text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--border-default); white-space: nowrap; }
        #blame-table td { padding: 3px 8px; border-bottom: 1px solid var(--border-muted); vertical-align: top; }
        #blame-table td:first-child { color: var(--text-secondary); text-align: right; width: 45px; user-select: none; border-right: 1px solid var(--border-muted); }
        #blame-table td:nth-child(2) { color: var(--accent-blue); }

        /* --- Inputs & Buttons chuẩn GitHub Primer --- */
        input, select, textarea {
            font: 12.5px var(--font-sans);
            padding: 5px 9px;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-canvas);
            color: var(--text-primary);
        }
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 3px rgba(31, 111, 235, 0.25);
        }

        button, .btn {
            font: 500 12.5px var(--font-sans);
            padding: 5px 12px;
            border-radius: 6px;
            border: 1px solid var(--border-default);
            background: var(--bg-overlay);
            color: var(--text-primary);
            cursor: pointer;
            transition: background 0.12s, border-color 0.12s;
        }
        button:hover:not(:disabled) { background: var(--bg-hover); border-color: #8b949e; }
        button:disabled { opacity: 0.45; cursor: not-allowed; }

        .btn-sm { padding: 3px 9px; font-size: 11.5px; }
        .btn-full { width: 100%; margin-top: 6px; }

        .btn-primary { background: var(--accent-emphasis); color: #ffffff; border-color: rgba(240, 246, 252, 0.1); }
        .btn-primary:hover:not(:disabled) { background: var(--accent-hover); border-color: rgba(240, 246, 252, 0.1); }

        .btn-success { background: var(--btn-green); color: #ffffff; border-color: rgba(240, 246, 252, 0.1); }
        .btn-success:hover:not(:disabled) { background: var(--btn-green-hover); border-color: rgba(240, 246, 252, 0.1); }

        pre[id$="error"], #error {
            margin: 8px 16px 0;
            padding: 8px 12px;
            background: var(--danger-bg);
            border: 1px solid rgba(248, 81, 73, 0.4);
            border-radius: 6px;
            color: var(--danger-fg);
            font: 12px var(--font-mono);
            white-space: pre-wrap;
        }

        #commit-result {
            margin: 0;
            padding: 8px 10px;
            background: rgba(46, 160, 67, 0.15);
            border: 1px solid rgba(63, 185, 80, 0.4);
            border-radius: 6px;
            color: #3fb950;
            font: 11.5px var(--font-mono);
            white-space: pre-wrap;
        }

        /* --- Hộp thoại chọn thư mục --- */
        dialog#browser {
            border: 1px solid var(--border-default);
            border-radius: 8px;
            padding: 0;
            width: min(600px, 92vw);
            background: var(--bg-surface);
            color: var(--text-primary);
            box-shadow: 0 16px 32px rgba(1, 4, 9, 0.65);
        }
        dialog#browser::backdrop { background: rgba(1, 4, 9, 0.7); }
        .dialog-header, .dialog-footer { padding: 10px 16px; background: var(--bg-overlay); display: flex; align-items: center; }
        .dialog-header { justify-content: space-between; border-bottom: 1px solid var(--border-default); }
        .dialog-header h3 { margin: 0; font-size: 14px; }
        .dialog-body { padding: 14px 16px; background: var(--bg-canvas); }
        .dialog-path { background: var(--bg-surface); padding: 6px 10px; border: 1px solid var(--border-default); border-radius: 6px; margin-bottom: 10px; font: 12px var(--font-mono); word-break: break-all; }
        #browse-list { max-height: 45vh; overflow-y: auto; list-style: none; padding: 4px; margin: 0; border: 1px solid var(--border-default); border-radius: 6px; background: var(--bg-surface); }
        #browse-list button { background: transparent; border: none; padding: 6px 10px; color: var(--text-primary); }
        #browse-list button:hover { background: rgba(56, 139, 253, 0.15); color: var(--accent-blue); }
        .dialog-footer { justify-content: flex-end; gap: 8px; border-top: 1px solid var(--border-default); }

        @media (max-width: 900px) {
            .status-strip, .workspace { flex-direction: column; grid-template-columns: 1fr; }
            .sidebar { width: 100%; border-right: none; border-bottom: 1px solid var(--border-default); }
        }
    </style>
<link rel="stylesheet" href="editor.css?v=<?= filemtime(__DIR__ . '/editor.css') ?>">
</body>
</html>