/**
 * Làm gì: Quản lý dự án đang xem trong màn hình sơ đồ, gồm quét, chỉnh sửa và xuất bản xem ngoại tuyến.
 * Dùng đến:
 * - frontend/public/code-analysis/api/graph_api_client.js: đọc và gửi dữ liệu giữa màn hình sơ đồ với phần phân tích mã nguồn trên máy.
 * - frontend/public/code-analysis/graph/constellation_graph.js: điều khiển việc chọn, kéo, phóng to và vẽ lại sơ đồ mã nguồn.
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 * - frontend/public/code-analysis/explorer/render_explorer_ui.js: vẽ cây thư mục của sơ đồ và chuyển thao tác thêm, đổi tên hoặc xóa cho phần quản lý dự án.
 * - frontend/public/code-analysis/workspace/read_browser_files_service.js: đọc những tệp hoặc thư mục người dùng chọn và kéo thả vào màn hình sơ đồ.
 * - frontend/public/code-analysis/inspector/render_inspector_ui.js: hiển thị thông tin chi tiết và các liên kết của phần đang chọn trên sơ đồ.
 * - frontend/public/code-analysis/export/download_export_service.js: lưu sơ đồ thành tệp HTML hoặc bộ tệp xem được khi không có mạng.
 */

// Frontend application bootstrap: pure UI state coordinator calling backend REST APIs.

import { fetchDemoGraph, scanLocalDirectory, analyzeWorkspace, requestWebExport } from '../api/graph_api_client.js';
import { ConstellationGraph } from '../graph/constellation_graph.js';
import { LANG_STYLE } from '../graph/node_styles.js';
import { renderExplorerTree, openInlineTreePrompt, syncExplorerSelection } from '../explorer/render_explorer_ui.js';
import { readDroppedFolderItems, isBinaryPath } from './read_browser_files_service.js';
import { renderNodeInspector } from '../inspector/render_inspector_ui.js';
import { downloadSingleHtml, saveSeparateWebFiles } from '../export/download_export_service.js';

// Lưu sẵn các thẻ HTML chính để cập nhật giao diện nhanh mà không cần tìm lặp lại
const folderListEl = document.getElementById('folderList');
const toastEl = document.getElementById('toast');
const dropOverlay = document.getElementById('dropOverlay');
const inspElements = {
  panel: document.getElementById('inspector'),
  titleEl: document.getElementById('inspTitle'),
  pathEl: document.getElementById('inspPath'),
  metaEl: document.getElementById('inspMeta'),
  codeWrap: document.getElementById('inspCodeWrap'),
  depsWrap: document.getElementById('inspDeps'),
};

// Trạng thái dùng chung toàn trang: đồ thị đã nạp, danh sách file thô, thư mục rỗng thêm tay,
// tập ID thư mục đang mở rộng trên cây và bộ đếm hẹn giờ ẩn thông báo toast.
const state = { graph: null, rawFiles: [], extraFolders: [], expanded: new Set(), toastTimer: null };

/**
 * Làm gì: Hiển thị một thông báo ngắn (toast) nổi ở phía dưới màn hình rồi tự ẩn sau 2.8 giây.
 * Cách làm:
 * 1. Gán chữ vào thẻ thông báo và bật lớp CSS.show.
 * 2. Hủy bộ đếm ẩn cũ (nếu thông báo trước chưa kịp tắt) rồi đặt hẹn giờ 2800ms để gỡ.show.
 */
function showToast(msg) {
  toastEl.textContent = msg;
  toastEl.classList.add('show');
  clearTimeout(state.toastTimer);
  state.toastTimer = setTimeout(() => toastEl.classList.remove('show'), 2800);
}

// Khởi tạo bộ điều khiển sơ đồ chòm sao trên 2 canvas (sơ đồ chính + bản đồ thu nhỏ).
// Khi người dùng bấm chọn 1 nút trên sơ đồ, tự động mở bảng Inspector và đánh dấu trên cây thư mục.
const renderer = new ConstellationGraph(document.getElementById('graphCanvas'), document.getElementById('minimapCanvas'), {
  onSelect: (node, opts) => {
    renderInspector(node, opts);
    syncExplorerSelection(folderListEl, node?.id || null);
  },
});

