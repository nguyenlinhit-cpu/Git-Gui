/**
 * Làm gì: Điều khiển việc chọn, kéo, phóng to và vẽ lại sơ đồ mã nguồn.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/compute_layout_service.js: xếp các tệp và thư mục thành cụm trên sơ đồ để dễ quan sát.
 * - frontend/public/code-analysis/graph/step_physics_service.js: điều chỉnh vị trí các điểm để các cụm trên sơ đồ ít chồng lên nhau.
 * - frontend/public/code-analysis/graph/render_canvas_service.js: vẽ nền, vùng thư mục, đường nối và nhãn của sơ đồ lên màn hình.
 * - frontend/public/code-analysis/graph/render_minimap_service.js: vẽ bản đồ thu nhỏ để người dùng biết đang xem phần nào của sơ đồ.
 */

// Interactive constellation graph controller: manages camera, pointer events, and animation loop.

import { initializeHierarchicalLayout, computeNestedHulls } from './compute_layout_service.js';
import { stepClusterPhysics } from './step_physics_service.js';
import { renderConstellationCanvas } from './render_canvas_service.js';
import { renderMinimap } from './render_minimap_service.js';

// Ngưỡng số nút tối đa được bật mô phỏng vật lý thời gian thực (quá 500 nút giữ layout tĩnh cho mượt)
const MAX_PHYSICS_NODES = 500;

/**
 * Làm gì: Chọn độ nét đủ rõ cho sơ đồ nhưng giới hạn để tránh tốn quá nhiều bộ nhớ.
 */
const canvasPixelRatio = () => Math.min(3, Math.max(window.devicePixelRatio || 1, 2));

/**
 * Làm gì: Chuẩn bị bảng tra cứu tệp và thư mục cho sơ đồ.
 * Cách làm:
 * 1. Gom các thư mục và các nút theo mã nhận diện riêng.
 * 2. Gắn hai bảng tra cứu vào dữ liệu sơ đồ để tìm nhanh khi tương tác.
 */
function hydrateGraph(rawGraph) {
  const folderMap = new Map(rawGraph.folders.map(f => [f.id, f]));
  const nodeMap = new Map(rawGraph.nodes.map(n => [n.id, n]));
  return { ...rawGraph, folderMap, nodeMap };
}

