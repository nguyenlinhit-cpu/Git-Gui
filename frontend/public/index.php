<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$defaultTheme = (isset($_GET['theme']) && $_GET['theme'] === 'light') ? 'light' : 'dark';
$appJsPath = __DIR__ . '/app.js';
$appJsVersion = is_file($appJsPath) ? (string) filemtime($appJsPath) : '1';
$safeJsVersion = htmlspecialchars($appJsVersion, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="vi"<?= $defaultTheme === 'light' ? ' data-theme="light"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Git GUI</title>
    <script>
        try {
            const savedTheme = localStorage.getItem('git-gui-theme');
            if (savedTheme === 'light') document.documentElement.setAttribute('data-theme', 'light');
            else if (savedTheme === 'dark') document.documentElement.removeAttribute('data-theme');
        } catch {}
    </script>
    <style>
        :root {
            --bg-header: #010409;
            --bg-canvas: #0d1117;
            --bg-surface: #161b22;
            --bg-overlay: #21262d;
            --bg-hover: #30363d;
            --bg-active: rgba(56, 139, 253, 0.16);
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
            --ok-fg: #3fb950;
            --ok-bg: rgba(46, 160, 67, 0.15);
            --ok-border: rgba(63, 185, 80, 0.4);
            --warn-fg: #d29922;
            --warn-bg: rgba(187, 128, 9, 0.16);
            --warn-border: rgba(210, 153, 34, 0.45);
            --danger-fg: #ff7b72;
            --danger-bg: rgba(248, 81, 73, 0.14);
            --danger-border: rgba(248, 81, 73, 0.45);
            --danger-btn: #da3633;
            --danger-btn-hover: #f85149;
            --diff-add-bg: rgba(46, 160, 67, 0.22);
            --diff-add-fg: #aff5b4;
            --diff-del-bg: rgba(248, 81, 73, 0.22);
            --diff-del-fg: #ffdcd7;
            --diff-hunk-bg: rgba(56, 139, 253, 0.16);
            --diff-hunk-fg: #79c0ff;
            --diff-file-bg: rgba(56, 139, 253, 0.1);
            --diff-file-fg: #79c0ff;
            --diff-meta-fg: #8b949e;
            --blame-uncommitted: rgba(187, 128, 9, 0.22);
            --font-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", "Noto Sans", Helvetica, Arial, sans-serif;
            --font-mono: "Cascadia Code", ui-monospace, SFMono-Regular, Consolas, monospace;
        }

        [data-theme="light"] {
            --bg-header: #24292f;
            --bg-canvas: #ffffff;
            --bg-surface: #f6f8fa;
            --bg-overlay: #f0f2f5;
            --bg-hover: #eaeef2;
            --bg-active: rgba(9, 105, 218, 0.1);
            --border-default: #d0d7de;
            --border-muted: #d8dee4;
            --text-primary: #1f2328;
            --text-secondary: #59636e;
            --accent-blue: #0969da;
            --accent-emphasis: #0969da;
            --accent-hover: #0550ae;
            --accent-orange: #fd8c73;
            --btn-green: #1f883d;
            --btn-green-hover: #1a7f37;
            --ok-fg: #1a7f37;
            --ok-bg: #dafbe1;
            --ok-border: #82e596;
            --warn-fg: #9a6700;
            --warn-bg: #fff8c5;
            --warn-border: #d4a72c;
            --danger-fg: #cf222e;
            --danger-bg: #ffebe9;
            --danger-border: rgba(207, 34, 46, 0.4);
            --danger-btn: #cf222e;
            --danger-btn-hover: #a40e26;
            --diff-add-bg: #dafbe1;
            --diff-add-fg: #1f2328;
            --diff-del-bg: #ffebe9;
            --diff-del-fg: #1f2328;
            --diff-hunk-bg: #ddf4ff;
            --diff-hunk-fg: #0969da;
            --diff-file-bg: #f6f8fa;
            --diff-file-fg: #0550ae;
            --diff-meta-fg: #59636e;
            --blame-uncommitted: #fff8c5;
        }

        [hidden], .is-hidden { display: none !important; }
        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            height: 100%;
            font: 13px/1.45 var(--font-sans);
            color: var(--text-primary);
            background: var(--bg-canvas);
        }

        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            overflow: hidden;
        }

        .topbar {
            background: var(--bg-header);
            color: #f0f6fc;
            padding: 8px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid #30363d;
            flex-shrink: 0;
            z-index: 30;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            font-size: 14px;
            padding-right: 10px;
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
            min-width: 0;
        }
        .repo-label {
            font-size: 11.5px;
            font-weight: 600;
            color: #8b949e;
            white-space: nowrap;
        }
        .topbar input {
            background: #0d1117;
            border: 1px solid #30363d;
            color: #e6edf3;
            width: 100%;
            min-width: 0;
            font-family: var(--font-mono);
        }
        .topbar input:focus {
            border-color: #58a6ff;
            box-shadow: 0 0 0 3px rgba(31, 111, 235, 0.3);
        }
        .topbar .btn {
            background: #21262d;
            color: #c9d1d9;
            border-color: rgba(240, 246, 252, 0.14);
            white-space: nowrap;
        }
        .topbar .btn:hover:not(:disabled) {
            background: #30363d;
            border-color: #8b949e;
            color: #ffffff;
        }
        .topbar .btn-primary {
            background: #1f6feb;
            color: #ffffff;
            border-color: rgba(240, 246, 252, 0.14);
        }
        .topbar .btn-primary:hover:not(:disabled) { background: #388bfd; }

        .topbar-actions {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .warn-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #d29922;
            margin-left: 4px;
            vertical-align: middle;
        }

        .empty-state {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            overflow: auto;
        }
        .empty-card {
            width: min(560px, 100%);
            background: var(--bg-surface);
            border: 1px solid var(--border-default);
            border-radius: 8px;
            padding: 22px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .empty-card h2 { margin: 0; font-size: 16px; }
        .empty-card p { margin: 0; color: var(--text-secondary); }
        .mono-box {
            padding: 7px 10px;
            border-radius: 6px;
            border: 1px solid var(--border-default);
            background: var(--bg-canvas);
            font: 12px var(--font-mono);
            word-break: break-all;
        }
        .empty-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .workspace {
            display: flex;
            flex: 1;
            min-height: 0;
            overflow: hidden;
        }

        .sidebar {
            width: 340px;
            flex-shrink: 0;
            background: var(--bg-surface);
            border-right: 1px solid var(--border-default);
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .tab-bar {
            display: flex;
            border-bottom: 1px solid var(--border-default);
            background: var(--bg-surface);
            flex-shrink: 0;
        }
        .tab-btn {
            flex: 1;
            background: transparent;
            border: none;
            border-bottom: 2px solid transparent;
            border-radius: 0;
            padding: 9px 10px;
            font-weight: 600;
            font-size: 12.5px;
            color: var(--text-secondary);
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }
        .tab-btn:hover { background: var(--bg-overlay); color: var(--text-primary); }
        .tab-btn.active {
            color: var(--text-primary);
            border-bottom-color: var(--accent-orange);
            background: var(--bg-canvas);
        }

        .tab-badge {
            font-size: 10.5px;
            font-weight: 600;
            padding: 0 6px;
            border-radius: 10px;
            background: var(--bg-overlay);
            color: var(--text-secondary);
            border: 1px solid var(--border-default);
        }
        .tab-btn.active .tab-badge {
            background: var(--bg-active);
            color: var(--accent-blue);
            border-color: transparent;
        }

        .sidebar-pane {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-height: 0;
            overflow: hidden;
        }

        .pane-toolbar {
            padding: 8px 10px;
            border-bottom: 1px solid var(--border-muted);
            display: flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }
        .branch-info {
            min-width: 0;
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 1px;
        }
        .branch-pill {
            font: 600 12px var(--font-mono);
            color: var(--accent-blue);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .pane-meta {
            font-size: 11px;
            color: var(--text-secondary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pane-scroll {
            flex: 1;
            overflow-y: auto;
            padding: 8px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-height: 0;
        }

        .file-group {
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-canvas);
            overflow: hidden;
        }
        .file-group-head {
            background: var(--bg-overlay);
            padding: 5px 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-bottom: 1px solid var(--border-muted);
        }
        .file-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }
        .file-row {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 4px 7px;
            border-bottom: 1px solid var(--border-muted);
            font: 11.5px var(--font-mono);
        }
        .file-row:last-child { border-bottom: none; }
        .file-row:hover { background: var(--bg-overlay); }
        .file-row.selected { background: var(--bg-active); }
        .file-row.empty-row {
            color: var(--text-secondary);
            font-family: var(--font-sans);
            font-size: 11.5px;
            justify-content: center;
            padding: 8px;
        }

        .st-tag {
            width: 16px;
            height: 16px;
            border-radius: 3px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: 700;
            flex-shrink: 0;
        }
        .st-conflicted { background: var(--danger-bg); color: var(--danger-fg); }
        .st-staged { background: var(--ok-bg); color: var(--ok-fg); }
        .st-unstaged { background: var(--warn-bg); color: var(--warn-fg); }
        .st-untracked { background: var(--bg-active); color: var(--accent-blue); }

        .file-link {
            flex: 1;
            min-width: 0;
            background: transparent;
            border: none;
            padding: 1px 0;
            text-align: left;
            color: var(--text-primary);
            font: 11.5px var(--font-mono);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            cursor: pointer;
        }
        .file-link:hover { color: var(--accent-blue); background: transparent; }

        .row-act {
            padding: 1px 6px;
            font-size: 11px;
            border-radius: 4px;
            background: var(--bg-surface);
            color: var(--text-secondary);
            border: 1px solid var(--border-default);
            flex-shrink: 0;
        }
        .row-act:hover:not(:disabled) {
            background: var(--bg-hover);
            color: var(--text-primary);
        }

        .count-pill {
            padding: 0 5px;
            border-radius: 10px;
            font-size: 10.5px;
            font-weight: 600;
            background: var(--bg-canvas);
            border: 1px solid var(--border-default);
            color: var(--text-primary);
        }
        .count-pill.danger { color: var(--danger-fg); border-color: var(--danger-border); }
        .count-pill.ok { color: var(--ok-fg); border-color: var(--ok-border); }
        .count-pill.warn { color: var(--warn-fg); border-color: var(--warn-border); }
        .count-pill.info { color: var(--accent-blue); }

        .commit-composer {
            padding: 10px;
            border-top: 1px solid var(--border-default);
            background: var(--bg-surface);
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex-shrink: 0;
        }
        #commit-message { width: 100%; resize: vertical; min-height: 62px; max-height: 150px; }
        #commit { width: 100%; padding: 6px 12px; font-weight: 600; }
        #commit-hint { font-size: 11px; color: var(--text-secondary); }

        .log-list { display: flex; flex-direction: column; gap: 6px; }
        .log-card {
            width: 100%;
            text-align: left;
            padding: 8px 10px;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-canvas);
            color: var(--text-primary);
            cursor: pointer;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }
        .log-card:hover { background: var(--bg-overlay); border-color: var(--accent-blue); }
        .log-card.active { background: var(--bg-active); border-color: var(--accent-blue); }
        .log-card-top { display: flex; align-items: center; gap: 6px; }
        .hash-chip {
            display: inline-block;
            background: var(--bg-active);
            color: var(--accent-blue);
            border: 1px solid rgba(56, 139, 253, 0.35);
            padding: 0 6px;
            border-radius: 4px;
            font: 600 11px var(--font-mono);
            flex-shrink: 0;
        }
        .log-subject { font-weight: 600; font-size: 12.5px; word-break: break-word; }
        .log-meta { font-size: 11px; color: var(--text-secondary); }

        #explorer-filter { width: 100%; min-width: 0; font-size: 12px; }
        .tree-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 1px;
        }
        .tree-btn {
            width: 100%;
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 3px 6px;
            border: none;
            border-radius: 4px;
            background: transparent;
            color: var(--text-primary);
            font: 12px var(--font-mono);
            text-align: left;
            cursor: pointer;
        }
        .tree-btn:hover { background: var(--bg-overlay); }
        .tree-btn.selected { background: var(--bg-active); color: var(--accent-blue); }
        .tree-btn.dir { font-weight: 600; color: var(--text-secondary); }
        .tree-btn.dir:hover { color: var(--text-primary); }
        .tree-name {
            flex: 1;
            min-width: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .tree-count { font-size: 10.5px; color: var(--text-secondary); }
        .tree-arrow { width: 12px; text-align: center; font-size: 10px; flex-shrink: 0; }

        .main-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
            min-height: 0;
            background: var(--bg-canvas);
        }

        .main-tabs {
            justify-content: flex-start;
            background: var(--bg-surface);
            padding: 0 10px;
            gap: 4px;
        }
        .main-tab-btn {
            flex: 0 0 auto;
            padding: 9px 14px;
        }

        .view-pane {
            flex: 1;
            display: flex;
            flex-direction: column;
            min-height: 0;
            padding: 12px 14px;
            gap: 10px;
            overflow: hidden;
        }

        .view-scroll { overflow-y: auto; }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding: 8px 10px;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-surface);
            flex-shrink: 0;
        }
        .toolbar label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: var(--text-secondary);
        }

        .seg-group {
            display: inline-flex;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            overflow: hidden;
        }
        .seg-btn {
            border: none;
            border-radius: 0;
            background: var(--bg-canvas);
            color: var(--text-secondary);
            padding: 4px 10px;
            font-size: 12px;
            font-weight: 500;
        }
        .seg-btn + .seg-btn { border-left: 1px solid var(--border-default); }
        .seg-btn.active { background: var(--accent-emphasis); color: #ffffff; }

        .commit-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 7px 10px;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-surface);
            font-size: 12px;
            flex-shrink: 0;
        }
        .commit-banner-meta { min-width: 0; word-break: break-word; }
        .commit-banner-actions { display: flex; flex-wrap: wrap; gap: 6px; }

        #diff-summary { font-size: 12px; font-weight: 600; color: var(--text-secondary); flex-shrink: 0; }
        #diff-files {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            flex-shrink: 0;
            max-height: 92px;
            overflow-y: auto;
        }
        #diff-files li {
            background: var(--bg-surface);
            border: 1px solid var(--border-default);
            border-radius: 6px;
            padding: 3px 7px;
            font: 11.5px var(--font-mono);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .stat-add { color: var(--ok-fg); }
        .stat-del { color: var(--danger-fg); }

        .code-surface {
            flex: 1;
            min-height: 0;
            overflow: auto;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-canvas);
        }

        #diff-output {
            margin: 0;
            font: 12px/1.5 var(--font-mono);
            min-width: max-content;
        }
        .diff-line {
            display: block;
            padding: 0 12px;
            white-space: pre;
            min-height: 1.5em;
        }
        .diff-line-file {
            background: var(--diff-file-bg);
            color: var(--diff-file-fg);
            font-weight: 700;
            border-top: 1px solid var(--border-default);
            padding-top: 3px;
            padding-bottom: 3px;
        }
        .diff-line-meta { color: var(--diff-meta-fg); font-weight: 600; }
        .diff-line-hunk { background: var(--diff-hunk-bg); color: var(--diff-hunk-fg); }
        .diff-line-add { background: var(--diff-add-bg); color: var(--diff-add-fg); }
        .diff-line-del { background: var(--diff-del-bg); color: var(--diff-del-fg); }

        #code-meta { font-size: 12px; color: var(--text-secondary); flex-shrink: 0; }
        .code-table, .blame-table {
            width: 100%;
            border-collapse: collapse;
            font: 12px/1.5 var(--font-mono);
        }
        .code-table td { padding: 0 10px; vertical-align: top; }
        .code-table td.ln {
            width: 52px;
            text-align: right;
            color: var(--text-secondary);
            user-select: none;
            border-right: 1px solid var(--border-muted);
            background: var(--bg-surface);
        }
        .code-table td.src { white-space: pre; color: var(--text-primary); }

        .blame-table th {
            position: sticky;
            top: 0;
            background: var(--bg-overlay);
            color: var(--text-secondary);
            font-family: var(--font-sans);
            text-align: left;
            padding: 6px 8px;
            border-bottom: 1px solid var(--border-default);
            white-space: nowrap;
            z-index: 1;
        }
        .blame-table td {
            padding: 1px 8px;
            border-bottom: 1px solid var(--border-muted);
            vertical-align: top;
        }
        .blame-table td.ln {
            text-align: right;
            color: var(--text-secondary);
            width: 48px;
            user-select: none;
            border-right: 1px solid var(--border-muted);
        }
        .blame-table td.hash { color: var(--accent-blue); white-space: nowrap; }
        .blame-table td.author { white-space: nowrap; color: var(--text-primary); }
        .blame-table td.date { white-space: nowrap; color: var(--text-secondary); font-size: 11px; }
        .blame-table td.src { white-space: pre; }
        .blame-table tr.blame-uncommitted { background: var(--blame-uncommitted); }

        .restore-card {
            max-width: 700px;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-surface);
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .restore-card h2 { margin: 0; font-size: 15px; }
        .restore-warn {
            margin: 0;
            padding: 9px 12px;
            border-radius: 6px;
            background: var(--warn-bg);
            border: 1px solid var(--warn-border);
            color: var(--text-primary);
            font-size: 12px;
        }
        .form-grid { display: grid; gap: 10px; }
        .field { display: flex; flex-direction: column; gap: 4px; }
        .field label { font-size: 12px; font-weight: 600; color: var(--text-secondary); }
        .field input, .field select { width: 100%; font-family: var(--font-mono); }
        .field .help { font-size: 11px; color: var(--text-secondary); }

        .statusbar {
            height: 28px;
            padding: 0 12px;
            border-top: 1px solid var(--border-default);
            background: var(--bg-surface);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 11.5px;
            color: var(--text-secondary);
            flex-shrink: 0;
        }
        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--ok-fg);
            flex-shrink: 0;
        }
        .status-dot.busy { background: var(--accent-blue); }
        .status-dot.warn { background: var(--warn-fg); }
        .status-dot.error { background: var(--danger-fg); }
        #status-text {
            flex: 1;
            min-width: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--text-primary);
        }
        .status-meta {
            font-family: var(--font-mono);
            font-size: 11px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 34vw;
        }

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
            padding: 5px 11px;
            border-radius: 6px;
            border: 1px solid var(--border-default);
            background: var(--bg-overlay);
            color: var(--text-primary);
            cursor: pointer;
            transition: background 0.12s, border-color 0.12s;
        }
        button:hover:not(:disabled) { background: var(--bg-hover); border-color: #8b949e; }
        button:disabled { opacity: 0.45; cursor: not-allowed; }
        .btn-sm { padding: 3px 8px; font-size: 11.5px; }
        .btn-full { width: 100%; margin-top: 6px; }

        .btn-primary { background: var(--accent-emphasis); color: #ffffff; border-color: rgba(240, 246, 252, 0.14); }
        .btn-primary:hover:not(:disabled) { background: var(--accent-hover); }
        .btn-success { background: var(--btn-green); color: #ffffff; border-color: rgba(240, 246, 252, 0.14); }
        .btn-success:hover:not(:disabled) { background: var(--btn-green-hover); }
        .btn-danger { background: var(--danger-btn); color: #ffffff; border-color: rgba(240, 246, 252, 0.14); }
        .btn-danger:hover:not(:disabled) { background: var(--danger-btn-hover); }

        .msg-error {
            margin: 0;
            padding: 8px 10px;
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            border-radius: 6px;
            color: var(--danger-fg);
            font: 12px var(--font-mono);
            white-space: pre-wrap;
            word-break: break-word;
            flex-shrink: 0;
        }
        .msg-ok {
            margin: 0;
            padding: 8px 10px;
            background: var(--ok-bg);
            border: 1px solid var(--ok-border);
            border-radius: 6px;
            color: var(--ok-fg);
            font: 11.5px var(--font-mono);
            white-space: pre-wrap;
            word-break: break-word;
            flex-shrink: 0;
        }

        dialog {
            border: 1px solid var(--border-default);
            border-radius: 8px;
            padding: 0;
            width: min(640px, 94vw);
            background: var(--bg-surface);
            color: var(--text-primary);
            box-shadow: 0 16px 36px rgba(1, 4, 9, 0.65);
        }
        dialog::backdrop { background: rgba(1, 4, 9, 0.68); }
        .dialog-header, .dialog-footer {
            padding: 10px 14px;
            background: var(--bg-overlay);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .dialog-header { justify-content: space-between; border-bottom: 1px solid var(--border-default); }
        .dialog-header h3 { margin: 0; font-size: 14px; }
        .dialog-body {
            padding: 14px;
            background: var(--bg-canvas);
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-height: 70vh;
            overflow-y: auto;
        }
        .dialog-footer { justify-content: flex-end; border-top: 1px solid var(--border-default); }

        .kv-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .kv-table th, .kv-table td { border: 1px solid var(--border-default); padding: 5px 8px; text-align: left; }
        .kv-table th { width: 130px; background: var(--bg-surface); color: var(--text-secondary); }
        .kv-table td { font-family: var(--font-mono); word-break: break-all; }

        .modal-section {
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-surface);
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .modal-section h4 {
            margin: 0;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--text-secondary);
        }
        .identity-grid {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 8px;
            align-items: end;
        }
        .muted { color: var(--text-secondary); font-size: 12px; margin: 0; }
        .warn-text { color: var(--warn-fg); font-size: 12px; margin: 0; }

        #browse-list {
            max-height: 45vh;
            overflow-y: auto;
            list-style: none;
            padding: 4px;
            margin: 0;
            border: 1px solid var(--border-default);
            border-radius: 6px;
            background: var(--bg-surface);
        }
        #browse-list button {
            width: 100%;
            text-align: left;
            background: transparent;
            border: none;
            padding: 6px 10px;
            color: var(--text-primary);
            font-family: var(--font-mono);
            font-size: 12px;
        }
        #browse-list button:hover { background: var(--bg-active); color: var(--accent-blue); }

        @media (max-width: 960px) {
            body { overflow: auto; }
            .workspace { flex-direction: column; overflow: visible; }
            .sidebar { width: 100%; border-right: none; border-bottom: 1px solid var(--border-default); max-height: 58vh; }
            .main-panel { min-height: 520px; }
            .identity-grid { grid-template-columns: 1fr; }
            .status-meta { display: none; }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="brand">
            <svg height="20" viewBox="0 0 16 16" width="20" aria-hidden="true">
                <path d="M8 0c4.42 0 8 3.58 8 8a8.013 8.013 0 0 1-5.45 7.59c-.4.08-.55-.17-.55-.38 0-.27.01-1.13.01-2.2 0-.75-.25-1.23-.54-1.48 1.78-.2 3.65-.88 3.65-3.95 0-.88-.31-1.59-.82-2.15.08-.2.36-1.02-.08-2.12 0 0-.67-.22-2.2.82-.64-.18-1.32-.27-2-.27-.68 0-1.36.09-2 .27-1.53-1.03-2.2-.82-2.2-.82-.44 1.1-.16 1.92-.08 2.12-.51.56-.82 1.28-.82 2.15 0 3.06 1.86 3.75 3.64 3.95-.23.2-.44.55-.51 1.07-.46.21-1.61.55-2.33-.66-.15-.24-.6-.83-1.23-.82-.67.01-.27.38.01.53.34.19.73.9.82 1.13.16.45.68 1.31 2.69.94 0 .67.01 1.3.01 1.49 0 .21-.15.45-.55.38A7.995 7.995 0 0 1 0 8c0-4.42 3.58-8 8-8Z"></path>
            </svg>
            <span>Git GUI</span>
        </div>

        <form id="pick" class="repo-picker">
            <label>
                <span class="repo-label">Repository</span>
                <input id="cwd" placeholder="Để trống = thư mục chạy server">
            </label>
            <button type="button" id="browse-open" class="btn">Chọn thư mục…</button>
            <button type="submit" id="check-submit" class="btn btn-primary">Kiểm tra</button>
        </form>

        <div class="topbar-actions">
            <button type="button" id="open-meta" class="btn" title="Thông tin Repo &amp; Danh tính Git">
                ⚙ Cấu hình Repo<span id="identity-badge" class="warn-dot" hidden title="Chưa cấu hình user.name / user.email"></span>
            </button>
            <button type="button" id="toggle-theme" class="btn" title="Đổi giao diện Sáng / Tối"><?= $defaultTheme === 'light' ? '🌙 Dark' : '☀️ Light' ?></button>
        </div>
    </header>

    <section id="not-repo-card" class="empty-state" hidden>
        <div class="empty-card">
            <h2>Thư mục này chưa phải là Git repository</h2>
            <p>Bạn có thể khởi tạo repo ngay tại đường dẫn bên dưới hoặc chọn một thư mục khác.</p>
            <div id="not-repo-path" class="mono-box"></div>
            <div class="empty-actions">
                <button id="init" type="button" class="btn-success">Khởi tạo repo (git init)</button>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px">
                    <input id="init-add" type="checkbox" checked> Add tất cả file sau khi tạo (git add .)
                </label>
            </div>
            <p id="init-result" class="msg-ok" hidden></p>
        </div>
    </section>

    <main id="workspace" class="workspace" hidden>
        <aside id="left-sidebar" class="sidebar">
            <nav class="tab-bar" role="tablist" aria-label="Bảng điều hướng">
                <button type="button" class="tab-btn active" role="tab" aria-selected="true" data-side-tab="changes">
                    Changes <span id="badge-changes" class="tab-badge">0</span>
                </button>
                <button type="button" class="tab-btn" role="tab" aria-selected="false" data-side-tab="history">
                    History
                </button>
                <button type="button" class="tab-btn" role="tab" aria-selected="false" data-side-tab="explorer">
                    Explorer
                </button>
            </nav>

            <section id="side-changes" class="sidebar-pane">
                <div class="pane-toolbar">
                    <div class="branch-info">
                        <span id="commit-branch" class="branch-pill">–</span>
                        <span id="commit-counts" class="pane-meta">–</span>
                    </div>
                    <button id="status-refresh" type="button" class="btn-sm" title="Làm mới trạng thái">↻</button>
                    <button id="add-all" type="button" class="btn-sm" disabled>Add tất cả</button>
                </div>

                <div class="pane-scroll">
                    <div id="group-conflicted" class="file-group" hidden>
                        <div class="file-group-head">
                            <span>Xung đột (Conflicted)</span>
                            <span id="count-conflicted" class="count-pill danger">0</span>
                        </div>
                        <ul id="list-conflicted" class="file-list"></ul>
                    </div>

                    <div id="group-staged" class="file-group">
                        <div class="file-group-head">
                            <span>Đã stage (Sẵn sàng commit)</span>
                            <span id="count-staged" class="count-pill ok">0</span>
                        </div>
                        <ul id="list-staged" class="file-list"></ul>
                    </div>

                    <div id="group-unstaged" class="file-group">
                        <div class="file-group-head">
                            <span>Chưa stage (Unstaged)</span>
                            <span id="count-unstaged" class="count-pill warn">0</span>
                        </div>
                        <ul id="list-unstaged" class="file-list"></ul>
                    </div>

                    <div id="group-untracked" class="file-group">
                        <div class="file-group-head">
                            <span>Tệp mới (Untracked)</span>
                            <span id="count-untracked" class="count-pill info">0</span>
                        </div>
                        <ul id="list-untracked" class="file-list"></ul>
                    </div>
                </div>

                <div class="commit-composer">
                    <textarea id="commit-message" rows="3" placeholder="Summary (bắt buộc) — Ctrl+Enter để commit"></textarea>
                    <button id="commit" type="button" class="btn-success" disabled>Commit</button>
                    <span id="commit-hint"></span>
                    <pre id="commit-result" class="msg-ok" hidden></pre>
                </div>
            </section>

            <section id="side-history" class="sidebar-pane is-hidden">
                <div class="pane-toolbar">
                    <span class="pane-meta" style="flex:1;font-weight:600">Lịch sử commit</span>
                    <button id="history-refresh" type="button" class="btn-sm">↻ Tải lại</button>
                </div>
                <div class="pane-scroll">
                    <pre id="log-error" class="msg-error" hidden></pre>
                    <div id="log-list" class="log-list"></div>
                    <p id="log-empty" class="muted" hidden>Chưa có commit nào.</p>
                    <button id="log-more" type="button" class="btn-full" hidden>Tải thêm commit cũ hơn</button>
                </div>
            </section>

            <section id="side-explorer" class="sidebar-pane is-hidden">
                <div class="pane-toolbar">
                    <input id="explorer-filter" placeholder="Lọc tệp theo đường dẫn…">
                    <button id="explorer-refresh" type="button" class="btn-sm" title="Làm mới Explorer">↻</button>
                </div>
                <div class="pane-scroll">
                    <div id="explorer-count" class="pane-meta"></div>
                    <pre id="explorer-error" class="msg-error" hidden></pre>
                    <ul id="explorer-tree" class="tree-list"></ul>
                    <p id="explorer-empty" class="muted" hidden>Không có tệp nào phù hợp.</p>
                </div>
            </section>
        </aside>

        <section class="main-panel">
            <nav class="tab-bar main-tabs" role="tablist" aria-label="Vùng xem chính">
                <button type="button" class="tab-btn main-tab-btn active" role="tab" aria-selected="true" data-main-tab="diff">Diff</button>
                <button type="button" class="tab-btn main-tab-btn" role="tab" aria-selected="false" data-main-tab="code">Code &amp; Blame</button>
                <button type="button" class="tab-btn main-tab-btn" role="tab" aria-selected="false" data-main-tab="restore">Khôi phục</button>
            </nav>

            <div id="view-diff" class="view-pane">
                <form id="diff-form" class="toolbar">
                    <label>Chế độ:
                        <select id="diff-mode">
                            <option value="worktree">Chưa stage (Worktree)</option>
                            <option value="staged">Đã stage (Staged)</option>
                            <option value="commit">Một commit</option>
                            <option value="commits">So sánh A → B</option>
                        </select>
                    </label>
                    <label id="diff-from-wrap" hidden>Từ (A):
                        <input id="diff-from" size="16" placeholder="hash A">
                    </label>
                    <label id="diff-to-wrap" hidden><span id="diff-to-label">Commit:</span>
                        <input id="diff-to" size="16" placeholder="hash đầy đủ">
                    </label>
                    <label>Tệp:
                        <input id="diff-path" size="22" placeholder="tuỳ chọn, vd: src/a.php">
                    </label>
                    <button type="submit" class="btn-primary">Xem diff</button>
                </form>

                <div id="diff-commit-bar" class="commit-banner" hidden>
                    <div id="diff-commit-meta" class="commit-banner-meta"></div>
                    <div class="commit-banner-actions">
                        <button type="button" id="diff-set-a" class="btn-sm">Chọn làm A</button>
                        <button type="button" id="diff-set-b" class="btn-sm">Chọn làm B</button>
                        <button type="button" id="diff-restore-commit" class="btn-sm btn-danger">Khôi phục về commit này</button>
                    </div>
                </div>

                <pre id="diff-error" class="msg-error" hidden></pre>
                <div id="diff-summary" class="pane-meta">Chọn một tệp ở Changes, một commit ở History, hoặc bấm Xem diff.</div>
                <ul id="diff-files"></ul>
                <div class="code-surface">
                    <pre id="diff-output" hidden></pre>
                </div>
            </div>

            <div id="view-code" class="view-pane is-hidden">
                <form id="code-form" class="toolbar">
                    <div class="seg-group" role="group" aria-label="Chế độ xem tệp">
                        <button type="button" id="code-mode-code" class="seg-btn active">Code</button>
                        <button type="button" id="code-mode-blame" class="seg-btn">Blame</button>
                    </div>
                    <label style="flex:1;min-width:180px">Tệp:
                        <input id="code-file" style="width:100%" required placeholder="vd: frontend/public/index.php">
                    </label>
                    <span id="blame-range" hidden style="display:inline-flex;align-items:center;gap:6px">
                        <label>Dòng <input id="blame-start" type="number" min="1" style="width:5em"></label>
                        <label>đến <input id="blame-end" type="number" min="1" style="width:5em"></label>
                    </span>
                    <button type="submit" id="code-submit" class="btn-primary">Tải</button>
                    <button type="button" id="code-stage-btn" class="btn-sm">Stage tệp</button>
                    <button type="button" id="code-restore-btn" class="btn-sm btn-danger">Khôi phục tệp</button>
                    <button type="button" id="code-copy-btn" class="btn-sm" title="Chép đường dẫn tệp">Chép path</button>
                </form>

                <pre id="code-error" class="msg-error" hidden></pre>
                <div id="code-meta" class="pane-meta">Chọn một tệp trong Explorer hoặc nhập đường dẫn rồi bấm Tải.</div>

                <div class="code-surface">
                    <table id="code-output" class="code-table" hidden>
                        <tbody id="code-body"></tbody>
                    </table>
                    <table id="blame-table" class="blame-table" hidden>
                        <thead><tr><th>Dòng</th><th>Commit</th><th>Tác giả</th><th>Thời gian</th><th>Nội dung</th></tr></thead>
                        <tbody id="blame-body"></tbody>
                    </table>
                </div>
            </div>

            <div id="view-restore" class="view-pane view-scroll is-hidden">
                <div class="restore-card">
                    <h2>Khôi phục về một commit (git restore)</h2>
                    <p class="restore-warn">
                        Thao tác này ghi đè cả vùng staging lẫn thư mục làm việc về đúng trạng thái của commit đích.
                        Backend yêu cầu đang mở <strong>thư mục gốc của repo</strong>, <strong>không còn thay đổi tracked chưa commit/stash</strong>,
                        mã commit <strong>đầy đủ 40 hoặc 64 ký tự hex</strong>, và không ghi đè tệp đang có sẵn ngoài Git.
                    </p>

                    <form id="restore-form" class="form-grid">
                        <div class="field">
                            <label for="restore-scope">Phạm vi khôi phục</label>
                            <select id="restore-scope">
                                <option value="file">Một tệp được Git theo dõi (file)</option>
                                <option value="repo">Toàn bộ repository (repo)</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="restore-commit-select">Chọn nhanh từ History</label>
                            <select id="restore-commit-select">
                                <option value="">— Chọn commit đã tải —</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="restore-hash">Mã commit đầy đủ (hash)</label>
                            <input id="restore-hash" required placeholder="40 hoặc 64 ký tự hex">
                            <span class="help">Bấm vào một commit ở tab History hoặc chọn từ danh sách trên để tự điền.</span>
                        </div>

                        <div id="restore-file-wrap" class="field">
                            <label for="restore-file">Đường dẫn tệp (tương đối từ gốc repo)</label>
                            <input id="restore-file" placeholder="vd: frontend/public/app.js">
                        </div>

                        <div>
                            <button type="submit" id="restore-submit" class="btn-danger">Khôi phục…</button>
                        </div>
                    </form>

                    <pre id="restore-result" class="msg-ok" hidden></pre>
                    <pre id="restore-error" class="msg-error" hidden></pre>
                </div>
            </div>
        </section>
    </main>

    <footer id="statusbar" class="statusbar">
        <span id="status-dot" class="status-dot"></span>
        <span id="status-text">Sẵn sàng.</span>
        <button type="button" id="status-detail-btn" class="btn-sm" hidden>Chi tiết</button>
        <span id="status-repo" class="status-meta"></span>
        <span id="status-branch" class="status-meta"></span>
    </footer>

    <dialog id="repo-modal">
        <div class="dialog-header">
            <h3>Cấu hình Repository &amp; Danh tính Git</h3>
            <button type="button" id="repo-modal-close">Đóng</button>
        </div>
        <div class="dialog-body">
            <div class="modal-section">
                <h4>Repository Info</h4>
                <p id="roots" class="muted"></p>
                <table id="info" class="kv-table" hidden></table>
                <p id="modal-init-hint" class="warn-text" hidden>Thư mục hiện tại chưa phải repo git. Đóng hộp thoại này để bấm “Khởi tạo repo (git init)”.</p>
            </div>

            <div class="modal-section">
                <h4>Git Identity (Author)</h4>
                <p id="identity-status" class="muted"></p>
                <form id="identity" class="identity-grid">
                    <div class="field">
                        <label for="identity-name">Name</label>
                        <input id="identity-name" required placeholder="Nguyễn Văn A">
                    </div>
                    <div class="field">
                        <label for="identity-email">Email</label>
                        <input id="identity-email" type="email" required placeholder="ten@example.com">
                    </div>
                    <button type="submit" class="btn-success">Lưu cấu hình</button>
                </form>
                <pre id="identity-error" class="msg-error" hidden></pre>
            </div>
        </div>
    </dialog>

    <dialog id="browser">
        <div class="dialog-header">
            <h3>Chọn thư mục làm Repository</h3>
            <button type="button" id="browse-up">⬆ Lên thư mục cha</button>
        </div>
        <div class="dialog-body">
            <div class="mono-box"><strong>Đang ở:</strong> <span id="browse-path"></span></div>
            <ul id="browse-list"></ul>
            <pre id="browse-error" class="msg-error" hidden></pre>
        </div>
        <div class="dialog-footer">
            <button type="button" id="browse-close">Huỷ</button>
            <button type="button" id="browse-choose" class="btn-success">Chọn thư mục này</button>
        </div>
    </dialog>

    <dialog id="restore-dialog">
        <div class="dialog-header">
            <h3>Xác nhận khôi phục</h3>
        </div>
        <div class="dialog-body">
            <p class="restore-warn">Hãy kiểm tra kỹ thông tin bên dưới trước khi thực hiện <code>git restore --staged --worktree</code>:</p>
            <table class="kv-table">
                <tr><th>Repo</th><td id="rd-cwd"></td></tr>
                <tr><th>Phạm vi</th><td id="rd-scope"></td></tr>
                <tr><th>Commit hash</th><td id="rd-hash"></td></tr>
                <tr id="rd-file-row"><th>Tệp</th><td id="rd-file"></td></tr>
            </table>
        </div>
        <div class="dialog-footer">
            <button type="button" id="rd-cancel">Huỷ</button>
            <button type="button" id="rd-confirm" class="btn-danger">Xác nhận khôi phục</button>
        </div>
    </dialog>

    <dialog id="status-detail-dialog">
        <div class="dialog-header">
            <h3>Chi tiết thông báo</h3>
            <button type="button" id="status-detail-close">Đóng</button>
        </div>
        <div class="dialog-body">
            <pre id="status-detail-text" class="msg-error"></pre>
        </div>
    </dialog>

    <script src="app.js?v=<?= $safeJsVersion ?>"></script>
</body>
</html>