/**
 * Làm gì: Cập nhật bảng chi tiết theo nút đang chọn.
 * Cách làm:
 * 1. Lấy nút, các liên kết và nội dung tệp hiện tại.
 * 2. Dựng bảng chi tiết với thao tác chọn đích, sửa và lưu nội dung.
 * Dùng đến:
 * - frontend/public/code-analysis/inspector/render_inspector_ui.js: hiển thị thông tin chi tiết và các liên kết của phần đang chọn trên sơ đồ.
 */
function renderInspector(node, opts = {}) {
  renderNodeInspector({
    elements: inspElements,
    node,
    graph: state.graph,
    opts,
    callbacks: {
      onHoverEdge: (s, t) => renderer.setFocusedEdge(s, t),
      onSelectNode: (id, o) => renderer.selectNodeById(id, o),
      onSaveCode: async (filePath, nodeId, content) => {
        // Cập nhật nội dung file trong bộ nhớ tạm rồi nhờ backend tính lại các đường import/use
        const entry = state.rawFiles.find(f => f.path === filePath);
        if (entry) { entry.content = content; entry.size = content.length; }
        await reanalyzeOnBackend(nodeId, `Đã cập nhật ${filePath} và tính lại liên kết`);
      },
    },
  });
}

/**
 * Làm gì: Bảo đảm dữ liệu đồ thị nhận từ phần máy chủ luôn có đầy đủ bộ số liệu thống kê graph.stats (tổng tệp, tổng thư mục, tổng liên kết và số lượng tệp theo từng ngôn ngữ).
 * Cách làm:
 * 1. Đọc danh sách nodes, danh sách thư mục, edges (dùng mảng rỗng nếu thiếu).
 * 2. Đếm số nút thuộc từng ngôn ngữ (php, js, html, css, sql, db, api, other).
 * 3. Bổ sung các chỉ số còn thiếu bằng toán tử ?? (ưu tiên số liệu phần máy chủ gửi nếu có sẵn).
 */
function ensureGraphStats(graph) {
  const stats = graph.stats || {};
  const nodes = graph.nodes || [];
  const folders = graph.folders || [];
  const edges = graph.edges || [];
  const files = graph.normalizedFiles || nodes.filter(node => node.kind === 'file');
  const langCounts = {php: 0, js: 0, html: 0, css: 0, sql: 0, db: 0, api: 0, other: 0};
  for (const node of nodes) {
    if (node.kind !== 'folder' && Object.prototype.hasOwnProperty.call(langCounts, node.lang)) langCounts[node.lang]++;
  }
  graph.stats = {
    ...stats,
    totalFiles: stats.totalFiles ?? files.length,
    totalFolders: stats.totalFolders ?? Math.max(0, folders.length - 1),
    totalDependencies: stats.totalDependencies ?? edges.filter(edge => edge.kind === 'dependency').length,
    langCounts: {...langCounts, ...(stats.langCounts || {})},
  };
  return graph;
}

/**
 * Làm gì: Vẽ các nút lọc (chip) theo từng ngôn ngữ lập trình xuất hiện trong dự án (ví dụ: PHP 12, JS 8...) để người dùng bấm bật/tắt ngôn ngữ đó trên sơ đồ.
 * Cách làm:
 * 1. Xóa sạch danh sách chip cũ trong #thông tin cần.
 * 2. Duyệt lần lượt 8 nhóm ngôn ngữ; bỏ qua ngôn ngữ có 0 tệp.
 * 3. Tạo nút chip kèm chấm màu, tên ngôn ngữ, số lượng tệp và gắn sự kiện click bật/tắt lọc.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */
function renderLangChips(graph) {
  const el = document.getElementById('langFilters');
  el.innerHTML = '';
  for (const lang of ['php', 'js', 'html', 'css', 'sql', 'db', 'api', 'other']) {
    const count = graph.stats.langCounts[lang] || 0;
    if (count === 0) continue;
    const chip = document.createElement('button');
    chip.type = 'button';
    chip.className = 'lang-chip' + (renderer.options.enabledLangs.has(lang) ? '' : ' off');
    chip.innerHTML = `<span class="lang-dot ${lang}"></span><span>${LANG_STYLE[lang].label}</span><span style="color:var(--muted)">${count}</span>`;
    chip.addEventListener('click', () => {
      renderer.toggleLanguage(lang);
      chip.classList.toggle('off', !renderer.options.enabledLangs.has(lang));
    });
    el.appendChild(chip);
  }
}