/**
 * Làm gì: Kiểm tra một điểm (x, y) có nằm bên trong một đa giác khép kín (đường viền thư mục) hay không.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Kiểm tra một điểm (x, y) có nằm bên trong một đa giác khép kín (đường viền thư mục) hay không.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
function pointInPolygon(x, y, poly) {
  let inside = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const xi = poly[i].x, yi = poly[i].y;
    const xj = poly[j].x, yj = poly[j].y;
    // Kiểm tra cạnh nối đỉnh i-j có cắt tia ngang xuất phát từ (x, y) hay không
    const intersects = ((yi > y) !== (yj > y)) && (x < ((xj - xi) * (y - yi)) / ((yj - yi) || 1e-9) + xi);
    if (intersects) inside = !inside;
  }
  return inside;
}

export class ConstellationGraph {
  /**
   * Làm gì: Chuẩn bị bộ điều khiển sơ đồ với Canvas chính, Canvas minimap và các hàm phản hồi.
   * Cách làm:
   * 1. Lấy ngữ cảnh vẽ 2D (ctx, mctx) và chuẩn bị toàn bộ biến trạng thái (camera, tùy chọn lọc, kéo-thả).
   * 2. Gắn sự kiện chuột/bàn phím/cửa sổ, căn kích thước Canvas ban đầu và lên lịch vẽ khung đầu tiên.
   */
  constructor(canvas, minimapCanvas, callbacks = {}) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.minimap = minimapCanvas;
    this.mctx = minimapCanvas.getContext('2d');
    this.callbacks = callbacks;

    this.graph = null;
    this.radii = new Map();
    this.hulls = new Map();
    this.adjOut = new Map();
    this.adjIn = new Map();
    this.camera = { x: 0, y: 0, zoom: 0.9 };
    this.targetCamera = null;

    this.options = {
      showDeps: true,
      showStructure: true,
      showAllLabels: false,
      showRootHull: true,
      enabledLangs: new Set(['php', 'js', 'html', 'css', 'sql', 'db', 'api', 'other']),
      searchQuery: '',
      focusedFolderId: null,
      collapsedFolders: new Set(),
    };

    this.hoveredNode = null;
    this.selectedNode = null;
    this.focusedEdge = null;
    this.draggingNode = null;
    this.isPanning = false;
    this.isMinimapDragging = false;
    this.dragStart = { x: 0, y: 0 };
    this.downPos = { x: 0, y: 0 };
    this.panStart = { x: 0, y: 0 };
    this.pointerMoved = false;
    this.alpha = 0;
    this.dpr = canvasPixelRatio();
    this.dirty = true;
    this.framePending = false;

    this._bindEvents();
    this.resize();
    this._scheduleFrame();
  }

  /**
   * Làm gì: Thay sơ đồ đang xem bằng dữ liệu mới.
   * Cách làm:
   * 1. Chuẩn bị bảng tra cứu và xóa lựa chọn của sơ đồ trước.
   * 2. Lập các quan hệ gọi đi, gọi đến rồi tính bố trí và áp dụng bộ lọc.
   * Dùng đến:
   * - frontend/public/code-analysis/graph/compute_layout_service.js: xếp các tệp và thư mục thành cụm trên sơ đồ để dễ quan sát.
   * - frontend/public/code-analysis/graph/step_physics_service.js: điều chỉnh vị trí các điểm để các cụm trên sơ đồ ít chồng lên nhau.
   */
  setGraph(rawGraph) {
    this.graph = hydrateGraph(rawGraph);
    // Sắp thư mục theo độ sâu giảm dần để khi kiểm tra click vùng viền sẽ ưu tiên thư mục con bên trong trước
    this.hullHitFolders = this.graph.folders.filter(folder => folder.depth > 0).sort((a, b) => b.depth - a.depth);
    this.pendingHover = null;
    this.hullsDirty = false;
    this.selectedNode = null;
    this.hoveredNode = null;
    this.focusedEdge = null;
    this.options.focusedFolderId = null;

    // Lập bản đồ quan hệ gọi đi (adjOut) và được gọi (adjIn) để làm nổi liên kết tức thì khi rê/chọn nút
    this.adjOut = new Map();
    this.adjIn = new Map();
    for (const n of this.graph.nodes) {
      this.adjOut.set(n.id, new Set());
      this.adjIn.set(n.id, new Set());
    }
    for (const e of this.graph.edges) {
      if (e.kind === 'dependency') {
        this.adjOut.get(e.source)?.add(e.target);
        this.adjIn.get(e.target)?.add(e.source);
      }
    }

    this.radii = initializeHierarchicalLayout(this.graph);
    this._applyFilters(false);

    // shortcut: larger graphs keep the radial layout, raise the limit when collision physics is spatially indexed.
    if (this.graph.nodes.length <= MAX_PHYSICS_NODES) {
      this.alpha = 1.0;
      for (let i = 0; i < 140; i++) {
        stepClusterPhysics(this.graph, this.radii, this.alpha);
        this.alpha *= 0.972;
      }
    }
    this.hulls = computeNestedHulls(this.graph);
    this.fitToView(false);
    // Để lại một chút năng lượng vật lý nhỏ (0.25) tạo cảm giác ổn định mềm mại lúc mới hiện
    this.alpha = this.graph.nodes.length <= MAX_PHYSICS_NODES ? 0.25 : 0;
    this._invalidate();
    return this.graph;
  }

  /**
   * Làm gì: Cập nhật những nút được hiện và những nút khớp tìm kiếm.
   * Cách làm:
   * 1. Xét thư mục đang đóng và các loại tệp người dùng cho phép hiện.
   * 2. Đánh dấu kết quả tìm kiếm, cập nhật đường bao nếu cần và yêu cầu vẽ lại.
   * Dùng đến:
   * - frontend/public/code-analysis/graph/compute_layout_service.js: xếp các tệp và thư mục thành cụm trên sơ đồ để dễ quan sát.
   */
  _applyFilters(updateHulls = true) {
    if (!this.graph) return;
    const q = this.options.searchQuery.trim().toLowerCase();
    for (const n of this.graph.nodes) {
      let folderId = n.kind === 'folder' ? this.graph.folderMap.get(n.id)?.parentId : n.folderId;
      let hiddenByCollapse = false;
      // Lần ngược lên tận thư mục gốc: chỉ cần 1 thư mục tổ tiên đang đóng thì mọi con cháu đều ẩn
      while (folderId) {
        if (this.options.collapsedFolders.has(folderId)) { hiddenByCollapse = true; break; }
        folderId = this.graph.folderMap.get(folderId)?.parentId;
      }
      if (n.kind === 'file' || n.kind === 'api' || n.kind === 'db') {
        n._hidden = hiddenByCollapse || !this.options.enabledLangs.has(n.lang);
        n._matched = q ? (n.name.toLowerCase().includes(q) || n.path.toLowerCase().includes(q)) : false;
      } else {
        n._hidden = hiddenByCollapse;
        n._matched = q ? n.name.toLowerCase().includes(q) : false;
      }
    }
    if (updateHulls) { this.hulls = computeNestedHulls(this.graph); this.hullsDirty = false; }
    this._invalidate();
  }

  /**
   * Làm gì: Gộp một phần tùy chọn hiển thị mới (như từ khóa tìm kiếm, bật/tắt đường nối...) vào this.options.
   */
  setOptions(partial) {
    Object.assign(this.options, partial);
    this._applyFilters('enabledLangs' in partial || 'collapsedFolders' in partial);
  }

  /**
   * Làm gì: Đánh dấu một thư mục là đang thu gọn (ẩn toàn bộ bên trong) hoặc mở rộng lại.
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Đánh dấu một thư mục là đang thu gọn (ẩn toàn bộ bên trong) hoặc mở rộng lại.
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  setFolderCollapsed(folderId, collapsed) {
    if (collapsed) this.options.collapsedFolders.add(folderId);
    else this.options.collapsedFolders.delete(folderId);
    this._applyFilters();
  }

  /**
   * Làm gì: Làm nổi bật riêng một đường liên kết cụ thể (thường dùng khi rê chuột vào danh sách liên kết trong Inspector).
   */
  setFocusedEdge(sourceId, targetId) {
    this.focusedEdge = (sourceId && targetId) ? { source: sourceId, target: targetId } : null;
    this._invalidate();
  }

  /**
   * Làm gì: Bật hoặc tắt hiển thị tất cả các nút thuộc một ngôn ngữ lập trình nhất định.
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Bật hoặc tắt hiển thị tất cả các nút thuộc một ngôn ngữ lập trình nhất định.
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  toggleLanguage(lang) {
    if (this.options.enabledLangs.has(lang)) this.options.enabledLangs.delete(lang);
    else this.options.enabledLangs.add(lang);
    this._applyFilters();
  }

  /**
   * Làm gì: Đưa thư mục được chọn vào giữa vùng nhìn.
   * Cách làm:
   * 1. Tìm đường bao thư mục; nếu chưa có thì dùng vị trí nút thư mục.
   * 2. Dịch và phóng vùng nhìn để bao trọn thư mục; chọn gốc thì nhìn toàn sơ đồ.
   */
  focusFolder(folderId) {
    if (!this.graph) return;
    this.options.focusedFolderId = folderId;
    if (!folderId) { this.fitToView(true); return; }
    const hull = this.hulls.get(folderId);
    if (!hull || hull.length === 0) {
      const hub = this.graph.nodeMap.get(folderId);
      if (hub) this._animateCameraToBounds(hub.x - 120, hub.y - 120, hub.x + 120, hub.y + 120, true);
      return;
    }
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    for (const p of hull) {
      if (p.x < minX) minX = p.x; if (p.y < minY) minY = p.y;
      if (p.x > maxX) maxX = p.x; if (p.y > maxY) maxY = p.y;
    }
    this._animateCameraToBounds(minX, minY, maxX, maxY, true);
  }

  /**
   * Làm gì: Chọn một nút và đưa nút đó vào vùng nhìn.
   * Cách làm:
   * 1. Tìm nút theo mã nhận diện và cập nhật lựa chọn.
   * 2. Báo cho bảng chi tiết rồi dịch vùng nhìn và vẽ lại.
   */
  selectNodeById(nodeId, opts = {}) {
    if (!this.graph) return;
    const node = this.graph.nodeMap.get(nodeId);
    if (!node) return;
    this.selectedNode = node;
    this.focusedEdge = null;
    this._notifySelection(opts);
    this._animateCameraToBounds(node.x - 220, node.y - 180, node.x + 220, node.y + 180, true);
    this._invalidate();
  }

  /**
   * Làm gì: Báo phần đang được chọn sau khi thao tác chuột hiện tại đã kết thúc.
   * Cách làm:
   * 1. Ghi nhớ điểm, sơ đồ và lượt chọn hiện tại.
   * 2. Hẹn dựng bảng chi tiết ở khung hình sau để không giữ thao tác chuột.
   * 3. Chỉ dùng kết quả nếu người dùng chưa chọn điểm khác hoặc đổi sơ đồ.
   */
  _notifySelection(opts) {
    const node = this.selectedNode;
    const graph = this.graph;
    const request = this.selectionRequest = (this.selectionRequest || 0) + 1;
    // Build the Inspector after the native pointer event and its capture have finished.
    requestAnimationFrame(() => {
      if (request === this.selectionRequest && graph === this.graph && node === this.selectedNode) {
        this.callbacks.onSelect?.(node, opts);
      }
    });
  }

  /**
   * Làm gì: Thu phóng để nhìn trọn sơ đồ.
   * Cách làm:
   * 1. Tìm giới hạn ngoài của các đường bao; nếu chưa có thì dùng vị trí các nút.
   * 2. Thêm khoảng trống quanh giới hạn rồi cập nhật vùng nhìn.
   */
  fitToView(animate = true) {
    if (!this.graph || this.graph.nodes.length === 0) return;
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    for (const hull of this.hulls.values()) {
      for (const p of hull) {
        if (p.x < minX) minX = p.x; if (p.y < minY) minY = p.y;
        if (p.x > maxX) maxX = p.x; if (p.y > maxY) maxY = p.y;
      }
    }
    if (!Number.isFinite(minX)) {
      for (const n of this.graph.nodes) {
        if (n.x < minX) minX = n.x; if (n.y < minY) minY = n.y;
        if (n.x > maxX) maxX = n.x; if (n.y > maxY) maxY = n.y;
      }
    }
    this._animateCameraToBounds(minX - 60, minY - 60, maxX + 60, maxY + 60, animate);
  }

  /**
   * Làm gì: Phóng to hoặc thu nhỏ sơ đồ lấy đúng vị trí con trỏ (sx, sy) làm tâm neo (để điểm dưới con trỏ chuột đứng yên khi lăn bánh xe).
   * Cách làm:
   * 1. Hủy hiệu ứng trượt camera tự động nếu đang chạy và giới hạn mức zoom trong [0.14, 3.5].
   * 2. Dịch camera.x/y theo tỉ lệ thay đổi zoom sao cho điểm (sx, sy) giữ nguyên vị trí thế giới.
   * 3. Yêu cầu vẽ lại Canvas.
   */
  _zoomAt(sx, sy, factor) {
    this.targetCamera = null;
    const nextZoom = Math.min(3.5, Math.max(0.14, this.camera.zoom * factor));
    const ratio = nextZoom / this.camera.zoom;
    // Giữ điểm thế giới ngay dưới con trỏ chuột (sx, sy) không bị trôi lệch khi đổi độ phóng đại
    this.camera.x = sx - (sx - this.camera.x) * ratio;
    this.camera.y = sy - (sy - this.camera.y) * ratio;
    this.camera.zoom = nextZoom;
    this._invalidate();
  }

  /**
   * Làm gì: Chụp hình ảnh khung sơ đồ hiện tại trên Canvas và tải xuống thành tệp ảnh.png.
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Chụp hình ảnh khung sơ đồ hiện tại trên Canvas và tải xuống thành tệp ảnh.png.
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  exportPNG() {
    const a = document.createElement('a');
    a.href = this.canvas.toDataURL('image/png');
    a.download = `${this.graph?.projectName || 'codebase'}-constellation.png`;
    a.click();
  }

  /**
   * Làm gì: Đồng bộ độ phân giải thật (pixel) của Canvas chính và Minimap theo kích thước khung hiển thị hiện tại.
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Đồng bộ độ phân giải thật (pixel) của Canvas chính và Minimap theo kích thước khung hiển thị hiện tại.
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  resize() {
    this.dpr = canvasPixelRatio();
    this.width = this.canvas.clientWidth || window.innerWidth;
    this.height = this.canvas.clientHeight || window.innerHeight;
    this.canvas.width = Math.round(this.width * this.dpr);
    this.canvas.height = Math.round(this.height * this.dpr);
    this.mWidth = this.minimap.clientWidth || 180;
    this.mHeight = this.minimap.clientHeight || 124;
    this.minimap.width = Math.round(this.mWidth * this.dpr);
    this.minimap.height = Math.round(this.mHeight * this.dpr);
    this._invalidate();
  }

  /**
   * Làm gì: Đặt vùng nhìn vừa với khu vực cần xem.
   * Cách làm:
   * 1. Tính mức phóng và tâm nhìn, chừa chỗ cho các bảng bên cạnh.
   * 2. Chuyển dần đến vị trí mới nếu phù hợp; nếu không thì áp dụng ngay.
   */
  _animateCameraToBounds(minX, minY, maxX, maxY, animate) {
    const bw = Math.max(120, maxX - minX);
    const bh = Math.max(120, maxY - minY);
    const padX = this.width > 720 ? 150 : 50;
    const zoom = Math.min(2.2, (this.width - padX * 2) / bw, (this.height - 180) / bh);
    // Dịch tâm nhìn tránh bị che bởi Sidebar trái hoặc ngăn Inspector phải khi mở xem file
    const hasFileDrawer = this.selectedNode && this.selectedNode.kind === 'file';
    const bias = this.width > 1050 ? (hasFileDrawer ? -110 : 75) : 0;
    const target = {
      zoom,
      x: this.width * 0.5 + bias - ((minX + maxX) * 0.5) * zoom,
      y: this.height * 0.5 - ((minY + maxY) * 0.5) * zoom,
    };
    if (animate && (!this.graph || this.graph.nodes.length <= MAX_PHYSICS_NODES)) {
      this.targetCamera = target;
      this._scheduleFrame();
    } else { this.camera = target; this.targetCamera = null; this._invalidate(); }
  }

  /**
   * Làm gì: Kiểm tra nhanh xem kích thước thẻ Canvas hoặc tỉ lệ màn hình (DPR) có thay đổi ngầm hay không (ví dụ khi vừa chuyển tab hoặc đổi màn hình ngoài).
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Kiểm tra nhanh xem kích thước thẻ Canvas hoặc tỉ lệ màn hình (DPR) có thay đổi ngầm hay không (ví dụ khi vừa chuyển tab hoặc đổi màn hình ngoài).
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  _syncCanvasSize() {
    const cw = this.canvas.clientWidth || window.innerWidth;
    const ch = this.canvas.clientHeight || window.innerHeight;
    const dpr = canvasPixelRatio();
    if (cw > 0 && ch > 0 && (cw !== this.width || ch !== this.height || dpr !== this.dpr)) {
      this.resize();
    }
  }

  /**
   * Làm gì: Xác định xem con trỏ chuột tại vị trí màn hình (sx, sy) có đang chạm vào nút nào không.
   * Cách làm:
   * 1. Duyệt mọi nút đang hiện, đổi tọa độ thế giới của nút sang tọa độ màn hình.
   * 2. Dùng vùng bấm rộng 22px cho nút thư mục và 16px cho nút tệp/API/DB.
   * 3. Chọn nút có tỉ lệ khoảng cách bình phương nhỏ nhất (gần tâm con trỏ nhất).
   */
  _hitTest(sx, sy) {
    if (!this.graph) return null;
    this._syncCanvasSize();
    let best = null;
    let bestScore = Infinity;
    for (const n of this.graph.nodes) {
      if (n._hidden) continue;
      if (n.kind === 'folder' && n.depth === 0 && !this.options.showRootHull) continue;
      const nsx = n.x * this.camera.zoom + this.camera.x;
      const nsy = n.y * this.camera.zoom + this.camera.y;
      const hitPx = n.kind === 'folder' ? 22 : 16;
      const dx = sx - nsx;
      const dy = sy - nsy;
      const d2 = dx * dx + dy * dy;
      if (d2 <= hitPx * hitPx) {
        const score = d2 / (hitPx * hitPx);
        if (score < bestScore) { bestScore = score; best = n; }
      }
    }
    return best;
  }

  /**
   * Làm gì: Tìm thư mục có đường bao chứa vị trí chuột.
   * Cách làm:
   * 1. Đổi vị trí chuột sang tọa độ trên sơ đồ.
   * 2. Xét thư mục con trước và lấy đường bao đầu tiên chứa điểm đó.
   */
  _hitTestFolderHull(sx, sy) {
    if (!this.graph) return null;
    const wx = (sx - this.camera.x) / this.camera.zoom;
    const wy = (sy - this.camera.y) / this.camera.zoom;
    // Prefer deepest (innermost) non-root folder whose convex hull contains the point.
    for (const folder of this.hullHitFolders) {
      if (this.graph.nodeMap.get(folder.id)?._hidden) continue;
      const hull = this.hulls.get(folder.id);
      if (!hull || hull.length < 3) continue;
      if (pointInPolygon(wx, wy, hull)) {
        return this.graph.nodeMap.get(folder.id) || null;
      }
    }
    return null;
  }

  /**
   * Làm gì: Di chuyển đồng loạt tất cả tệp và thư mục con bên trong một thư mục theo cùng độ lệch (dx, dy) khi người dùng nắm kéo nút thư mục cha.
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Di chuyển đồng loạt tất cả tệp và thư mục con bên trong một thư mục theo cùng độ lệch (dx, dy) khi người dùng nắm kéo nút thư mục cha.
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  _moveSubtree(folderId, dx, dy) {
    const folder = this.graph.folderMap.get(folderId);
    if (!folder) return;
    for (const fid of folder.directFileIds) {
      const n = this.graph.nodeMap.get(fid);
      if (n) { n.x += dx; n.y += dy; }
    }
    for (const cid of folder.childFolderIds) {
      const ch = this.graph.nodeMap.get(cid);
      if (ch) { ch.x += dx; ch.y += dy; }
      this._moveSubtree(cid, dx, dy);
    }
  }

  /**
   * Làm gì: Xác định các nút và liên kết cần làm nổi bật.
   * Cách làm:
   * 1. Lấy nút đang chọn hoặc đang được chuột trỏ vào.
   * 2. Gom các quan hệ gọi đi, gọi đến và liên kết đang được chọn.
   */
  _getHighlightState() {
    const active = this.hoveredNode || this.selectedNode;
    if (!active) return null;
    const litNodes = new Set([active.id]);
    const litEdges = new Set();

    if (active.kind === 'folder') {
      /**
       * Làm gì: Đánh dấu thư mục đang chọn cùng toàn bộ phần bên trong để làm nổi bật.
       * Cách làm:
       * 1. Thêm thư mục và các tệp trực tiếp vào nhóm được nhấn mạnh.
       * 2. Đi tiếp xuống các thư mục con để không bỏ sót phần bên trong.
       */
      const addSub = (fid) => {
        litNodes.add(fid);
        const f = this.graph.folderMap.get(fid);
        if (!f) return;
        for (const id of f.directFileIds) litNodes.add(id);
        for (const cid of f.childFolderIds) addSub(cid);
      };
      addSub(active.id);
      this.graph.edges.forEach((e, i) => { if (litNodes.has(e.source) && litNodes.has(e.target)) litEdges.add(i); });
    } else {
      for (const t of this.adjOut.get(active.id) || []) litNodes.add(t);
      for (const s of this.adjIn.get(active.id) || []) litNodes.add(s);
      let curr = active.folderId;
      while (curr) { litNodes.add(curr); curr = this.graph.folderMap.get(curr)?.parentId; }
      this.graph.edges.forEach((e, i) => {
        if ((e.kind === 'dependency' && (e.source === active.id || e.target === active.id)) || (e.kind !== 'dependency' && e.target === active.id)) {
          litEdges.add(i);
        }
      });
    }
    return { active, litNodes, litEdges };
  }

  /**
   * Làm gì: Vẽ ngay sơ đồ và bản đồ nhỏ từ trạng thái hiện tại.
   * Cách làm:
   * 1. Bảo đảm kích thước vùng vẽ và đường bao đã được cập nhật.
   * 2. Tính phần cần nổi bật rồi gọi bộ vẽ chính và bản đồ nhỏ.
   * Dùng đến:
   * - frontend/public/code-analysis/graph/compute_layout_service.js: xếp các tệp và thư mục thành cụm trên sơ đồ để dễ quan sát.
   * - frontend/public/code-analysis/graph/render_canvas_service.js: vẽ nền, vùng thư mục, đường nối và nhãn của sơ đồ lên màn hình.
   * - frontend/public/code-analysis/graph/render_minimap_service.js: vẽ bản đồ thu nhỏ để người dùng biết đang xem phần nào của sơ đồ.
   */
  _paintNow() {
    this._syncCanvasSize();
    if (this.hullsDirty) {
      this.hulls = computeNestedHulls(this.graph);
      this.hullsDirty = false;
    }
    renderConstellationCanvas({
      ctx: this.ctx, width: this.width, height: this.height, dpr: this.dpr,
      graph: this.graph, hulls: this.hulls, camera: this.camera,
      options: this.options, hl: this._getHighlightState(), focusedEdge: this.focusedEdge,
    });
    this._minimapBounds = renderMinimap({
      ctx: this.mctx, width: this.mWidth, height: this.mHeight, dpr: this.dpr,
      graph: this.graph, hulls: this.hulls, camera: this.camera,
      mainWidth: this.width, mainHeight: this.height,
    });
  }

  /**
   * Làm gì: Hẹn một lần cập nhật hình để tránh vẽ lặp trong cùng thời điểm.
   * Cách làm:
   * 1. Nếu chưa có lần vẽ đang chờ thì hẹn trình duyệt cập nhật.
   * 2. Trong lần cập nhật đó, chạy bước chuyển động và vẽ lại.
   */
  _scheduleFrame() {
    if (this.framePending) return;
    this.framePending = true;
    requestAnimationFrame(() => this._loop());
  }

  /**
   * Làm gì: Đánh dấu hình ảnh hiện tại đã cũ ("bẩn") và yêu cầu vẽ lại ở khung hình kế tiếp.
   */
  _invalidate() {
    this.dirty = true;
    this._scheduleFrame();
  }

  /**
   * Làm gì: Cập nhật chuyển động và hình ảnh của sơ đồ.
   * Cách làm:
   * 1. Xử lý vị trí chuột đang chờ, chuyển vùng nhìn và chuyển động của các nút.
   * 2. Vẽ trạng thái mới và chỉ hẹn tiếp khi còn chuyển động.
   * Dùng đến:
   * - frontend/public/code-analysis/graph/step_physics_service.js: điều chỉnh vị trí các điểm để các cụm trên sơ đồ ít chồng lên nhau.
   */
  _loop() {
    this.framePending = false;
    let moving = false;
    if (this.pendingHover) {
      const { x, y } = this.pendingHover;
      this.pendingHover = null;
      const hovered = this._hitTest(x, y);
      if (hovered !== this.hoveredNode) { this.hoveredNode = hovered; this.dirty = true; }
      this.canvas.style.cursor = (hovered || this._hitTestFolderHull(x, y)) ? 'pointer' : 'grab';
    }
    if (this.targetCamera) {
      // Trượt êm (easing) 14% quãng đường còn lại mỗi khung hình
      this.camera.x += (this.targetCamera.x - this.camera.x) * 0.14;
      this.camera.y += (this.targetCamera.y - this.camera.y) * 0.14;
      this.camera.zoom += (this.targetCamera.zoom - this.camera.zoom) * 0.14;
      moving = true;
      if (Math.abs(this.camera.x - this.targetCamera.x) < 0.4 && Math.abs(this.camera.y - this.targetCamera.y) < 0.4) {
        this.camera = { ...this.targetCamera };
        this.targetCamera = null;
      }
    }
    if (this.graph && this.alpha >= 0.003) {
      stepClusterPhysics(this.graph, this.radii, this.alpha);
      this.alpha *= 0.972;
      this.hullsDirty = true;
      moving = true;
    }
    if (this.dirty || moving) this._paintNow();
    this.dirty = false;
    if (this.targetCamera || this.alpha >= 0.003) this._scheduleFrame();
  }

  /**
   * Làm gì: Gắn toàn bộ sự kiện tương tác người dùng cho Canvas chính, cửa sổ, bàn phím và Minimap.
   * Cách làm:
   * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
   * 2. Gắn toàn bộ sự kiện tương tác người dùng cho Canvas chính, cửa sổ, bàn phím và Minimap.
   * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
   */
  _bindEvents() {
    window.addEventListener('resize', () => this.resize());
    if (typeof ResizeObserver === 'function') {
      new ResizeObserver(() => this.resize()).observe(this.canvas);
    }
    /**
     * Làm gì: Kết thúc kéo hoặc di chuyển bản đồ và trả lại quyền điều khiển con trỏ.
     * Cách làm:
     * 1. Bỏ đánh dấu điểm đang kéo và tắt trạng thái di chuyển.
     * 2. Thả quyền giữ con trỏ rồi yêu cầu vẽ lại sơ đồ.
     */
    const cancelDrag = (e) => {
      if (this.draggingNode) { this.draggingNode._pinned = false; this.draggingNode = null; }
      this.isPanning = false;
      if (this.canvas.hasPointerCapture(e.pointerId)) this.canvas.releasePointerCapture(e.pointerId);
      this._invalidate();
    };
    this.canvas.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      try { this.canvas.setPointerCapture(e.pointerId); } catch {}
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      this.targetCamera = null;
      this.pendingHover = null;
      this.pointerMoved = false;
      this.downPos = { x: sx, y: sy };
      this.dragStart = { x: sx, y: sy };
      const hit = this._hitTest(sx, sy);
      if (hit) { this.draggingNode = hit; hit._pinned = true; }
      else { this.isPanning = true; this.panStart = { x: this.camera.x, y: this.camera.y }; }
    });
    this.canvas.addEventListener('pointermove', (e) => {
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      if (this.draggingNode) {
        // Ngưỡng chống rung tay 6px: di chuyển ít hơn 6px vẫn xem như thao tác click
        if (!this.pointerMoved && Math.hypot(sx - this.downPos.x, sy - this.downPos.y) <= 6) return;
        this.pointerMoved = true;
        const dx = (sx - this.dragStart.x) / this.camera.zoom;
        const dy = (sy - this.dragStart.y) / this.camera.zoom;
        this.dragStart = { x: sx, y: sy };
        this.draggingNode.x += dx; this.draggingNode.y += dy;
        this.draggingNode.vx = 0; this.draggingNode.vy = 0;
        if (this.draggingNode.kind === 'folder') this._moveSubtree(this.draggingNode.id, dx, dy);
        this.hullsDirty = true;
        this.alpha = this.graph.nodes.length <= MAX_PHYSICS_NODES ? Math.max(this.alpha, 0.08) : 0;
        this._invalidate();
        return;
      }
      if (this.isPanning) {
        const dx = sx - this.downPos.x, dy = sy - this.downPos.y;
        if (!this.pointerMoved && Math.hypot(dx, dy) <= 6) return;
        this.pointerMoved = true;
        this.camera.x = this.panStart.x + dx; this.camera.y = this.panStart.y + dy;
        this._invalidate();
        return;
      }
      this.pendingHover = { x: sx, y: sy };
      this._scheduleFrame();
    });
    this.canvas.addEventListener('pointerup', (e) => {
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      const dragged = this.draggingNode;
      const wasPanning = this.isPanning;
      cancelDrag(e);
      if (!this.pointerMoved && (dragged || wasPanning)) {
        const clicked = dragged || this._hitTestFolderHull(sx, sy);
        this.selectedNode = clicked && this.selectedNode !== clicked ? clicked : null;
        this._notifySelection();
      }
      this._invalidate();
    });
    this.canvas.addEventListener('pointercancel', cancelDrag);
    this.canvas.addEventListener('lostpointercapture', cancelDrag);
    this.canvas.addEventListener('dblclick', (e) => {
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      const hit = this._hitTest(sx, sy) || this._hitTestFolderHull(sx, sy);
      if (hit?.kind === 'folder') this.focusFolder(hit.id);
      else if (!hit) this.fitToView(true);
    });
    this.canvas.addEventListener('wheel', (e) => {
      e.preventDefault(); this.targetCamera = null;
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      this._zoomAt(sx, sy, Math.exp(-e.deltaY * 0.0014));
    }, { passive: false });
    // Chặn hành vi zoom trang mặc định của trình duyệt khi dùng cử chỉ chụm 2 ngón trên trackpad
    window.addEventListener('gesturestart', (e) => {
      e.preventDefault();
      this.gestureScale = e.scale || 1;
    }, { passive: false, capture: true });
    window.addEventListener('gesturechange', (e) => {
      e.preventDefault();
      const scale = e.scale || 1;
      const rect = this.canvas.getBoundingClientRect();
      const x = Number.isFinite(e.clientX) && e.clientX !== 0 ? e.clientX : rect.left + rect.width / 2;
      const y = Number.isFinite(e.clientY) && e.clientY !== 0 ? e.clientY : rect.top + rect.height / 2;
      this._zoomAt(x - rect.left, y - rect.top, scale / (this.gestureScale || scale));
      this.gestureScale = scale;
    }, { passive: false, capture: true });
    window.addEventListener('gestureend', () => { this.gestureScale = 1; }, true);

    // Chặn Ctrl/Cmd + cuộn chuột trên vùng UI xung quanh để phóng to/thu nhỏ sơ đồ thay vì zoom toàn trang
    window.addEventListener('wheel', (e) => {
      if ((!e.ctrlKey && !e.metaKey) || this.canvas.contains(e.target)) return;
      e.preventDefault();
      const r = this.canvas.getBoundingClientRect();
      this._zoomAt(e.clientX - r.left, e.clientY - r.top, Math.exp(-e.deltaY * 0.0014));
    }, { passive: false, capture: true });
    // Phím tắt phóng to/thu nhỏ/căn vừa màn hình: Ctrl/Cmd + 0, +, -
    window.addEventListener('keydown', (e) => {
      if (!e.ctrlKey && !e.metaKey) return;
      const key = e.key.toLowerCase();
      if (key === '0' || e.code === 'Numpad0') {
        e.preventDefault();
        this.fitToView(true);
      } else if (key === '+' || key === '=' || e.code === 'NumpadAdd') {
        e.preventDefault();
        this._zoomAt(this.width * 0.5, this.height * 0.5, 1.2);
      } else if (key === '-' || key === '_' || e.code === 'NumpadSubtract') {
        e.preventDefault();
        this._zoomAt(this.width * 0.5, this.height * 0.5, 1 / 1.2);
      }
    }, { capture: true });

    /**
     * Làm gì: Đưa vùng xem chính đến nơi người dùng chọn trên bản đồ nhỏ.
     * Cách làm:
     * 1. Đổi vị trí con trỏ trên bản đồ nhỏ thành vị trí trong sơ đồ.
     * 2. Dừng chuyển động đang hẹn và căn vùng xem chính về điểm đó.
     * 3. Yêu cầu vẽ lại để hai bản đồ cùng khớp vị trí.
     */
    const panMini = (e) => {
      const b = this._minimapBounds;
      if (!b) return;
      const r = this.minimap.getBoundingClientRect();
      const wx = b.minX + (e.clientX - r.left - b.padX) / b.scale;
      const wy = b.minY + (e.clientY - r.top - b.padY) / b.scale;
      this.targetCamera = null;
      this.camera.x = this.width * 0.5 - wx * this.camera.zoom;
      this.camera.y = this.height * 0.5 - wy * this.camera.zoom;
      this._invalidate();
    };
    this.minimap.addEventListener('pointerdown', (e) => { this.isMinimapDragging = true; this.minimap.setPointerCapture(e.pointerId); panMini(e); });
    this.minimap.addEventListener('pointermove', (e) => { if (this.isMinimapDragging) panMini(e); });
    this.minimap.addEventListener('pointerup', () => { this.isMinimapDragging = false; });
  }
}
