/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Bộ điều khiển tương tác trung tâm của sơ đồ Chòm sao Mã nguồn (`ConstellationGraph`).
 * - Giống như "bộ não điều khiển bản đồ Google Maps": quản lý ống kính camera (di chuyển,
 *   phóng to/thu nhỏ, căn giữa mượt mà), lắng nghe thao tác chuột/bàn phím/minimap, chạy
 *   vật lý chống chồng lấn giữa các nút và điều phối khung hình vẽ lại khi cần.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được khởi tạo và điều khiển bởi `./main.js`.
 * - Gọi tới 4 dịch vụ chuyên trách:
 *   + `./compute_layout_service.js`: `initializeHierarchicalLayout` (xếp tọa độ ban đầu)
 *     và `computeNestedHulls` (tính đường viền bao bọc từng cụm thư mục).
 *   + `./step_physics_service.js`: `stepClusterPhysics` (mô phỏng lực đẩy/kéo để các nút dàn đều).
 *   + `./render_canvas_service.js`: `renderConstellationCanvas` (vẽ sơ đồ lên Canvas chính).
 *   + `./render_minimap_service.js`: `renderMinimap` (vẽ bản đồ thu nhỏ ở góc phải dưới).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Nhận đồ thị thô qua `setGraph()`, lập bản đồ tra cứu nhanh (`nodeMap`, `folderMap`,
 *    danh sách gọi đi/được gọi), xếp vị trí ban đầu và chạy mô phỏng vật lý ổn định bố cục.
 * 2. Vòng lặp khung hình (`_loop`) chỉ chạy khi có chuyển động (camera đang trượt, vật lý đang
 *    giảm dần, hoặc có yêu cầu vẽ lại `dirty`) để tiết kiệm CPU/pin.
 * 3. Khi người dùng kéo, cuộn, click, double-click hoặc bấm phím tắt, controller cập nhật
 *    camera / nút được chọn / nút đang kéo rồi gọi vẽ lại cả Canvas chính lẫn Minimap.
 * ==============================================================================
 */
// Interactive constellation graph controller: manages camera, pointer events, and animation loop.

import { initializeHierarchicalLayout, computeNestedHulls } from './compute_layout_service.js';
import { stepClusterPhysics } from './step_physics_service.js';
import { renderConstellationCanvas } from './render_canvas_service.js';
import { renderMinimap } from './render_minimap_service.js';

// Ngưỡng số nút tối đa được bật mô phỏng vật lý thời gian thực (quá 500 nút giữ layout tĩnh cho mượt)
const MAX_PHYSICS_NODES = 500;

/**
 * Chức năng: Tính tỉ lệ mật độ điểm ảnh (DPR) để nét vẽ trên Canvas sắc nét trên màn hình Retina/HiDPI.
 * Đầu vào / Đầu ra: không có tham số -> trả về số thực trong khoảng `[2, 3]`.
 * Gọi đến đâu: đọc `window.devicePixelRatio`.
 * Cách hoạt động: lấy giá trị tối thiểu là 2 (để nét chữ mịn ngay cả trên màn thường) và trần là 3 (tránh tốn RAM GPU).
 */
const canvasPixelRatio = () => Math.min(3, Math.max(window.devicePixelRatio || 1, 2));

/**
 * Chức năng: Gắn thêm 2 bảng tra cứu siêu nhanh (`folderMap` và `nodeMap`) vào đối tượng đồ thị thô.
 * Đầu vào / Đầu ra: nhận `rawGraph` (có mảng `folders` và `nodes`) -> trả về bản sao đồ thị kèm `Map`.
 * Gọi đến đâu: dùng `Map` chuẩn của JavaScript.
 * Cách hoạt động: chuyển mảng `folders` và `nodes` sang dạng `Map<id, object>` để tìm kiếm tức thì (O(1)) thay vì duyệt mảng.
 */