/**
 * Làm gì: Cập nhật cây tệp cùng thông tin tổng quan dự án.
 * Cách làm:
 * 1. Lấy dữ liệu sơ đồ và các lựa chọn hiển thị hiện tại.
 * 2. Dựng lại cây và các số đếm trong bảng bên trái.
 * Dùng đến:
 * - frontend/public/code-analysis/explorer/render_explorer_ui.js: vẽ cây thư mục của sơ đồ và chuyển thao tác thêm, đổi tên hoặc xóa cho phần quản lý dự án.
 */
function renderSidebar() {
  const g = state.graph;
  document.getElementById('projectTitle').textContent = g.projectName;
  document.getElementById('statFolders').textContent = g.stats.totalFolders;
  document.getElementById('statFiles').textContent = g.stats.totalFiles;
  document.getElementById('statLinks').textContent = g.stats.totalDependencies;
  renderLangChips(g);
  renderExplorerTree({
    container: folderListEl,
    graph: g,
    expandedFolders: state.expanded,
    activeNodeId: renderer.selectedNode?.id || null,
    focusedFolderId: renderer.options.focusedFolderId,
    actions: {
      onFocusFolder: (id, isOpen) => {
        if (id) renderer.setFolderCollapsed(id, !isOpen);
        renderer.focusFolder(id);
        const folderNode = id ? state.graph?.nodeMap.get(id) || null : null;
        renderer.selectedNode = folderNode;
        renderInspector(folderNode);
      },
      onSelectNode: (id) => renderer.selectNodeById(id),
      onCreateFile: (dir, name) => mutateCreateFile(dir, name),
      onCreateFolder: (dir, name) => mutateCreateFolder(dir, name),
      onRenameFile: (oldPath, newName) => mutateRenameFile(oldPath, newName),
      onRenameFolder: (oldDir, newName) => mutateRenameFolder(oldDir, newName),
      onDeleteFile: (filePath) => mutateDeleteFile(filePath),
      onDeleteFolder: (dirPath, count) => mutateDeleteFolder(dirPath, count),
    },
  });
}

/**
 * Làm gì: Đưa kết quả phân tích của máy chủ lên giao diện.
 * Cách làm:
 * 1. Cập nhật dữ liệu sơ đồ và các lựa chọn thư mục.
 * 2. Nạp sơ đồ vào vùng vẽ rồi làm mới cây tệp và bảng chi tiết.
 */
function applyBackendGraph(rawGraph, opts = {}) {
  const hydrated = renderer.setGraph(ensureGraphStats(rawGraph));
  state.graph = hydrated;
  state.rawFiles = rawGraph.normalizedFiles || hydrated.nodes
    .filter(n => n.kind === 'file')
    .map(n => ({ path: n.path, content: n.content, size: n.size, isBinary: n.isBinary }));
  if (opts.extraFolders) state.extraFolders = opts.extraFolders.slice();
  if (!opts.preserveExpanded) {
    // Mở sẵn thư mục gốc và các thư mục con cấp 1 để người dùng nhìn thấy ngay cấu trúc chính
    state.expanded = new Set([hydrated.rootFolderId]);
    for (const f of hydrated.folders) if (f.depth === 1) state.expanded.add(f.id);
  }
  renderSidebar();
  if (opts.selectNodeId && hydrated.nodeMap.has(opts.selectNodeId)) renderer.selectNodeById(opts.selectNodeId);
  else renderInspector(null);
  if (opts.message) showToast(opts.message);
}

/**
 * Làm gì: Gửi nội dung dự án hiện tại để máy chủ phân tích lại.
 * Cách làm:
 * 1. Thu thập tệp, thư mục và thông tin dự án đang sửa.
 * 2. Gửi yêu cầu rồi áp dụng kết quả; báo lỗi nếu phân tích thất bại.
 * Dùng đến:
 * - frontend/public/code-analysis/api/graph_api_client.js: đọc và gửi dữ liệu giữa màn hình sơ đồ với phần phân tích mã nguồn trên máy.
 */
