<?php

declare(strict_types=1);

/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 * File này là "xưởng đóng gói bản đồ ngoại tuyến (offline)" cho sơ đồ mã nguồn.
 * Sau khi dự án đã được phân tích thành dữ liệu đồ thị, người dùng có thể muốn
 * tải sơ đồ đó về máy hoặc gửi cho đồng nghiệp mở trực tiếp bằng trình duyệt
 * (nhấn đúp file HTML là chạy, không cần bật server hay có mạng Internet).
 * File này sẽ gom toàn bộ CSS, JavaScript vẽ sơ đồ và dữ liệu đồ thị lại thành:
 *   1) Một file HTML duy nhất tự chạy (`singleHtml`), và
 *   2) Bộ 3 file tách rời (`index.html`, `styles.css`, `diagram.js`).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ: API xuất web/HTML của tính năng phân tích mã nguồn (sau khi đã
 *   có dữ liệu đồ thị từ AnalyzeCodebaseService).
 * - Gọi tới:
 *   + Đọc các file CSS & JS giao diện xem sơ đồ trong thư mục `frontend/public/code-analysis/`.
 *   + Dùng các hàm nội bộ của chính class: readAsset(), stripModuleSyntax(),
 *     safeInlineJson(), buildOfflineBootScript(), buildHtmlShell().
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * Bước 1: Đọc lần lượt 4 file CSS và 10 file JS giao diện xem sơ đồ theo đúng thứ tự phụ thuộc.
 * Bước 2: Gỡ bỏ cú pháp ES Module (import/export) khỏi các file JS để trình duyệt có thể chạy
 *         trực tiếp qua giao thức `file://` mà không bị lỗi bảo mật CORS.
 * Bước 3: Nhúng dữ liệu đồ thị JSON (đã mã hóa an toàn) vào đoạn mã khởi động offline.
 * Bước 4: Gói tất cả vào khung HTML hoàn chỉnh (cả bản gộp 1 file lẫn bản tách 3 file).
 * ============================================================================
 */

namespace App\CodeAnalysis\Export;

// Builds standalone offline HTML and 3-file (index.html + styles.css + diagram.js) bundles
// by packaging the pre-analyzed graph JSON with the frontend viewer UI modules.
final class BuildWebExportService
{
    private const STYLE_FILES = [
        'ui/base.css',
        'explorer/explorer.css',
        'inspector/inspector.css',
        'ui/overlays.css',
    ];

    // Topological order — zero circular dependencies, plain classic JS when ESM syntax is stripped
    private const VIEWER_JS_FILES = [
        'graph/node_styles.js',
        'graph/compute_layout_service.js',
        'graph/step_physics_service.js',
        'graph/draw_nodes_service.js',
        'graph/render_canvas_service.js',
        'graph/render_minimap_service.js',
        'graph/constellation_graph.js',
        'explorer/render_explorer_ui.js',
        'inspector/render_code_viewer_ui.js',
        'inspector/render_inspector_ui.js',
    ];

    private readonly string $frontendSrcDir;

    /**
     * Chức năng: Khởi tạo dịch vụ đóng gói bản xuất web và xác định thư mục chứa mã nguồn CSS/JS của trình xem sơ đồ.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $frontendSrcDir (tùy chọn đường dẫn thư mục chứa file CSS/JS; nếu để null sẽ tự trỏ tới `frontend/public/analysis`).
     * - Đầu ra: Không trả về giá trị (hàm khởi tạo đối tượng).
     * Gọi đến đâu: Hàm PHP `dirname(__DIR__, 4)` để lần ngược từ thư mục backend về thư mục gốc dự án.
     * Cách hoạt động:
     * - Bước 1: Nếu người gọi truyền đường dẫn tùy chỉnh thì dùng luôn đường dẫn đó.
     * - Bước 2: Nếu không truyền (null), tự ghép đường dẫn chuẩn `frontend/public/analysis` phù hợp với dấu phân cách của hệ điều hành.
     */
    public function __construct(?string $frontendSrcDir = null)
    {
        $this->frontendSrcDir = $frontendSrcDir ?? dirname(__DIR__, 4)
            . DIRECTORY_SEPARATOR . 'frontend'
            . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'code-analysis';
    }