function hydrateGraph(rawGraph) {
  const folderMap = new Map(rawGraph.folders.map(f => [f.id, f]));
  const nodeMap = new Map(rawGraph.nodes.map(n => [n.id, n]));
  return { ...rawGraph, folderMap, nodeMap };
}

/**
 * Chức năng: Kiểm tra một điểm `(x, y)` có nằm bên trong một đa giác khép kín (đường viền thư mục) hay không.
 * Đầu vào / Đầu ra:
 * - Nhận: tọa độ thế giới `x`, `y` và mảng đỉnh `poly` (`[{x, y}, ...]`).
 * - Trả về: `true` nếu điểm nằm trong đa giác, `false` nếu nằm ngoài.
 * Gọi đến đâu: chỉ dùng phép toán hình học cơ bản (thuật toán Ray-Casting).
 * Cách hoạt động:
 * - Bắn một tia ngang sang phải từ điểm `(x, y)` và đếm số cạnh đa giác bị tia đó cắt qua.
 * - Mỗi lần cắt sẽ đảo trạng thái `inside`: cắt lẻ lần là nằm trong, chẵn lần là nằm ngoài.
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
   * Chức năng: Khởi tạo bộ điều khiển sơ đồ với Canvas chính, Canvas minimap và các hàm phản hồi.
   * Đầu vào / Đầu ra:
   * - Nhận: `canvas` (Canvas chính), `minimapCanvas` (Canvas góc dưới phải), `callbacks` (vd `{ onSelect }`).
   * - Trả về: thực thể `ConstellationGraph` đã sẵn sàng nhận dữ liệu và lắng nghe tương tác.
   * Gọi đến đâu: gọi `canvasPixelRatio`, `this._bindEvents`, `this.resize`, `this._scheduleFrame`.
   * Cách hoạt động:
   * - Bước 1: Lấy ngữ cảnh vẽ 2D (`ctx`, `mctx`) và khởi tạo toàn bộ biến trạng thái (camera, tùy chọn lọc, kéo-thả).
   * - Bước 2: Gắn sự kiện chuột/bàn phím/cửa sổ, căn kích thước Canvas ban đầu và lên lịch vẽ khung đầu tiên.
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
   * Chức năng: Nạp một đồ thị dự án mới, tính vị trí bố cục, chạy ổn định vật lý, vẽ viền cụm và căn vừa khung hình.
   * Đầu vào / Đầu ra:
   * - Nhận: `rawGraph` (dữ liệu đồ thị từ backend).
   * - Trả về: `this.graph` (đồ thị đã gắn `folderMap`, `nodeMap` và tọa độ x/y).
   * Gọi đến đâu: gọi `hydrateGraph`, `initializeHierarchicalLayout`, `this._applyFilters`,
   *   `stepClusterPhysics`, `computeNestedHulls`, `this.fitToView`, `this._invalidate`.
   * Cách hoạt động:
   * - Bước 1: Tạo bảng tra cứu nút/thư mục và sắp xếp danh sách thư mục từ sâu nhất ra ngoài (để click trúng thư mục con trước).
   * - Bước 2: Xây 2 bảng kề `adjOut` (gọi đi) và `adjIn` (được gọi) từ các cạnh `dependency`.
   * - Bước 3: Xếp tọa độ phân cấp ban đầu rồi áp dụng bộ lọc ẩn/hiện.
   * - Bước 4: Nếu số nút <= 500, chạy trước 140 nhịp vật lý để các cụm tự tách nhau gọn gàng.
   * - Bước 5: Tính đường viền bọc từng cụm thư mục, đưa toàn bộ sơ đồ vào giữa màn hình và yêu cầu vẽ lại.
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
   * Chức năng: Cập nhật cờ ẩn (`_hidden`) và cờ khớp tìm kiếm (`_matched`) cho mọi nút theo bộ lọc hiện hành.
   * Đầu vào / Đầu ra: nhận `updateHulls` (có tính lại viền bao thư mục hay không, mặc định `true`) -> không trả về.
   * Gọi đến đâu: gọi `computeNestedHulls` (`compute_layout_service.js`) và `this._invalidate`.
   * Cách hoạt động:
   * - Bước 1: Với từng nút, lần ngược lên các thư mục cha xem có thư mục nào đang bị thu gọn (`collapsedFolders`) không.
   * - Bước 2: Với file/API/DB, ẩn nút nếu cha bị thu gọn hoặc ngôn ngữ của nó đang bị tắt; kiểm tra khớp từ khóa tìm kiếm.
   * - Bước 3: Tính lại đường viền thư mục nếu cần và đánh dấu cần vẽ lại khung hình.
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
   * Chức năng: Gộp một phần tùy chọn hiển thị mới (như từ khóa tìm kiếm, bật/tắt đường nối...) vào `this.options`.
   * Đầu vào / Đầu ra: nhận `partial` (đối tượng chứa các khóa tùy chọn cần đổi) -> không trả về.
   * Gọi đến đâu: gọi `Object.assign` và `this._applyFilters`.
   * Cách hoạt động: cập nhật `this.options` rồi chỉ tính lại đường viền thư mục khi bộ lọc ngôn ngữ hoặc thu gọn thư mục thay đổi.
   */
  setOptions(partial) {
    Object.assign(this.options, partial);
    this._applyFilters('enabledLangs' in partial || 'collapsedFolders' in partial);
  }

  /**
   * Chức năng: Đánh dấu một thư mục là đang thu gọn (ẩn toàn bộ bên trong) hoặc mở rộng lại.
   * Đầu vào / Đầu ra: nhận `folderId` (ID thư mục) và `collapsed` (`true` = thu gọn, `false` = mở) -> không trả về.
   * Gọi đến đâu: thao tác trên `this.options.collapsedFolders` và gọi `this._applyFilters`.
   * Cách hoạt động: thêm hoặc xóa `folderId` khỏi tập `collapsedFolders` rồi lọc và vẽ lại sơ đồ.
   */
  setFolderCollapsed(folderId, collapsed) {
    if (collapsed) this.options.collapsedFolders.add(folderId);
    else this.options.collapsedFolders.delete(folderId);
    this._applyFilters();
  }

  /**
   * Chức năng: Làm nổi bật riêng một đường liên kết cụ thể (thường dùng khi rê chuột vào danh sách liên kết trong Inspector).
   * Đầu vào / Đầu ra: nhận `sourceId`, `targetId` (truyền `null` để tắt nổi bật) -> không trả về.
   * Gọi đến đâu: gọi `this._invalidate`.
   * Cách hoạt động: lưu cặp `{ source, target }` vào `this.focusedEdge` rồi yêu cầu vẽ lại Canvas.
   */
  setFocusedEdge(sourceId, targetId) {
    this.focusedEdge = (sourceId && targetId) ? { source: sourceId, target: targetId } : null;
    this._invalidate();
  }

  /**
   * Chức năng: Bật hoặc tắt hiển thị tất cả các nút thuộc một ngôn ngữ lập trình nhất định.
   * Đầu vào / Đầu ra: nhận `lang` (vd `'php'`, `'js'`) -> không trả về.
   * Gọi đến đâu: thao tác trên `this.options.enabledLangs` và gọi `this._applyFilters`.
   * Cách hoạt động: nếu ngôn ngữ đang bật thì tắt đi, đang tắt thì bật lại, sau đó lọc và vẽ lại sơ đồ.
   */
  toggleLanguage(lang) {
    if (this.options.enabledLangs.has(lang)) this.options.enabledLangs.delete(lang);
    else this.options.enabledLangs.add(lang);
    this._applyFilters();
  }

  /**
   * Chức năng: Đưa ống kính camera trượt mượt tới vừa khít một cụm thư mục (hoặc quay lại toàn cảnh nếu `folderId` rỗng).
   * Đầu vào / Đầu ra: nhận `folderId` (ID thư mục hoặc `null`) -> không trả về.
   * Gọi đến đâu: gọi `this.fitToView`, `this._animateCameraToBounds`.
   * Cách hoạt động:
   * - Bước 1: Nếu không truyền `folderId`, thu toàn bộ sơ đồ vào vừa màn hình.
   * - Bước 2: Lấy đa giác bao bọc (`hull`) của thư mục; nếu thư mục rỗng chưa có viền thì lấy khung quanh tâm nút thư mục.
   * - Bước 3: Tính khung chữ nhật bao quanh (`minX..maxY`) và trượt camera tới khung đó.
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
   * Chức năng: Chọn một nút theo ID, báo ra ngoài để mở bảng Inspector và trượt camera tới giữa nút đó.
   * Đầu vào / Đầu ra: nhận `nodeId` (ID nút), `opts` (tùy chọn bổ sung như dòng code cần cuộn tới) -> không trả về.
   * Gọi đến đâu: gọi `this.callbacks.onSelect`, `this._animateCameraToBounds`, `this._invalidate`.
   * Cách hoạt động:
   * - Bước 1: Tra tìm nút trong `nodeMap`; nếu không tồn tại thì dừng.
   * - Bước 2: Đặt `selectedNode`, xóa cạnh nổi bật cũ và gọi callback `onSelect`.
   * - Bước 3: Di chuyển camera mượt tới vùng 440x360 quanh nút và vẽ lại.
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
   * Chức năng: Tự động tính phạm vi toàn bộ sơ đồ và thu phóng camera sao cho mọi thứ nằm gọn trong màn hình.
   * Đầu vào / Đầu ra: nhận `animate` (`true` = trượt mượt, `false` = nhảy tức thì) -> không trả về.
   * Gọi đến đâu: gọi `this._animateCameraToBounds`.
   * Cách hoạt động:
   * - Bước 1: Duyệt tất cả các đỉnh viền thư mục (`hulls`) để tìm biên nhỏ nhất và lớn nhất (`minX..maxY`).
   * - Bước 2: Nếu chưa có viền nào (dự phòng), duyệt trực tiếp tọa độ tất cả các nút.
   * - Bước 3: Nới thêm lề 60 đơn vị mỗi phía rồi đưa camera tới khung đó.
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
   * Chức năng: Phóng to hoặc thu nhỏ sơ đồ lấy đúng vị trí con trỏ `(sx, sy)` làm tâm neo
   *   (để điểm dưới con trỏ chuột đứng yên khi lăn bánh xe).
   * Đầu vào / Đầu ra: nhận tọa độ màn hình `sx`, `sy` và hệ số zoom `factor` (>1 phóng to, <1 thu nhỏ).
   * Gọi đến đâu: gọi `this._invalidate`.
   * Cách hoạt động:
   * - Bước 1: Hủy hiệu ứng trượt camera tự động nếu đang chạy và giới hạn mức zoom trong `[0.14, 3.5]`.
   * - Bước 2: Dịch `camera.x/y` theo tỉ lệ thay đổi zoom sao cho điểm `(sx, sy)` giữ nguyên vị trí thế giới.
   * - Bước 3: Yêu cầu vẽ lại Canvas.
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
   * Chức năng: Chụp hình ảnh khung sơ đồ hiện tại trên Canvas và tải xuống thành file ảnh `.png`.
   * Đầu vào / Đầu ra: không có tham số -> kích hoạt trình duyệt tải file `<ten-du-an>-constellation.png`.
   * Gọi đến đâu: gọi `this.canvas.toDataURL('image/png')` và tạo thẻ `<a>` ẩn để tải.
   * Cách hoạt động: xuất dữ liệu ảnh dạng Data URL từ Canvas chính, gắn tên file rồi giả lập click tải về.
   */
  exportPNG() {
    const a = document.createElement('a');
    a.href = this.canvas.toDataURL('image/png');
    a.download = `${this.graph?.projectName || 'codebase'}-constellation.png`;
    a.click();
  }

  /**
   * Chức năng: Đồng bộ độ phân giải thật (pixel) của Canvas chính và Minimap theo kích thước khung hiển thị hiện tại.
   * Đầu vào / Đầu ra: không có tham số -> cập nhật `width`, `height`, `mWidth`, `mHeight`, `dpr` và vẽ lại.
   * Gọi đến đâu: gọi `canvasPixelRatio` và `this._invalidate`.
   * Cách hoạt động: đo kích thước CSS của 2 thẻ `<canvas>`, nhân với `dpr` để gán làm độ phân giải vẽ sắc nét, rồi vẽ lại.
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
   * Chức năng: Tính toán vị trí và độ phóng đại đích để một khung chữ nhật thế giới nằm đẹp giữa màn hình
   *   (có chừa chỗ cho Sidebar bên trái hoặc bảng Inspector bên phải).
   * Đầu vào / Đầu ra: nhận biên `(minX, minY, maxX, maxY)` và cờ `animate` -> cập nhật `targetCamera` hoặc `camera`.
   * Gọi đến đâu: gọi `this._scheduleFrame` hoặc `this._invalidate`.
   * Cách hoạt động:
   * - Bước 1: Tính mức `zoom` vừa cả chiều ngang lẫn chiều dọc (tối đa 2.2x).
   * - Bước 2: Nếu màn hình rộng > 1050px, dịch lệch tâm sang trái nếu đang mở ngăn xem code file (hoặc sang phải né Sidebar).
   * - Bước 3: Nếu được phép hoạt ảnh và sơ đồ không quá lớn, đặt `targetCamera` để `_loop` trượt mượt; ngược lại gán ngay.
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
   * Chức năng: Kiểm tra nhanh xem kích thước thẻ Canvas hoặc tỉ lệ màn hình (DPR) có thay đổi ngầm hay không
   *   (ví dụ khi vừa chuyển tab hoặc đổi màn hình ngoài).
   * Đầu vào / Đầu ra: không có tham số -> tự động gọi `this.resize()` nếu phát hiện lệch kích thước.
   * Gọi đến đâu: gọi `canvasPixelRatio` và `this.resize`.
   * Cách hoạt động: so sánh kích thước thực tế hiện tại với giá trị đã lưu; chỉ gọi `resize()` khi khác nhau.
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
   * Chức năng: Xác định xem con trỏ chuột tại vị trí màn hình `(sx, sy)` có đang chạm vào nút nào không.
   * Đầu vào / Đầu ra: nhận tọa độ màn hình `sx`, `sy` -> trả về nút gần tâm nhất nằm trong bán kính chạm (hoặc `null`).
   * Gọi đến đâu: gọi `this._syncCanvasSize`.
   * Cách hoạt động:
   * - Bước 1: Duyệt mọi nút đang hiện, đổi tọa độ thế giới của nút sang tọa độ màn hình.
   * - Bước 2: Dùng vùng bấm rộng 22px cho nút thư mục và 16px cho nút file/API/DB.
   * - Bước 3: Chọn nút có tỉ lệ khoảng cách bình phương nhỏ nhất (gần tâm con trỏ nhất).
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
   * Chức năng: Kiểm tra con trỏ `(sx, sy)` có đang nằm trong vùng viền bao của một cụm thư mục nào không.
   * Đầu vào / Đầu ra: nhận tọa độ màn hình `sx`, `sy` -> trả về nút thư mục sâu nhất chứa điểm đó (hoặc `null`).
   * Gọi đến đâu: gọi `pointInPolygon`.
   * Cách hoạt động:
   * - Bước 1: Đổi tọa độ màn hình `(sx, sy)` ngược về tọa độ thế giới `(wx, wy)`.
   * - Bước 2: Duyệt danh sách `hullHitFolders` (đã sắp từ sâu nhất ra ngoài) và kiểm tra điểm nằm trong đa giác.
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
   * Chức năng: Di chuyển đồng loạt tất cả file và thư mục con bên trong một thư mục theo cùng độ lệch `(dx, dy)`
   *   khi người dùng nắm kéo nút thư mục cha.
   * Đầu vào / Đầu ra: nhận `folderId`, `dx`, `dy` (độ dịch theo tọa độ thế giới) -> cập nhật tọa độ các nút con.
   * Gọi đến đâu: tự gọi đệ quy `this._moveSubtree` cho từng thư mục con.
   * Cách hoạt động: cộng `(dx, dy)` cho mọi file trực tiếp trong thư mục, rồi cộng và gọi đệ quy cho mọi thư mục con.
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
   * Chức năng: Xác định tập hợp các nút và đường nối cần làm sáng lên (các phần khác sẽ làm mờ đi)
   *   dựa trên nút đang rê chuột (`hoveredNode`) hoặc nút đang được chọn (`selectedNode`).
   * Đầu vào / Đầu ra: không có tham số -> trả về `{ active, litNodes, litEdges }` hoặc `null` nếu không chọn/rê nút nào.
   * Gọi đến đâu: đọc `this.graph`, `this.adjOut`, `this.adjIn`.
   * Cách hoạt động:
   * - Bước 1: Ưu tiên nút đang rê chuột; nếu không có thì lấy nút đang chọn.
   * - Bước 2: Nếu là thư mục -> thắp sáng toàn bộ cây con bên trong thư mục đó và các cạnh nối giữa chúng.
   * - Bước 3: Nếu là file/API/DB -> thắp sáng các file nó gọi đi, các file gọi nó, các thư mục cha chứa nó và các cạnh liên quan.
   */
  _getHighlightState() {
    const active = this.hoveredNode || this.selectedNode;
    if (!active) return null;
    const litNodes = new Set([active.id]);
    const litEdges = new Set();

    if (active.kind === 'folder') {
      // Hàm đệ quy gom toàn bộ file và thư mục con thuộc thư mục đang sáng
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
   * Chức năng: Thực hiện vẽ ngay lập tức cả Canvas sơ đồ chính lẫn Canvas bản đồ thu nhỏ (Minimap).
   * Đầu vào / Đầu ra: không có tham số -> cập nhật hình ảnh trên 2 Canvas và lưu `this._minimapBounds`.
   * Gọi đến đâu: gọi `this._syncCanvasSize`, `computeNestedHulls`, `this._getHighlightState`,
   *   `renderConstellationCanvas` (`render_canvas_service.js`), `renderMinimap` (`render_minimap_service.js`).
   * Cách hoạt động:
   * - Bước 1: Kiểm tra kích thước Canvas; nếu viền cụm đang bị cũ (`hullsDirty`) thì tính lại trước khi vẽ.
   * - Bước 2: Gọi `renderConstellationCanvas` vẽ toàn cảnh sơ đồ.
   * - Bước 3: Gọi `renderMinimap` vẽ bản đồ thu nhỏ và lưu khung tỉ lệ để dùng khi click/kéo trên minimap.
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
   * Chức năng: Đăng ký chạy 1 khung hình tiếp theo với trình duyệt (`requestAnimationFrame`), tránh đăng ký trùng.
   * Đầu vào / Đầu ra: không có tham số -> không trả về.
   * Gọi đến đâu: gọi `requestAnimationFrame` -> `this._loop`.
   * Cách hoạt động: nếu đã có khung đang chờ (`framePending`) thì bỏ qua; ngược lại bật cờ và hẹn gọi `_loop`.
   */
  _scheduleFrame() {
    if (this.framePending) return;
    this.framePending = true;
    requestAnimationFrame(() => this._loop());
  }

  /**
   * Chức năng: Đánh dấu hình ảnh hiện tại đã cũ ("bẩn") và yêu cầu vẽ lại ở khung hình kế tiếp.
   * Đầu vào / Đầu ra: không có tham số -> không trả về.
   * Gọi đến đâu: gọi `this._scheduleFrame`.
   * Cách hoạt động: đặt `this.dirty = true` rồi gọi `_scheduleFrame()`.
   */
  _invalidate() {
    this.dirty = true;
    this._scheduleFrame();
  }

  /**
   * Chức năng: Một nhịp trong vòng lặp hoạt ảnh: xử lý rê chuột, trượt camera mượt, tính 1 bước vật lý rồi vẽ lại.
   * Đầu vào / Đầu ra: không có tham số -> cập nhật camera, tọa độ nút và vẽ lên Canvas khi cần.
   * Gọi đến đâu: gọi `this._hitTest`, `this._hitTestFolderHull`, `stepClusterPhysics`,
   *   `this._paintNow`, `this._scheduleFrame`.
   * Cách hoạt động:
   * - Bước 1: Nếu có vị trí rê chuột đang chờ (`pendingHover`), kiểm tra xem chuột có chạm nút/thư mục nào không để đổi con trỏ & sáng nút.
   * - Bước 2: Nếu có `targetCamera`, nội suy tuyến tính 14% mỗi khung để camera lướt êm tới đích.
   * - Bước 3: Nếu năng lượng vật lý `alpha >= 0.003`, bước tiếp 1 nhịp vật lý và giảm `alpha` xuống 97.2%.
   * - Bước 4: Chỉ gọi `_paintNow()` khi có thay đổi; nếu vẫn còn trượt camera hoặc vật lý chưa tắt hẳn thì hẹn khung tiếp theo.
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
   * Chức năng: Gắn toàn bộ sự kiện tương tác người dùng cho Canvas chính, cửa sổ, bàn phím và Minimap.
   * Đầu vào / Đầu ra: không có tham số -> đăng ký các listener DOM cho suốt vòng đời của `ConstellationGraph`.
   * Gọi đến đâu: gọi `this.resize`, `this._hitTest`, `this._hitTestFolderHull`, `this._moveSubtree`,
   *   `this.focusFolder`, `this.fitToView`, `this._zoomAt`, `this._invalidate`, `this._scheduleFrame`, `this.callbacks.onSelect`.
   * Cách hoạt động:
   * - Bước 1 (Đổi kích thước): Theo dõi `window.resize` và `ResizeObserver` trên Canvas.
   * - Bước 2 (Kéo/chọn trên Canvas): `pointerdown` phân biệt bấm trúng nút (để kéo nút) hay nền trống (để kéo bản đồ);
   *   `pointermove` chỉ tính là kéo khi di chuyển quá 6px; `pointerup` xử lý click chọn nút hoặc click vùng viền thư mục.
   * - Bước 3 (Double-click & Thu phóng): nhấp đúp thư mục để zoom vào cụm đó, nhấp đúp nền trống để căn vừa màn hình;
   *   hỗ trợ cuộn chuột, cử chỉ chụm 2 ngón (Safari/trackpad `gesture*`), Ctrl+cuộn và phím tắt `Ctrl/Cmd + 0 / + / -`.
   * - Bước 4 (Minimap): click hoặc kéo trực tiếp trên bản đồ thu nhỏ để nhảy camera tới đúng vùng tương ứng.
   */
  _bindEvents() {
    window.addEventListener('resize', () => this.resize());
    if (typeof ResizeObserver === 'function') {
      new ResizeObserver(() => this.resize()).observe(this.canvas);
    }
    // Hủy sạch trạng thái kéo khi thao tác bị ngắt đột ngột (pointercancel)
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

    // Hàm phụ quy đổi vị trí bấm/kéo trên Minimap sang tọa độ thế giới để nhảy camera tới ngay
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