async function reanalyzeOnBackend(selectNodeId, message) {
  try {
    const graph = await analyzeWorkspace({
      projectName: state.graph.projectName,
      files: state.rawFiles,
      extraFolders: state.extraFolders,
    });
    applyBackendGraph(graph, { preserveExpanded: true, selectNodeId, message });
  } catch (err) {
    showToast(`Lỗi phân tích: ${err.message}`);
  }
}

/**
 * Làm gì: Ghép tên thư mục và tên tệp thành một đường dẫn chuẩn dùng dấu / và không dư dấu / đầu.
 */
const cleanJoin = (dir, name) => [dir, name].filter(Boolean).join('/').replace(/\\/g, '/').replace(/\/+/g, '/').replace(/^\/+/, '');

/**
 * Làm gì: Lấy đường dẫn thư mục cha của một đường dẫn tệp/thư mục.
 */
const parentOf = (p) => (p.includes('/') ? p.slice(0, p.lastIndexOf('/')) : '');

/**
 * Làm gì: Thêm một tệp mới vào không gian làm việc mô phỏng trên sơ đồ rồi tính lại liên kết.
 * Cách làm:
 * 1. Ghép đường dẫn đầy đủ và kiểm tra không rỗng, không trùng tên (không phân biệt hoa/thường).
 * 2. Sinh sẵn khung code mẫu nếu đuôi là.php hoặc.html, thêm vào state.thông tin cần.
 * 3. Đánh dấu mở rộng tất cả thư mục cha trên cây để nhìn thấy tệp mới, rồi gọi phần máy chủ phân tích lại.
 * Dùng đến:
 * - frontend/public/code-analysis/workspace/read_browser_files_service.js: đọc những tệp hoặc thư mục người dùng chọn và kéo thả vào màn hình sơ đồ.
 */
async function mutateCreateFile(dir, name) {
  const full = cleanJoin(dir, name);
  if (!full || state.rawFiles.some(f => f.path.toLowerCase() === full.toLowerCase())) {
    return showToast(full ? `File đã tồn tại: ${full}` : 'Tên file không hợp lệ');
  }
  const ext = full.split('.').pop().toLowerCase();
  // Tạo sẵn khung code tối thiểu cho file PHP hoặc HTML mới
  const content = ext === 'php' ? '<?php\n\n' : ext === 'html' ? '<!DOCTYPE html>\n<html>\n<body>\n</body>\n</html>\n' : '';
  state.rawFiles.push({ path: full, content, size: content.length, isBinary: isBinaryPath(full) });
  // Tự mở tất cả thư mục cha trong cây để file vừa tạo hiện rõ ngay lập tức
  for (let d = parentOf(full); d; d = parentOf(d)) state.expanded.add(`dir:${d}`);
  await reanalyzeOnBackend(`file:${full}`, `Đã tạo file ${full}`);
}

/**
 * Làm gì: Tạo thư mục mới trong dự án đang xem.
 * Cách làm:
 * 1. Kiểm tra tên và đường dẫn để tránh trùng hoặc không hợp lệ.
 * 2. Ghi nhận thư mục rỗng, mở nhánh cha và phân tích lại dự án.
 */
async function mutateCreateFolder(dir, name) {
  const full = cleanJoin(dir, name);
  if (!full) return;
  if (!state.extraFolders.includes(full)) state.extraFolders.push(full);
  for (let d = full; d; d = parentOf(d)) state.expanded.add(`dir:${d}`);
  await reanalyzeOnBackend(`dir:${full}`, `Đã tạo thư mục ${full}/`);
}

/**
 * Làm gì: Đổi tên hoặc đường dẫn một tệp trong dự án đang xem.
 * Cách làm:
 * 1. Kiểm tra đường dẫn mới và tìm tệp cần đổi tên.
 * 2. Cập nhật đường dẫn, đánh dấu thay đổi rồi phân tích lại dự án.
 * Dùng đến:
 * - frontend/public/code-analysis/workspace/read_browser_files_service.js: đọc những tệp hoặc thư mục người dùng chọn và kéo thả vào màn hình sơ đồ.
 */