    /**
     * Chức năng: Đóng gói dữ liệu đồ thị đã phân tích cùng CSS và JS thành cả bản 1 file HTML duy nhất lẫn bản tách 3 file (HTML + CSS + JS).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $graph (mảng dữ liệu đồ thị do AnalyzeCodebaseService::analyze() tạo ra).
     * - Đầu ra: Mảng gồm khóa 'singleHtml' (chuỗi HTML tự chạy) và khóa 'files' chứa nội dung 3 file 'index.html', 'styles.css', 'diagram.js'.
     * Gọi đến đâu: $this->readAsset(), self::stripModuleSyntax(), $this->buildOfflineBootScript(), $this->buildHtmlShell().
     * Cách hoạt động:
     * - Bước 1: Đọc toàn bộ 4 file CSS trong STYLE_FILES và ghép chúng thành một chuỗi CSS chung.
     * - Bước 2: Đọc toàn bộ 10 file JS trong VIEWER_JS_FILES, gỡ bỏ cú pháp import/export bằng stripModuleSyntax() rồi bọc cùng đoạn script khởi động vào một hàm IIFE `(function(){ 'use strict'; ... })();` để tránh xung đột biến toàn cục.
     * - Bước 3: Xử lý an toàn các chuỗi đóng thẻ style/script nếu vô tình xuất hiện trong mã nguồn để không làm vỡ cấu trúc HTML khi nhúng trực tiếp.
     * - Bước 4: Gọi buildHtmlShell() tạo bản 1 file HTML (nhúng thẳng CSS & JS) và bản 3 file tách rời (liên kết qua thẻ link và script).
     *
     * @param array<string, mixed> $graph
     * @return array{singleHtml: string, files: array{'index.html': string, 'styles.css': string, 'diagram.js': string}}
     */
    public function build(array $graph): array
    {
        // Đọc lần lượt tất cả các file CSS và JS giao diện vẽ sơ đồ
        $cssParts = array_map($this->readAsset(...), self::STYLE_FILES);
        $jsParts = array_map(
            fn (string $rel): string => self::stripModuleSyntax($this->readAsset($rel)),
            self::VIEWER_JS_FILES,
        );

        $cssSource = implode("\n\n", $cssParts);
        // Gộp toàn bộ JS + đoạn khởi chạy offline vào một khối hàm tự chạy (IIFE)
        $combinedJs = implode("\n\n", [
            '// Generated by Codebase Constellation — standalone offline viewer (works via file://)',
            '(function () {',
            "'use strict';",
            ...$jsParts,
            $this->buildOfflineBootScript($graph),
            '})();',
        ]);

        // Tránh lỗi đóng thẻ <style> hoặc <script> sớm nếu nội dung CSS/JS vô tình chứa chuỗi đóng thẻ tương ứng
        $safeCss = (string) preg_replace('/<\/style>/i', '<\\/style>', $cssSource);
        $safeJs = (string) preg_replace('/<\/script>/i', '<\\/script>', $combinedJs);
        $projectName = (string) ($graph['projectName'] ?? 'project');

        return [
            'singleHtml' => $this->buildHtmlShell($projectName, "<style>\n{$safeCss}\n  </style>", "<script>\n{$safeJs}\n  </script>"),
            'files' => [
                'index.html' => $this->buildHtmlShell($projectName, '<link rel="stylesheet" href="./styles.css" />', '<script defer src="./diagram.js"></script>'),
                'styles.css' => $cssSource,
                'diagram.js' => $combinedJs,
            ],
        ];
    }

