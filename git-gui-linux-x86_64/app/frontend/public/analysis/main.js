// Frontend application bootstrap: pure UI state coordinator calling backend REST APIs.

import { fetchDemoGraph, scanLocalDirectory, analyzeWorkspace, requestWebExport } from './graph_api_client.js';
import { ConstellationGraph } from './constellation_graph.js';
import { LANG_STYLE } from './node_styles.js';
import { renderExplorerTree, openInlineTreePrompt, syncExplorerSelection } from './render_explorer_ui.js';
import { readBrowserFileList, readDroppedFolderItems, isBinaryPath } from './read_browser_files_service.js';
import { renderNodeInspector } from './render_inspector_ui.js';
import { downloadSingleHtml, saveSeparateWebFiles } from './download_export_service.js';

const sidebar = document.getElementById('sidebar');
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

const state = { graph: null, rawFiles: [], extraFolders: [], expanded: new Set(), toastTimer: null };

function showToast(msg) {
  toastEl.textContent = msg;
  toastEl.classList.add('show');
  clearTimeout(state.toastTimer);
  state.toastTimer = setTimeout(() => toastEl.classList.remove('show'), 2800);
}

const renderer = new ConstellationGraph(document.getElementById('graphCanvas'), document.getElementById('minimapCanvas'), {
  onSelect: (node, opts) => {
    renderInspector(node, opts);
    syncExplorerSelection(folderListEl, node?.id || null);
  },
});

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
        const entry = state.rawFiles.find(f => f.path === filePath);
        if (entry) { entry.content = content; entry.size = content.length; }
        await reanalyzeOnBackend(nodeId, `Đã cập nhật ${filePath} và tính lại liên kết`);
      },
    },
  });
}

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
      onFocusFolder: (id) => {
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

function applyBackendGraph(rawGraph, opts = {}) {
  const hydrated = renderer.setGraph(ensureGraphStats(rawGraph));
  state.graph = hydrated;
  state.rawFiles = rawGraph.normalizedFiles || hydrated.nodes
    .filter(n => n.kind === 'file')
    .map(n => ({ path: n.path, content: n.content, size: n.size, isBinary: n.isBinary }));
  if (opts.extraFolders) state.extraFolders = opts.extraFolders.slice();
  if (!opts.preserveExpanded) {
    state.expanded = new Set([hydrated.rootFolderId]);
    for (const f of hydrated.folders) if (f.depth === 1) state.expanded.add(f.id);
  }
  renderSidebar();
  if (opts.selectNodeId && hydrated.nodeMap.has(opts.selectNodeId)) renderer.selectNodeById(opts.selectNodeId);
  else renderInspector(null);
  if (opts.message) showToast(opts.message);
}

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

const cleanJoin = (dir, name) => [dir, name].filter(Boolean).join('/').replace(/\\/g, '/').replace(/\/+/g, '/').replace(/^\/+/, '');
const parentOf = (p) => (p.includes('/') ? p.slice(0, p.lastIndexOf('/')) : '');

async function mutateCreateFile(dir, name) {
  const full = cleanJoin(dir, name);
  if (!full || state.rawFiles.some(f => f.path.toLowerCase() === full.toLowerCase())) {
    return showToast(full ? `File đã tồn tại: ${full}` : 'Tên file không hợp lệ');
  }
  const ext = full.split('.').pop().toLowerCase();
  const content = ext === 'php' ? '<?php\n\n' : ext === 'html' ? '<!DOCTYPE html>\n<html>\n<body>\n</body>\n</html>\n' : '';
  state.rawFiles.push({ path: full, content, size: content.length, isBinary: isBinaryPath(full) });
  for (let d = parentOf(full); d; d = parentOf(d)) state.expanded.add(`dir:${d}`);
  await reanalyzeOnBackend(`file:${full}`, `Đã tạo file ${full}`);
}

async function mutateCreateFolder(dir, name) {
  const full = cleanJoin(dir, name);
  if (!full) return;
  if (!state.extraFolders.includes(full)) state.extraFolders.push(full);
  for (let d = full; d; d = parentOf(d)) state.expanded.add(`dir:${d}`);
  await reanalyzeOnBackend(`dir:${full}`, `Đã tạo thư mục ${full}/`);
}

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

async function mutateRenameFolder(oldDir, newName) {
  const next = cleanJoin(parentOf(oldDir), newName);
  if (!next || next === oldDir) return;
  const oldP = oldDir + '/', newP = next + '/';
  for (const f of state.rawFiles) if (f.path.startsWith(oldP)) f.path = newP + f.path.slice(oldP.length);
  state.extraFolders = state.extraFolders.map(d => d === oldDir ? next : (d.startsWith(oldP) ? newP + d.slice(oldP.length) : d));
  if (state.expanded.delete(`dir:${oldDir}`)) state.expanded.add(`dir:${next}`);
  await reanalyzeOnBackend(`dir:${next}`, `Đã đổi tên thư mục → ${next}/`);
}

async function mutateDeleteFile(filePath) {
  state.rawFiles = state.rawFiles.filter(f => f.path !== filePath);
  await reanalyzeOnBackend(null, `Đã xóa file ${filePath}`);
}

async function mutateDeleteFolder(dirPath, count) {
  if (count > 0 && !confirm(`Xóa thư mục "${dirPath}" và ${count} file bên trong khỏi sơ đồ?`)) return;
  const p = dirPath + '/';
  state.rawFiles = state.rawFiles.filter(f => !f.path.startsWith(p));
  state.extraFolders = state.extraFolders.filter(d => d !== dirPath && !d.startsWith(p));
  state.expanded.delete(`dir:${dirPath}`);
  await reanalyzeOnBackend(null, `Đã xóa thư mục ${dirPath}/`);
}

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

// Wire toolbar, sidebar, export menu, and drag-and-drop events
document.getElementById('folderPicker').addEventListener('change', async (e) => {
  if (!e.target.files?.length) return;
  showToast('Đang gửi thư mục lên backend phân tích...');
  const payload = await readBrowserFileList(e.target.files);
  e.target.value = '';
  try {
    const graph = await analyzeWorkspace(payload);
    const completeGraph = ensureGraphStats(graph);
    applyBackendGraph(completeGraph, { extraFolders: payload.extraFolders, message: `Đã vẽ ${completeGraph.stats.totalFiles} file · ${completeGraph.stats.totalDependencies} liên kết` });
  } catch (err) { showToast(`Lỗi: ${err.message}`); }
});

document.getElementById('scanForm').addEventListener('submit', (e) => {
  e.preventDefault();
  const dir = document.getElementById('pathInput').value.trim();
  if (dir) loadLocalPath(dir);
});

document.getElementById('searchInput').addEventListener('input', (e) => renderer.setOptions({ searchQuery: e.target.value }));
document.getElementById('btnDemo').addEventListener('click', () => loadDemo());
document.getElementById('btnFit').addEventListener('click', () => renderer.fitToView(true));
document.getElementById('btnHideSidebar').addEventListener('click', () => sidebar.classList.add('collapsed'));
document.getElementById('btnShowSidebar').addEventListener('click', () => sidebar.classList.remove('collapsed'));
document.getElementById('btnCloseInsp').addEventListener('click', () => { renderer.selectedNode = null; renderInspector(null); });
document.getElementById('btnResetFocus').addEventListener('click', () => { renderer.focusFolder(null); syncExplorerSelection(folderListEl, null); });
document.getElementById('btnNewRootFile').addEventListener('click', () => openInlineTreePrompt(folderListEl, 'ten-file...', (n) => mutateCreateFile('', n)));
document.getElementById('btnNewRootFolder').addEventListener('click', () => openInlineTreePrompt(folderListEl, 'ten-thu-muc...', (n) => mutateCreateFolder('', n)));
document.getElementById('btnExpandAll').addEventListener('click', () => { if (!state.graph) return; state.graph.folders.forEach(f => state.expanded.add(f.id)); renderSidebar(); });
document.getElementById('btnCollapseAll').addEventListener('click', () => { if (!state.graph) return; state.expanded = new Set([state.graph.rootFolderId]); renderSidebar(); });

document.getElementById('chkDeps').addEventListener('change', (e) => renderer.setOptions({ showDeps: e.target.checked }));
document.getElementById('chkStructure').addEventListener('change', (e) => renderer.setOptions({ showStructure: e.target.checked }));
document.getElementById('chkRootHull').addEventListener('change', (e) => renderer.setOptions({ showRootHull: e.target.checked }));
document.getElementById('chkAllLabels').addEventListener('change', (e) => renderer.setOptions({ showAllLabels: e.target.checked }));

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

// Listen for commands from parent Git GUI workspace (same-origin only)
window.addEventListener('message', (event) => {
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
  } else if (payload.type === 'analysis:demo') {
    loadDemo();
  }
});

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