async function mutateRenameFile(oldPath, newName) {
  const next = cleanJoin(parentOf(oldPath), newName);
  if (!next || next === oldPath) return;
  if (state.rawFiles.some(f => f.path.toLowerCase() === next.toLowerCase())) return showToast(`Đã tồn tại: ${next}`);
  const item = state.rawFiles.find(f => f.path === oldPath);
  if (!item) return;
  item.path = next;
  item.isBinary = isBinaryPath(next);
  await reanalyzeOnBackend(`file:${next}`, `Đã đổi tên → ${next}`);
}

/**
 * Làm gì: Đổi tên thư mục cùng đường dẫn các tệp, thư mục con.
 * Cách làm:
 * 1. Kiểm tra tên mới và tránh trùng đường dẫn.
 * 2. Thay phần đường dẫn gốc cho mọi mục bên trong rồi phân tích lại.
 */
async function mutateRenameFolder(oldDir, newName) {
  const next = cleanJoin(parentOf(oldDir), newName);
  if (!next || next === oldDir) return;
  const oldP = oldDir + '/', newP = next + '/';
  for (const f of state.rawFiles) if (f.path.startsWith(oldP)) f.path = newP + f.path.slice(oldP.length);
  state.extraFolders = state.extraFolders.map(d => d === oldDir ? next : (d.startsWith(oldP) ? newP + d.slice(oldP.length) : d));
  if (state.expanded.delete(`dir:${oldDir}`)) state.expanded.add(`dir:${next}`);
  await reanalyzeOnBackend(`dir:${next}`, `Đã đổi tên thư mục → ${next}/`);
}

/**
 * Làm gì: Xóa một tệp khỏi sơ đồ mô phỏng và tính lại toàn bộ liên kết còn lại.
 */
async function mutateDeleteFile(filePath) {
  state.rawFiles = state.rawFiles.filter(f => f.path !== filePath);
  await reanalyzeOnBackend(null, `Đã xóa file ${filePath}`);
}

/**
 * Làm gì: Bỏ một thư mục cùng mọi mục bên trong khỏi dự án đang xem.
 * Cách làm:
 * 1. Xác nhận phạm vi thư mục cần bỏ.
 * 2. Lọc các tệp và thư mục con, dọn trạng thái cây rồi phân tích lại.
 */
async function mutateDeleteFolder(dirPath, count) {
  if (count > 0 && !confirm(`Xóa thư mục "${dirPath}" và ${count} file bên trong khỏi sơ đồ?`)) return;
  const p = dirPath + '/';
  state.rawFiles = state.rawFiles.filter(f => !f.path.startsWith(p));
  state.extraFolders = state.extraFolders.filter(d => d !== dirPath && !d.startsWith(p));
  state.expanded.delete(`dir:${dirPath}`);
  await reanalyzeOnBackend(null, `Đã xóa thư mục ${dirPath}/`);
}

/**
 * Làm gì: Yêu cầu phần máy chủ quét một thư mục thật trên máy tính và vẽ sơ đồ kiến trúc của nó.
 * Cách làm:
 * 1. Hiện thông báo đang quét để người dùng biết hệ thống đang làm việc.
 * 2. Gọi lấy đồ thị + danh sách thư mục rỗng.
 * 3. Áp dụng đồ thị lên giao diện; nếu có lỗi thì hiển thị toast lỗi.
 * Dùng đến:
 * - frontend/public/code-analysis/api/graph_api_client.js: đọc và gửi dữ liệu giữa màn hình sơ đồ với phần phân tích mã nguồn trên máy.
 */
async function loadLocalPath(dir, selectFile = null) {
  showToast('Backend đang quét & phân tích...');
  try {
    const data = await scanLocalDirectory(dir);
    const graph = ensureGraphStats(data.graph);
    applyBackendGraph(graph, {
      extraFolders: data.extraFolders || [],
      selectNodeId: selectFile ? `file:${selectFile}` : null,
      message: `Đã vẽ ${graph.stats.totalFiles} file · ${graph.stats.totalFolders} cụm · ${graph.stats.totalDependencies} liên kết`,
    });
  } catch (err) {
    showToast(`Lỗi: ${err.message}`);
  }
}