    /**
     * Chức năng: Gỡ bỏ các câu lệnh `import` và `export` (ES Module) khỏi mã nguồn JS để có thể gộp nhiều file thành một file JS cổ điển chạy được khi mở trực tiếp từ ổ cứng (`file://`).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $src (chuỗi mã nguồn JavaScript dạng ES Module).
     * - Đầu ra: Chuỗi mã nguồn JavaScript thuần không còn từ khóa import/export.
     * Gọi đến đâu: Hàm PHP `preg_replace()` với 3 biểu thức chính quy.
     * Cách hoạt động:
     * - Bước 1: Xóa toàn bộ các dòng `import ... from '...';` (kể cả import nhiều dòng).
     * - Bước 2: Xóa từ khóa `export ` đứng trước khai báo hàm, biến, hằng số hoặc class (`export function`, `export const`, `export class`...).
     * - Bước 3: Xóa các dòng `export { ... };` ở cuối file và trả về kết quả.
     */
    public static function stripModuleSyntax(string $src): string
    {
        // Xóa lệnh import ... from '...'
        $out = (string) preg_replace('/^\s*import\s+.*?from\s+[\'"][^\'"]+[\'"];?\s*$/ms', '', $src);
        // Xóa tiền tố 'export ' trước function/const/let/var/class (giữ nguyên phần khai báo phía sau)
        $out = (string) preg_replace('/^export\s+(?=(?:async\s+)?(?:function|const|let|var|class)\b)/m', '', $out);
        // Xóa lệnh export dạng danh sách { a, b }
        return (string) preg_replace('/^\s*export\s*\{[^}]*\};?\s*$/m', '', $out);
    }

    /**
     * Chức năng: Chuyển dữ liệu PHP thành chuỗi JSON an toàn tuyệt đối để nhúng trực tiếp vào thẻ `<script>` trong HTML mà không gây lỗi cú pháp hay lỗ hổng chèn thẻ HTML (XSS).
     * Đầu vào / Đầu ra:
     * - Đầu vào: $data (mảng hoặc giá trị bất kỳ cần mã hóa thành JSON).
     * - Đầu ra: Chuỗi JSON đã thoát các ký tự nguy hiểm (`<`, `>`, `&`, và ký tự ngắt dòng đặc biệt U+2028/U+2029).
     * Gọi đến đâu: Hàm PHP `json_encode()` và `str_replace()`.
     * Cách hoạt động:
     * - Bước 1: Mã hóa dữ liệu bằng `json_encode` với các cờ thoát thẻ HTML (`JSON_HEX_TAG`, `JSON_HEX_AMP`), giữ nguyên dấu tiếng Việt Unicode và ném lỗi ngay nếu dữ liệu không thể mã hóa.
     * - Bước 2: Thay thế 2 ký tự phân tách dòng Unicode hiếm gặp (U+2028, U+2029) bằng chuỗi thoát để tránh lỗi cú pháp JS trên một số trình duyệt.
     */
    public static function safeInlineJson(mixed $data): string
    {
        $json = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        return str_replace(["\u{2028}", "\u{2029}"], ['\u2028', '\u2029'], $json);
    }

    /**
     * Chức năng: Đọc nội dung văn bản của một file tài nguyên (CSS hoặc JS) nằm trong thư mục frontend xem sơ đồ.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $relPath (tên hoặc đường dẫn tương đối của file trong thư mục `$this->frontendSrcDir`).
     * - Đầu ra: Chuỗi nội dung của file; ném ngoại lệ `RuntimeException` nếu không tìm thấy hoặc không đọc được file.
     * Gọi đến đâu: Hàm PHP `str_replace()` và `file_get_contents()`.
     * Cách hoạt động:
     * - Bước 1: Ghép đường dẫn tuyệt đối tới file tài nguyên theo dấu phân cách của hệ điều hành.
     * - Bước 2: Đọc toàn bộ nội dung file; nếu thất bại thì báo lỗi rõ ràng tên file không đọc được.
     */
    private function readAsset(string $relPath): string
    {
        $fullPath = $this->frontendSrcDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        $content = @file_get_contents($fullPath);
        if (!is_string($content)) {
            throw new \RuntimeException("Không thể đọc tệp frontend: {$relPath}");
        }
        return $content;
    }