/**
 * Làm gì: Tải dự án mẫu dựng sẵn từ phần máy chủ để người dùng trải nghiệm sơ đồ ngay cả khi chưa mở kho.
 * Cách làm:
 * 1. Gọi API lấy đồ thị mẫu và đảm bảo đủ số liệu thống kê.
 * 2. Đưa đồ thị vào giao diện và hiện thông báo số lượng tệp/liên kết.
 * 3. Nếu mất kết nối phần máy chủ thì hiện toast báo lỗi.
 * Dùng đến:
 * - frontend/public/code-analysis/api/graph_api_client.js: đọc và gửi dữ liệu giữa màn hình sơ đồ với phần phân tích mã nguồn trên máy.
 */
async function loadDemo(selectFile = null) {
  try {
    const graph = ensureGraphStats(await fetchDemoGraph());
    applyBackendGraph(graph, {
      extraFolders: [],
      selectNodeId: selectFile ? `file:${selectFile}` : null,
      message: `Đã tải dự án mẫu (${graph.stats.totalFiles} file · ${graph.stats.totalDependencies} liên kết)`,
    });
  } catch (err) {
    showToast(`Lỗi kết nối backend: ${err.message}`);
  }
}

/**
 * ==============================================================================
 * KHỐI GẮN SỰ KIỆN GIAO DIỆN (Thanh công cụ, Sidebar, Checkbox hiển thị, Menu xuất)
 * Chức năng: Nối mọi nút bấm, ô nhập và công tắc trên HTML vào hành động tương ứng.
 * Đầu vào / Đầu ra: lắng nghe sự kiện DOM (`submit`, `input`, `click`, `change`).
 * Gọi đến đâu: gọi `loadLocalPath`, `loadDemo`, `renderer.*`, `openInlineTreePrompt`,
 *   `mutateCreateFile/Folder`, `requestWebExport`, `downloadSingleHtml`, `saveSeparateWebFiles`.
 * Cách hoạt động: mỗi phần tử theo `id` được gắn 1 hàm phản hồi ngắn gọn, tự cập nhật
 *   đồ thị hoặc gọi API xuất file khi người dùng thao tác.
 * ==============================================================================
 */
// Wire toolbar, sidebar, export menu, and drag-and-drop events
document.getElementById('scanForm').addEventListener('submit', (e) => {
  e.preventDefault();
  const dir = document.getElementById('pathInput').value.trim();
  if (dir) loadLocalPath(dir);
});

document.getElementById('searchInput').addEventListener('input', (e) => renderer.setOptions({ searchQuery: e.target.value }));
document.getElementById('btnDemo').addEventListener('click', () => loadDemo());
document.getElementById('btnFit').addEventListener('click', () => renderer.fitToView(true));
document.getElementById('btnCloseInsp').addEventListener('click', () => { renderer.selectedNode = null; renderInspector(null); });
document.getElementById('btnResetFocus').addEventListener('click', () => { renderer.focusFolder(null); syncExplorerSelection(folderListEl, null); });
document.getElementById('btnNewRootFile').addEventListener('click', () => openInlineTreePrompt(folderListEl, 'ten-file...', (n) => mutateCreateFile('', n)));
document.getElementById('btnNewRootFolder').addEventListener('click', () => openInlineTreePrompt(folderListEl, 'ten-thu-muc...', (n) => mutateCreateFolder('', n)));
document.getElementById('btnExpandAll').addEventListener('click', () => { if (!state.graph) return; state.graph.folders.forEach(f => state.expanded.add(f.id)); renderSidebar(); });
document.getElementById('btnCollapseAll').addEventListener('click', () => { if (!state.graph) return; state.expanded = new Set([state.graph.rootFolderId]); renderSidebar(); });

// Các công tắc bật/tắt 4 lớp hình ảnh trên Canvas
document.getElementById('chkDeps').addEventListener('change', (e) => renderer.setOptions({ showDeps: e.target.checked }));
document.getElementById('chkStructure').addEventListener('change', (e) => renderer.setOptions({ showStructure: e.target.checked }));
document.getElementById('chkRootHull').addEventListener('change', (e) => renderer.setOptions({ showRootHull: e.target.checked }));
document.getElementById('chkAllLabels').addEventListener('change', (e) => renderer.setOptions({ showAllLabels: e.target.checked }));

// Menu thả xuống Xuất sơ đồ: PNG, 1 file HTML tự chạy offline, hoặc bộ 3 file HTML/CSS/JS
const exportMenu = document.getElementById('exportMenu');
document.getElementById('btnExportMenu').addEventListener('click', (e) => { e.stopPropagation(); exportMenu.classList.toggle('open'); });
window.addEventListener('click', () => exportMenu.classList.remove('open'));
document.getElementById('btnExportPng').addEventListener('click', () => { exportMenu.classList.remove('open'); renderer.exportPNG(); });
document.getElementById('btnExportHtml').addEventListener('click', async () => {
  exportMenu.classList.remove('open');
  if (!state.graph) return;
  try {
    const bundle = await requestWebExport({ projectName: state.graph.projectName, files: state.rawFiles, extraFolders: state.extraFolders });
    downloadSingleHtml(state.graph.projectName, bundle.singleHtml);
    showToast('Đã xuất 1 file HTML chạy offline');
  } catch (err) { showToast(`Lỗi xuất HTML: ${err.message}`); }
});
document.getElementById('btnExportWebFiles').addEventListener('click', async () => {
  exportMenu.classList.remove('open');
  if (!state.graph) return;
  try {
    const bundle = await requestWebExport({ projectName: state.graph.projectName, files: state.rawFiles, extraFolders: state.extraFolders });
    const res = await saveSeparateWebFiles(bundle.files);
    if (res.mode === 'directory') showToast('Đã lưu index.html, styles.css, diagram.js vào thư mục đã chọn');
    else if (res.mode === 'downloads') showToast('Đã tải xuống 3 file: index.html, styles.css, diagram.js');
  } catch (err) { showToast(`Lỗi xuất HTML/CSS/JS: ${err.message}`); }
});

/**
 * ==============================================================================
 * KHỐI XỬ LÝ KÉO-THẢ THƯ MỤC VÀO TRÌNH DUYỆT (Drag & Drop)
 * Chức năng: Cho phép người dùng kéo trực tiếp cả thư mục dự án từ máy tính thả vào
 *   cửa sổ trình duyệt để đọc nội dung và gửi lên backend vẽ sơ đồ.
 * Đầu vào / Đầu ra: sự kiện `dragenter`, `dragover`, `dragleave`, `drop` trên `window`.
 * Gọi đến đâu: gọi `readDroppedFolderItems` (`read_browser_files_service.js`),
 *   `analyzeWorkspace` (`POST /api/analyze`), `ensureGraphStats`, `applyBackendGraph`.
 * Cách hoạt động:
 * - Dùng biến đếm `dragDepth` để tránh màn phủ bị nhấp nháy khi chuột đi qua các thẻ con.
 * - Khi thả chuột (`drop`), tắt màn phủ, đọc toàn bộ cây file từ `e.dataTransfer.items`,
 *   gửi lên backend phân tích và vẽ lại sơ đồ.
 * ==============================================================================
 */
let dragDepth = 0;
window.addEventListener('dragenter', (e) => { e.preventDefault(); dragDepth++; dropOverlay.classList.add('active'); });
window.addEventListener('dragover', (e) => e.preventDefault());
window.addEventListener('dragleave', () => { dragDepth = Math.max(0, dragDepth - 1); if (dragDepth === 0) dropOverlay.classList.remove('active'); });
window.addEventListener('drop', async (e) => {
  e.preventDefault(); dragDepth = 0; dropOverlay.classList.remove('active');
  if (!e.dataTransfer?.items?.length) return;
  showToast('Đang đọc & gửi thư mục lên backend...');
  const payload = await readDroppedFolderItems(e.dataTransfer.items);
  try {
    const graph = await analyzeWorkspace(payload);
    const completeGraph = ensureGraphStats(graph);
    applyBackendGraph(completeGraph, { extraFolders: payload.extraFolders, message: `Đã vẽ ${completeGraph.stats.totalFiles} file · ${completeGraph.stats.totalDependencies} liên kết` });
  } catch (err) { showToast(`Lỗi: ${err.message}`); }
});