    /**
     * Chức năng: Tạo đoạn mã JavaScript khởi động trình xem sơ đồ ở chế độ chỉ đọc (offline): nạp dữ liệu đồ thị, dựng cây thư mục, gắn bộ lọc ngôn ngữ, ô tìm kiếm, bảng chi tiết và ẩn các nút sửa/xóa file.
     * Đầu vào / Đầu ra:
     * - Đầu vào: $graph (mảng dữ liệu đồ thị dự án).
     * - Đầu ra: Chuỗi mã JavaScript sẵn sàng nối vào cuối file `diagram.js` hoặc thẻ `<script>`.
     * Gọi đến đâu: self::safeInlineJson(); đoạn JS sinh ra sẽ gọi các hàm frontend như `ConstellationGraph`, `renderNodeInspector`, `syncExplorerSelection`, `renderExplorerTree`.
     * Cách hoạt động:
     * - Bước 1: Loại bỏ trường `normalizedFiles` khỏi bản sao `$graph` để tránh nhúng trùng lặp nội dung file (vì từng nút file đã có sẵn nội dung), giúp file xuất nhẹ hơn đáng kể.
     * - Bước 2: Chuyển `$graph` thành JSON an toàn qua `safeInlineJson()`.
     * - Bước 3: Điền JSON vào mẫu mã JS `bootOfflineConstellation()` để khi mở trình duyệt, sơ đồ tự vẽ lên canvas, hiển thị thống kê, lọc ngôn ngữ, tìm kiếm và hỗ trợ mở sẵn một file qua tham số URL `?file=...`.
     *
     * @param array<string, mixed> $graph
     */
    private function buildOfflineBootScript(array $graph): string
    {
        // Drop normalizedFiles from embedded payload to avoid duplicating file contents
        unset($graph['normalizedFiles']);
        $payload = self::safeInlineJson($graph);

        return <<<JS

(function bootOfflineConstellation() {
  const GRAPH_DATA = {$payload};
  const sidebar = document.getElementById('sidebar');
  const folderListEl = document.getElementById('folderList');
  const inspElements = {
    panel: document.getElementById('inspector'),
    titleEl: document.getElementById('inspTitle'),
    pathEl: document.getElementById('inspPath'),
    metaEl: document.getElementById('inspMeta'),
    codeWrap: document.getElementById('inspCodeWrap'),
    depsWrap: document.getElementById('inspDeps'),
  };

  let hydratedGraph = null;
  let expanded = new Set();

  const renderer = new ConstellationGraph(document.getElementById('graphCanvas'), document.getElementById('minimapCanvas'), {
    onSelect: (node, opts) => {
      renderNodeInspector({
        elements: inspElements, node, graph: hydratedGraph, opts,
        callbacks: {
          onHoverEdge: (s, t) => renderer.setFocusedEdge(s, t),
          onSelectNode: (id, o) => renderer.selectNodeById(id, o),
          onSaveCode: () => {},
        },
      });
      // Hide live code editor button in read-only offline export
      const editBtn = document.getElementById('btnEditCode');
      if (editBtn) editBtn.style.display = 'none';
      syncExplorerSelection(folderListEl, node?.id || null);
    },
  });

  hydratedGraph = renderer.setGraph(GRAPH_DATA);
  expanded = new Set([hydratedGraph.rootFolderId]);
  for (const f of hydratedGraph.folders) if (f.depth === 1) expanded.add(f.id);

  document.getElementById('projectTitle').textContent = hydratedGraph.projectName;
  document.getElementById('statFolders').textContent = hydratedGraph.stats.totalFolders;
  document.getElementById('statFiles').textContent = hydratedGraph.stats.totalFiles;
  document.getElementById('statLinks').textContent = hydratedGraph.stats.totalDependencies;

  const langEl = document.getElementById('langFilters');
  for (const lang of ['php', 'js', 'html', 'css', 'sql', 'db', 'api', 'other']) {
    const count = hydratedGraph.stats.langCounts[lang] || 0;
    if (count === 0) continue;
    const chip = document.createElement('button');
    chip.type = 'button';
    chip.className = 'lang-chip';
    chip.innerHTML = '<span class="lang-dot ' + lang + '"></span><span>' + LANG_STYLE[lang].label + '</span><span style="color:var(--muted)">' + count + '</span>';
    chip.addEventListener('click', () => {
      renderer.toggleLanguage(lang);
      chip.classList.toggle('off', !renderer.options.enabledLangs.has(lang));
    });
    langEl.appendChild(chip);
  }

  const noop = () => {};
  renderExplorerTree({
    container: folderListEl, graph: hydratedGraph, expandedFolders: expanded,
    activeNodeId: null, focusedFolderId: null,
    actions: {
      onFocusFolder: (id) => renderer.focusFolder(id),
      onSelectNode: (id) => renderer.selectNodeById(id),
      onCreateFile: noop, onCreateFolder: noop, onRenameFile: noop,
      onRenameFolder: noop, onDeleteFile: noop, onDeleteFolder: noop,
    },
  });
  // Hide mutation buttons in read-only offline export
  folderListEl.querySelectorAll('.tree-actions').forEach(el => el.remove());

  document.getElementById('searchInput').addEventListener('input', (e) => renderer.setOptions({ searchQuery: e.target.value }));
  document.getElementById('btnFit').addEventListener('click', () => renderer.fitToView(true));
  document.getElementById('btnExportPng').addEventListener('click', () => renderer.exportPNG());
  document.getElementById('btnHideSidebar').addEventListener('click', () => sidebar.classList.add('collapsed'));
  document.getElementById('btnShowSidebar').addEventListener('click', () => sidebar.classList.remove('collapsed'));
  document.getElementById('btnCloseInsp').addEventListener('click', () => {
    renderer.selectedNode = null;
    inspElements.panel.classList.remove('visible', 'is-file');
  });
  document.getElementById('btnResetFocus').addEventListener('click', () => {
    renderer.focusFolder(null);
    syncExplorerSelection(folderListEl, null);
  });
  document.getElementById('chkDeps').addEventListener('change', (e) => renderer.setOptions({ showDeps: e.target.checked }));
  document.getElementById('chkStructure').addEventListener('change', (e) => renderer.setOptions({ showStructure: e.target.checked }));
  document.getElementById('chkRootHull').addEventListener('change', (e) => renderer.setOptions({ showRootHull: e.target.checked }));
  document.getElementById('chkAllLabels').addEventListener('change', (e) => renderer.setOptions({ showAllLabels: e.target.checked }));

  const initialFile = new URLSearchParams(location.search).get('file');
  if (initialFile) renderer.selectNodeById('file:' + initialFile);
})();

JS;
    }