/**
 * ==============================================================================
 * KHỐI NHẬN LỆNH TỪ ỨNG DỤNG GIT GUI CHA (window.postMessage)
 * Chức năng: Lắng nghe yêu cầu điều khiển từ cửa sổ Git GUI khi trang này chạy trong iframe.
 * Đầu vào / Đầu ra: nhận `MessageEvent` có `data.type` thuộc nhóm `analysis:*`.
 * Gọi đến đâu: gọi `loadLocalPath`, `loadDemo`, `renderer.fitToView`, `renderer._zoomAt`,
 *   `renderer.resize`, `renderer._invalidate`.
 * Cách hoạt động:
 * - Bước 1 (Bảo mật): Chỉ chấp nhận thông điệp cùng nguồn (`event.origin === window.location.origin`).
 * - Bước 2: Phân nhánh theo `payload.type`: quét repo (`analysis:scan`), phóng to/thu nhỏ
 *   (`analysis:zoom`, `analysis:zoom-at`), làm mới kích thước khi chuyển tab (`analysis:activate`),
 *   hoặc tải dự án mẫu (`analysis:demo`).
 * ==============================================================================
 */
// Listen for commands from parent Git GUI workspace (same-origin only)
window.addEventListener('message', (event) => {
  // Bảo mật: từ chối mọi thông điệp đến từ tên miền khác
  if (event.origin !== window.location.origin) return;
  const payload = event.data;
  if (!payload || typeof payload !== 'object') return;
  if (payload.type === 'analysis:scan' && typeof payload.dir === 'string' && payload.dir.trim()) {
    const dir = payload.dir.trim();
    document.getElementById('pathInput').value = dir;
    loadLocalPath(dir, typeof payload.file === 'string' ? payload.file : null);
  } else if (payload.type === 'analysis:zoom') {
    if (payload.fit === true) renderer.fitToView(true);
    else if (Number.isFinite(payload.factor)) renderer._zoomAt(renderer.width * 0.5, renderer.height * 0.5, payload.factor);
  } else if (payload.type === 'analysis:zoom-at' && Number.isFinite(payload.x) && Number.isFinite(payload.y) && Number.isFinite(payload.factor)) {
    renderer._zoomAt(payload.x, payload.y, payload.factor);
  } else if (payload.type === 'analysis:activate') {
    renderer.resize();
    renderer._invalidate();
  } else if (payload.type === 'analysis:demo') {
    loadDemo();
  }
});

/**
 * ==============================================================================
 * KHỐI KHỞI ĐỘNG BAN ĐẦU (Boot IIFE)
 * Chức năng: Quyết định tải dữ liệu nào ngay khi trang vừa mở dựa vào tham số trên thanh địa chỉ (URL).
 * Đầu vào / Đầu ra: đọc `location.search` (`dir`, `file`, `demo`).
 * Gọi đến đâu: gọi `loadLocalPath`, `loadDemo`, `showToast`.
 * Cách hoạt động:
 * - Bước 1: Nếu có `?dir=...`, tự điền ô đường dẫn và quét ngay thư mục đó (có thể kèm `?file=...`).
 * - Bước 2: Nếu không có `dir` nhưng có `?demo=1`, tải dự án mẫu.
 * - Bước 3: Nếu không có cả hai, hiển thị trạng thái chờ "Chưa mở repo" và nhắc người dùng.
 * ==============================================================================
 */
// Boot
(async () => {
  const params = new URLSearchParams(location.search);
  const initialDir = params.get('dir');
  const initialFile = params.get('file');
  if (initialDir) {
    document.getElementById('pathInput').value = initialDir;
    await loadLocalPath(initialDir, initialFile);
    return;
  }
  if (params.get('demo') === '1') {
    await loadDemo(initialFile);
    return;
  }
  document.getElementById('projectTitle').textContent = 'Chưa mở repo';
  showToast('Chưa mở repository. Hãy mở một repo để phân tích.');
})();