    /**
     * Chức năng: Dựng khung trang HTML hoàn chỉnh cho trình xem sơ đồ ngoại tuyến (gồm canvas chính, thanh công cụ trên cùng, thanh bên trái, bảng chi tiết bên phải và bản đồ thu nhỏ minimap).
     * Đầu vào / Đầu ra:
     * - Đầu vào:
     *   + $projectName: Tên dự án hiển thị trên tiêu đề và giao diện.
     *   + $headTag: Thẻ nạp CSS (có thể là `<style>...</style>` cho bản 1 file hoặc `<link ...>` cho bản 3 file).
     *   + $scriptTag: Thẻ nạp JS (có thể là `<script>...</script>` cho bản 1 file hoặc `<script defer src=...>` cho bản 3 file).
     * - Đầu ra: Chuỗi tài liệu HTML5 hoàn chỉnh.
     * Gọi đến đâu: Hàm PHP `htmlspecialchars()` để thoát ký tự đặc biệt trong tên dự án.
     * Cách hoạt động:
     * - Bước 1: Mã hóa an toàn `$projectName` bằng `htmlspecialchars()` nhằm ngăn lỗi hiển thị HTML/XSS nếu tên dự án có ký tự đặc biệt.
     * - Bước 2: Chèn tên dự án, thẻ CSS và thẻ JS vào mẫu HTML cố định rồi trả về.
     */
    private function buildHtmlShell(string $projectName, string $headTag, string $scriptTag): string
    {
        $safeName = htmlspecialchars($projectName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{$safeName} — Codebase Constellation</title>
  {$headTag}
</head>
<body>
  <canvas id="graphCanvas"></canvas>
  <header class="topbar">
    <div class="brand"><i class="brand-diamond"></i><span>{$safeName}</span></div>
    <input id="searchInput" class="search-input" type="search" placeholder="Tìm file hoặc folder..." autocomplete="off" />
    <button id="btnFit" class="btn">Vừa màn hình</button>
    <button id="btnExportPng" class="btn">Xuất PNG</button>
  </header>
  <aside id="sidebar" class="sidebar">
    <div class="sidebar-head">
      <div id="projectTitle" class="project-title">{$safeName}</div>
      <button id="btnHideSidebar" class="btn btn-ghost">Hide</button>
    </div>
    <div class="sidebar-body">
      <div class="stats-grid">
        <div class="stat-cell"><div id="statFolders" class="stat-val">0</div><div class="stat-key">Folder</div></div>
        <div class="stat-cell"><div id="statFiles" class="stat-val">0</div><div class="stat-key">File</div></div>
        <div class="stat-cell"><div id="statLinks" class="stat-val">0</div><div class="stat-key">Liên kết</div></div>
      </div>
      <div><div class="section-label"><span>NGÔN NGỮ</span></div><div id="langFilters" class="lang-list"></div></div>
      <div>
        <div class="section-label"><span>HIỂN THỊ</span></div>
        <div class="toggle-list">
          <label class="toggle-item"><span>Liên kết code (import/use)</span><input id="chkDeps" type="checkbox" checked /></label>
          <label class="toggle-item"><span>Đường nối cấu trúc folder</span><input id="chkStructure" type="checkbox" checked /></label>
          <label class="toggle-item"><span>Viền bọc dự án gốc</span><input id="chkRootHull" type="checkbox" checked /></label>
          <label class="toggle-item"><span>Hiện toàn bộ tên file</span><input id="chkAllLabels" type="checkbox" /></label>
        </div>
        <div class="dir-legend" style="margin-top:8px;">
          <span class="dir-legend-item dir-out">➔ Gọi đi</span>
          <span class="dir-legend-item dir-in">➔ Được gọi</span>
        </div>
      </div>
      <div>
        <div class="section-label"><span>THƯ MỤC</span><button id="btnResetFocus" class="btn btn-ghost" style="font-size:10.5px;">Tất cả</button></div>
        <div id="folderList" class="folder-list"></div>
      </div>
    </div>
  </aside>
  <button id="btnShowSidebar" class="btn sidebar-reveal">Hiện bảng</button>
  <aside id="inspector" class="inspector">
    <div class="inspector-head"><div id="inspTitle" class="inspector-title"></div><button id="btnCloseInsp" class="btn btn-ghost">✕</button></div>
    <div id="inspPath" class="inspector-path"></div>
    <div id="inspMeta" class="stats-grid"></div>
    <div class="inspector-scroll"><div id="inspCodeWrap"></div><div id="inspDeps"></div></div>
  </aside>
  <div class="minimap-wrap" title="Click hoặc kéo để di chuyển bản đồ"><canvas id="minimapCanvas"></canvas></div>
  <div class="horizon-bar"></div>
  {$scriptTag}
</body>
</html>

HTML;
    }
}
