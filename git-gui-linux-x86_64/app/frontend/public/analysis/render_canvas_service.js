/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - "Họa sĩ chính" vẽ toàn bộ bức tranh Chòm sao Mã nguồn lên Canvas chính theo
 *   từng lớp từ xa đến gần:
 *   1. Nền vũ trụ tối kèm 2 quầng tinh vân xanh-tím.
 *   2. Đường viền bo cong nét đứt bao bọc từng cụm thư mục (lồng nhau) + tên cụm.
 *   3. Đường nối cấu trúc thư mục và đường cong có mũi tên biểu diễn liên kết code
 *      (import/use/API/SQL...) kèm thẻ nhãn nhỏ trên cạnh đang nổi bật.
 *   4. Các nút thư mục (hình thoi) và nút file/API/DB.
 *   5. Thẻ tên file/thư mục có thuật toán tránh đè chữ lên nhau.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./constellation_graph.js` trong phương thức `_paintNow()`.
 * - Nhập màu/quy ước từ `./node_styles.js` (`LANG_STYLE`, `DIR_OUT_COLOR`, `DIR_IN_COLOR`).
 * - Nhập hàm vẽ biểu tượng nút từ `./draw_nodes_service.js` (`drawFolderDiamond`, `drawLeafNode`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * - Để vẽ mượt 60 FPS kể cả dự án lớn, file dùng 3 kỹ thuật tối ưu:
 *   1. Bộ nhớ đệm `WeakMap` (`hullPaths`) lưu sẵn đường cong `Path2D` của từng viền cụm.
 *   2. Cắt tỉa ngoài khung nhìn (`view`): bỏ qua cạnh và nút nằm ngoài màn hình.
 *   3. Lưới không gian `createLabelGrid` để kiểm tra chồng lấn nhãn tên file siêu nhanh.
 * ==============================================================================
 */
// Renders the cosmic constellation canvas: nested hulls, directional edges, nodes, and labels.

import { LANG_STYLE, DIR_OUT_COLOR, DIR_IN_COLOR } from './node_styles.js';
import { drawFolderDiamond, drawLeafNode } from './draw_nodes_service.js';

// Bộ đệm WeakMap lưu Path2D đã bo tròn của từng đa giác viền thư mục (tự giải phóng khi mảng points bị thay thế)
const hullPaths = new WeakMap();

/**
 * Chức năng: Biến mảng đỉnh đa giác viền thư mục thành đường cong bo tròn mượt (`Path2D`) và lưu vào cache.
 * Đầu vào / Đầu ra: nhận `points` (mảng `{ x, y }` của đa giác bao lồi) -> trả về đối tượng `Path2D` khép kín.
 * Gọi đến đâu: tra cứu/lưu vào `hullPaths` (`WeakMap`) và dùng `Path2D.quadraticCurveTo`.
 * Cách hoạt động:
 * - Bước 1: Nếu mảng `points` này đã từng tạo `Path2D`, trả về ngay từ bộ đệm.
 * - Bước 2: Bắt đầu tại trung điểm cạnh cuối-đầu, sau đó dùng từng đỉnh làm điểm điều khiển đường cong Bezier bậc 2
 *   đi qua trung điểm các cạnh liên tiếp để góc nhọn biến thành góc bo mềm mại.
 */
function hullPath(points) {
  let path = hullPaths.get(points);
  if (path) return path;
  path = new Path2D();
  const n = points.length;
  // Bắt đầu ở trung điểm giữa đỉnh cuối và đỉnh đầu, rồi bo cong qua từng góc bằng quadraticCurveTo
  path.moveTo((points[n - 1].x + points[0].x) * 0.5, (points[n - 1].y + points[0].y) * 0.5);
  for (let i = 0; i < n; i++) {
    const curr = points[i], next = points[(i + 1) % n];
    path.quadraticCurveTo(curr.x, curr.y, (curr.x + next.x) * 0.5, (curr.y + next.y) * 0.5);
  }
  path.closePath();
  hullPaths.set(points, path);
  return path;
}

/**
 * Chức năng: Vẽ phông nền vũ trụ xanh đen sâu cùng 2 vầng sáng tinh vân nhẹ ở góc trên-trái và dưới-phải.
 * Đầu vào / Đầu ra: nhận `ctx` (Canvas 2D), `w` (chiều rộng), `h` (chiều cao) -> vẽ trực tiếp lên nền Canvas.
 * Gọi đến đâu: dùng `ctx.fillRect` và `ctx.createRadialGradient`.
 * Cách hoạt động: phủ màu nền tối `#050914`, sau đó đè 2 lớp chuyển sắc tròn mờ xanh lam và tím thẫm.
 */
function drawCosmicBackdrop(ctx, w, h) {
  ctx.fillStyle = '#050914';
  ctx.fillRect(0, 0, w, h);

  // Vầng tinh vân xanh lam góc trên trái
  const g1 = ctx.createRadialGradient(w * 0.14, h * 0.12, 10, w * 0.14, h * 0.12, w * 0.55);
  g1.addColorStop(0, 'rgba(13, 86, 106, 0.30)');
  g1.addColorStop(0.55, 'rgba(9, 42, 62, 0.10)');
  g1.addColorStop(1, 'rgba(5, 9, 20, 0)');
  ctx.fillStyle = g1;
  ctx.fillRect(0, 0, w, h);

  // Vầng tinh vân tím góc dưới phải
  const g2 = ctx.createRadialGradient(w * 0.88, h * 0.85, 10, w * 0.88, h * 0.85, w * 0.48);
  g2.addColorStop(0, 'rgba(84, 30, 82, 0.24)');
  g2.addColorStop(0.55, 'rgba(34, 18, 54, 0.08)');
  g2.addColorStop(1, 'rgba(5, 9, 20, 0)');
  ctx.fillStyle = g2;
  ctx.fillRect(0, 0, w, h);
}

/**
 * Chức năng: Tạo lưới ô vuông không gian (Spatial Hash Grid) để kiểm tra nhanh xem một khung nhãn chữ
 *   mới có bị đè lên nhãn chữ đã vẽ trước đó hay không.
 * Đầu vào / Đầu ra:
 * - Nhận: `cellSize` (kích thước mỗi ô lưới, mặc định 64).
 * - Trả về: đối tượng có 2 phương thức `overlaps(box)` (kiểm tra trùng) và `add(box)` (ghi nhận khung đã vẽ).
 * Gọi đến đâu: dùng `Map` và `Set` chuẩn của JavaScript.
 * Cách hoạt động:
 * - Chia mặt phẳng thành các ô vuông `cellSize x cellSize`; mỗi khung chữ nhật `{x1, y1, x2, y2}`
 *   chỉ cần đối chiếu với những khung nằm chung ô thay vì so sánh với toàn bộ hàng trăm nhãn khác.
 */
function createLabelGrid(cellSize = 64) {
  const cells = new Map();
  // Tính danh sách tọa độ ô lưới mà hình chữ nhật `box` đi qua
  const keysFor = (box) => {
    const keys = [];
    for (let x = Math.floor(box.x1 / cellSize); x <= Math.floor(box.x2 / cellSize); x++) {
      for (let y = Math.floor(box.y1 / cellSize); y <= Math.floor(box.y2 / cellSize); y++) keys.push(`${x},${y}`);
    }
    return keys;
  };
  return {
    overlaps(box) {
      const candidates = new Set();
      for (const key of keysFor(box)) for (const placed of cells.get(key) || []) candidates.add(placed);
      for (const placed of candidates) {
        if (box.x1 < placed.x2 && box.x2 > placed.x1 && box.y1 < placed.y2 && box.y2 > placed.y1) return true;
      }
      return false;
    },
    add(box) {
      for (const key of keysFor(box)) {
        if (!cells.has(key)) cells.set(key, []);
        cells.get(key).push(box);
      }
    },
  };
}

/**
 * Chức năng: Vẽ các đường viền bao bọc thư mục lồng nhau (từ thư mục ngoài vào trong) cùng tên thư mục & số file phía trên đỉnh viền.
 * Đầu vào / Đầu ra: nhận `ctx`, `graph`, `hulls`, `camera`, `options`, `hl` (trạng thái nổi bật) -> vẽ trực tiếp lên `ctx`.
 * Gọi đến đâu: gọi `hullPath`.
 * Cách hoạt động:
 * - Bước 1: Sắp xếp thư mục theo độ sâu tăng dần để thư mục cha vẽ trước, thư mục con chồng lên sau.
 * - Bước 2: Bỏ qua thư mục gốc nếu tắt `showRootHull`; tô nền trong suốt và kẻ viền nét đứt.
 * - Bước 3: Khi đủ phóng to (`zoom > 0.25`), đặt nhãn `<tên thư mục> · <số file>` trên đỉnh cao nhất của viền,
 *   tự động đẩy lên trên tối đa 4 nấc nếu bị trùng vị trí với nhãn cụm khác.
 */
function drawNestedHulls(ctx, graph, hulls, camera, options, hl) {
  const invZ = 1 / Math.sqrt(camera.zoom);
  const placedHullLabels = [];
  const sorted = graph.folders.slice().sort((a, b) => a.depth - b.depth);

  for (const folder of sorted) {
    if (folder.depth === 0 && !options.showRootHull) continue;
    const hull = hulls.get(folder.id);
    if (!hull || hull.length < 3) continue;

    const isFocused = options.focusedFolderId === folder.id;
    const isLit = !hl || hl.litNodes.has(folder.id);
    const isRoot = folder.depth === 0;

    ctx.save();
    const path = hullPath(hull);
    ctx.globalAlpha = isLit ? (isFocused ? 1.0 : (isRoot ? 0.42 : Math.max(0.55, 0.95 - folder.depth * 0.08))) : 0.22;
    ctx.fillStyle = isRoot ? 'rgba(56, 189, 248, 0.025)' : folder.color.fill;
    ctx.fill(path);

    const dashLen = isRoot ? 9 : Math.max(4, 7 - folder.depth);
    ctx.setLineDash([dashLen * invZ, (isRoot ? 7 : 5) * invZ]);
    ctx.strokeStyle = isRoot ? 'rgba(100, 145, 195, 0.32)' : folder.color.stroke;
    ctx.globalAlpha = isLit ? (isFocused ? 0.95 : (isRoot ? 0.5 : 0.56)) : 0.16;
    ctx.lineWidth = (isFocused ? 2.0 : isRoot ? 1.15 : 1.35) * invZ;
    ctx.stroke(path);
    ctx.restore();

    if (camera.zoom > 0.25 && folder.totalFiles > 0) {
      // Tìm đỉnh cao nhất (y nhỏ nhất) của đa giác viền để đặt tên cụm thư mục ngay phía trên
      let topPt = hull[0];
      for (const p of hull) if (p.y < topPt.y) topPt = p;
      const fSize = Math.max(10, 11.5 * invZ);
      const text = `${folder.name}  ·  ${folder.totalFiles}`;
      ctx.save();
      ctx.font = `500 ${fSize}px "JetBrains Mono", ui-monospace, monospace`;
      const tw = ctx.measureText(text).width;
      let ly = topPt.y - 9 * invZ;
      // Thử tối đa 4 vị trí chồng dần lên trên để tránh đè lên tên thư mục lân cận
      for (let tries = 0; tries < 4; tries++) {
        const box = { x1: topPt.x - tw * 0.5 - 4 * invZ, y1: ly - fSize, x2: topPt.x + tw * 0.5 + 4 * invZ, y2: ly + 2 * invZ };
        if (!placedHullLabels.some(b => box.x1 < b.x2 && box.x2 > b.x1 && box.y1 < b.y2 && box.y2 > b.y1)) {
          placedHullLabels.push(box);
          ctx.textAlign = 'center';
          ctx.textBaseline = 'bottom';
          ctx.globalAlpha = isLit ? (isRoot ? 0.55 : 0.88) : 0.2;
          ctx.fillStyle = isRoot ? '#94a3b8' : folder.color.label;
          ctx.fillText(text, topPt.x, ly);
          break;
        }
        ly -= (fSize + 5 * invZ);
      }
      ctx.restore();
    }
  }
}

/**
 * Chức năng: Vẽ cả 2 loại đường nối trên sơ đồ:
 *   1. Đường cấu trúc thư mục (thẳng, mờ, gộp lô theo màu/trạng thái để vẽ cực nhanh).
 *   2. Đường liên kết phụ thuộc mã nguồn (cong mềm có đầu mũi tên chỉ chiều gọi + nhãn ngắn như `import`, `GET`, `include`...).
 * Đầu vào / Đầu ra: nhận `ctx`, `graph`, `camera`, `options`, `hl`, `focusedEdge`, `view` (khung nhìn hiện tại).
 * Gọi đến đâu: dùng `LANG_STYLE`, `DIR_OUT_COLOR`, `DIR_IN_COLOR` (`node_styles.js`) và API vẽ Canvas 2D.
 * Cách hoạt động:
 * - Bước 1 (Cấu trúc): Gom các đoạn thẳng nằm trong `view` thành tối đa 4 nhóm (`hierarchy`/`lit`) rồi vẽ 1 lệnh `stroke()` mỗi nhóm.
 * - Bước 2 (Phụ thuộc): Tính điểm uốn cong `(cx, cy)`, tô màu theo chiều Gọi đi (xanh) / Được gọi (vàng) khi có nút được chọn,
 *   vẽ nét đứt cho cạnh API, tô đậm cho cạnh `focusedEdge`, và vẽ mũi tên ở đầu đích.
 * - Bước 3 (Nhãn cạnh): Đặt thẻ bo góc chứa kiểu gọi (`import`, `use`, `POST · /api/...`) tại điểm giữa đường cong Bezier.
 */
function drawEdges(ctx, graph, camera, options, hl, focusedEdge, view) {
  const { edges, nodeMap } = graph;
  const invZ = 1 / Math.sqrt(camera.zoom);

  // Phần 1: Vẽ đường nối cấu trúc cha-con (gom lô cùng kiểu để giảm số lần gọi ctx.stroke)
  if (options.showStructure) {
    const batches = new Map();
    for (let i = 0; i < edges.length; i++) {
      const e = edges[i];
      if (e.kind === 'dependency') continue;
      const s = nodeMap.get(e.source), t = nodeMap.get(e.target);
      if (!s || !t || s._hidden || t._hidden) continue;
      if (Math.max(s.x, t.x) < view.left || Math.min(s.x, t.x) > view.right
        || Math.max(s.y, t.y) < view.top || Math.min(s.y, t.y) > view.bottom) continue;
      const hierarchy = e.kind === 'hierarchy';
      const lit = !hl || hl.litEdges.has(i);
      const key = `${hierarchy}:${lit}`;
      if (!batches.has(key)) batches.set(key, {hierarchy, lit, segments: []});
      batches.get(key).segments.push(s, t);
    }
    ctx.save();
    for (const {hierarchy, lit, segments} of batches.values()) {
      ctx.beginPath();
      for (let i = 0; i < segments.length; i += 2) {
        ctx.moveTo(segments[i].x, segments[i].y);
        ctx.lineTo(segments[i + 1].x, segments[i + 1].y);
      }
      ctx.strokeStyle = hierarchy
        ? (lit ? 'rgba(52, 211, 153, 0.22)' : 'rgba(52, 211, 153, 0.04)')
        : (lit ? 'rgba(130, 170, 215, 0.14)' : 'rgba(130, 170, 215, 0.03)');
      ctx.lineWidth = (hierarchy ? 1.1 : 0.85) * invZ;
      ctx.stroke();
    }
    ctx.restore();
  }

  // Phần 2: Vẽ đường cong liên kết mã nguồn (import, include, API, SQL...)
  if (!options.showDeps) return;
  const edgeLabels = [];
  const activeId = hl?.active?.id || null;

  for (let i = 0; i < edges.length; i++) {
    const e = edges[i];
    if (e.kind !== 'dependency') continue;
    const s = nodeMap.get(e.source);
    const t = nodeMap.get(e.target);
    if (!s || !t || s._hidden || t._hidden) continue;

    const isFocused = focusedEdge && focusedEdge.source === e.source && focusedEdge.target === e.target;
    const isLit = !hl || hl.litEdges.has(i) || isFocused;
    const isApiEdge = Boolean(e.isApi || t.kind === 'api');
    const isDbEdge = e.edgeType === 'db-fk' || e.edgeType === 'db-view' || e.edgeType === 'sql-query' || e.edgeType === 'sql-ddl';
    const baseStyle = isApiEdge ? LANG_STYLE.api : (isDbEdge ? LANG_STYLE.db : (LANG_STYLE[s.lang] || LANG_STYLE.other));
    const isIncoming = activeId && e.target === activeId;
    const isOutgoing = activeId && e.source === activeId;
    const dirColor = isIncoming ? DIR_IN_COLOR : (isOutgoing ? DIR_OUT_COLOR : baseStyle.color);

    // Tính điểm điều khiển uốn cong đường nối vuông góc với đoạn thẳng s->t (để cạnh đi/về không đè lên nhau)
    const bend = s.folderId === t.folderId ? 0.06 : 0.11;
    const cx = (s.x + t.x) * 0.5 - (t.y - s.y) * bend;
    const cy = (s.y + t.y) * 0.5 + (t.x - s.x) * bend;
    if (Math.max(s.x, t.x, cx) < view.left || Math.min(s.x, t.x, cx) > view.right
      || Math.max(s.y, t.y, cy) < view.top || Math.min(s.y, t.y, cy) > view.bottom) continue;

    ctx.save();
    ctx.beginPath();
    ctx.moveTo(s.x, s.y);
    ctx.quadraticCurveTo(cx, cy, t.x, t.y);
    if (isApiEdge && !isFocused) ctx.setLineDash([5 * invZ, 3.5 * invZ]);
    if (isFocused) {
      // Zoomed edges can span far beyond the viewport; avoid oversized shadow surfaces.
      ctx.strokeStyle = dirColor;
      ctx.globalAlpha = 1.0;
      ctx.lineWidth = 2.8 * invZ;
    } else {
      ctx.strokeStyle = isLit ? dirColor : 'rgba(100, 130, 175, 0.25)';
      ctx.globalAlpha = focusedEdge ? 0.10 : (hl ? (isLit ? 0.90 : 0.06) : (isApiEdge ? 0.52 : 0.32));
      ctx.lineWidth = (hl && isLit ? (isApiEdge ? 2.0 : 1.75) : (isApiEdge ? 1.3 : 1.0)) * invZ;
    }
    ctx.stroke();

    // Vẽ đầu mũi tên chỉ hướng gần nút đích cho cạnh đang sáng, cạnh API hoặc khóa ngoại DB
    if ((hl && isLit) || isFocused || isApiEdge || e.edgeType === 'db-fk') {
      const angle = Math.atan2(t.y - cy, t.x - cx);
      const ax = t.x - Math.cos(angle) * 11 * invZ;
      const ay = t.y - Math.sin(angle) * 11 * invZ;
      const head = (isFocused ? 9.0 : (hl && isLit ? 7.2 : 5)) * invZ;
      ctx.beginPath();
      ctx.moveTo(ax, ay);
      ctx.lineTo(ax - Math.cos(angle - 0.45) * head, ay - Math.sin(angle - 0.45) * head);
      ctx.lineTo(ax - Math.cos(angle + 0.45) * head, ay - Math.sin(angle + 0.45) * head);
      ctx.closePath();
      ctx.fillStyle = dirColor;
      ctx.globalAlpha = isFocused ? 1.0 : (hl && isLit ? 0.96 : 0.65);
      ctx.fill();
    }
    ctx.restore();

    // Thu thập tối đa 10 nhãn cho các cạnh đang nổi bật (vẽ sau để nhãn nằm đè lên mọi đường dây)
    if (isFocused || (hl && isLit && edgeLabels.length < 10)) {
      const firstRef = (e.refs || [])[0];
      const text = firstRef?.method
        ? `${firstRef.method}${isFocused && firstRef.endpoint ? ' · ' + firstRef.endpoint.slice(0, 28) : ''}`
        : (e.edgeType === 'php-include' ? 'include'
          : e.edgeType === 'php-use' ? 'use'
          : e.edgeType === 'php-redirect' ? 'redirect'
          : e.edgeType === 'html-form' ? 'FORM'
          : e.edgeType === 'js-import' ? 'import'
          : e.edgeType === 'js-call' ? (firstRef?.endpoint || 'call')
          : e.edgeType === 'css-import' ? '@import' : null);
      if (text) {
        edgeLabels.push({
          // Tọa độ chính giữa (t = 0.5) của đường cong Bezier bậc 2: 0.25*S + 0.5*C + 0.25*T
          x: 0.25 * s.x + 0.5 * cx + 0.25 * t.x,
          y: 0.25 * s.y + 0.5 * cy + 0.25 * t.y,
          text, color: dirColor, border: dirColor,
          priority: isFocused ? 2 : (isApiEdge ? 1 : 0),
        });
      }
    }
  }

  // Phần 3: Vẽ các thẻ nhãn cạnh theo độ ưu tiên giảm dần
  edgeLabels.sort((a, b) => b.priority - a.priority);
  for (const lbl of edgeLabels) {
    ctx.save();
    const fs = 9.5 * invZ;
    ctx.font = `600 ${fs}px "JetBrains Mono", ui-monospace, monospace`;
    const tw = ctx.measureText(lbl.text).width;
    const bw = tw + 10 * invZ;
    const bh = fs + 4 * invZ;
    ctx.fillStyle = 'rgba(6, 10, 22, 0.90)';
    ctx.beginPath();
    ctx.roundRect(lbl.x - bw * 0.5, lbl.y - bh * 0.5, bw, bh, 4 * invZ);
    ctx.fill();
    ctx.strokeStyle = lbl.border;
    ctx.lineWidth = 0.85 * invZ;
    ctx.stroke();
    ctx.fillStyle = lbl.color;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(lbl.text, lbl.x, lbl.y);
    ctx.restore();
  }
}

/**
 * Chức năng: Hàm chính vẽ trọn vẹn một khung hình của sơ đồ Chòm sao lên Canvas chính.
 * Đầu vào / Đầu ra:
 * - Nhận đối tượng tham số `{ ctx, width, height, dpr, graph, hulls, camera, options, hl, focusedEdge }`.
 * - Trả về: không trả về giá trị; vẽ toàn bộ khung hình lên `ctx`.
 * Gọi đến đâu: gọi `drawCosmicBackdrop`, `drawNestedHulls`, `drawEdges`, `drawFolderDiamond`,
 *   `drawLeafNode`, `createLabelGrid`.
 * Cách hoạt động:
 * - Bước 1: Nhân tỉ lệ `dpr` cho nét sắc rồi vẽ nền vũ trụ; nếu chưa có `graph` thì dừng sớm.
 * - Bước 2: Áp dụng phép biến đổi ống kính (`translate` + `scale`) theo `camera`.
 * - Bước 3: Vẽ lần lượt viền thư mục -> đường nối -> các nút trong vùng nhìn `view`, đồng thời
 *   gom danh sách ứng viên nhãn tên kèm điểm ưu tiên (`priority`).
 * - Bước 4: Sắp ứng viên nhãn từ quan trọng nhất xuống thấp nhất và dùng `createLabelGrid` để
 *   chỉ vẽ nhãn không bị chồng đè lên nhau (trừ các nút bắt buộc phải hiện như nút đang chọn/tìm kiếm).
 */
export function renderConstellationCanvas({ ctx, width, height, dpr, graph, hulls, camera, options, hl, focusedEdge }) {
  ctx.save();
  ctx.scale(dpr, dpr);
  drawCosmicBackdrop(ctx, width, height);
  if (!graph) { ctx.restore(); return; }

  const q = options.searchQuery.trim().toLowerCase();
  ctx.translate(camera.x, camera.y);
  ctx.scale(camera.zoom, camera.zoom);

  // Lớp 1 & 2: Viền bao thư mục và các đường nối nằm trong vùng nhìn thấy (cộng dư 80px mỗi cạnh)
  drawNestedHulls(ctx, graph, hulls, camera, options, hl);
  const view = {
    left: (-camera.x - 80) / camera.zoom, right: (width - camera.x + 80) / camera.zoom,
    top: (-camera.y - 80) / camera.zoom, bottom: (height - camera.y + 80) / camera.zoom,
  };
  drawEdges(ctx, graph, camera, options, hl, focusedEdge, view);

  // Lớp 3: Vẽ từng nút (thư mục hoặc file/API/DB) và thu thập ứng viên nhãn tên
  const labelCandidates = [];
  for (const n of graph.nodes) {
    if (n._hidden) continue;
    const labelMargin = n.name.length * 8 / Math.sqrt(camera.zoom);
    if (n.x + labelMargin < view.left || n.x - labelMargin > view.right
      || n.y < view.top || n.y > view.bottom) continue;
    if (n.kind === 'folder' && n.depth === 0 && !options.showRootHull) continue;
    const isActive = hl && hl.active.id === n.id;
    const isLit = !hl || hl.litNodes.has(n.id);
    const isSearchHit = q && n._matched;

    ctx.save();
    ctx.globalAlpha = ((hl && !isLit) || (q && !isSearchHit && !isActive)) ? 0.18 : 1.0;
    if (n.kind === 'folder') {
      drawFolderDiamond(ctx, n, camera.zoom, isActive);
      if (camera.zoom > 0.28 || isActive || isSearchHit) {
        labelCandidates.push({ node: n, priority: isActive ? 100 : (90 - n.depth * 5), isFolder: true });
      }
    } else {
      drawLeafNode(ctx, n, camera.zoom, isActive || isSearchHit);
      const importance = (n.inDegree + n.outDegree) * 2 + (isActive ? 100 : 0) + (isSearchHit ? 80 : 0) + (hl && isLit ? 55 : 0);
      if (options.showAllLabels || isActive || isSearchHit || (hl && isLit) || camera.zoom > 0.62 || importance >= 6) {
        labelCandidates.push({ node: n, priority: importance, isFolder: false });
      }
    }
    ctx.restore();
  }

  // Lớp 4: Vẽ nhãn tên file/thư mục theo thứ tự ưu tiên và loại bỏ nhãn bị chồng lấn
  labelCandidates.sort((a, b) => b.priority - a.priority);
  const placedLabels = createLabelGrid();
  const invZ = 1 / Math.sqrt(camera.zoom);
  for (const item of labelCandidates) {
    const n = item.node;
    const isActive = hl && hl.active.id === n.id;
    const isLit = !hl || hl.litNodes.has(n.id);
    const isSearchHit = q && n._matched;
    const forceShow = item.isFolder || isActive || isSearchHit || (hl && isLit) || options.showAllLabels;

    const fontSize = (item.isFolder ? 11.5 : 10.5) * invZ;
    ctx.font = `${item.isFolder ? 600 : 400} ${fontSize}px "JetBrains Mono", ui-monospace, monospace`;
    const boxW = ctx.measureText(n.name).width + 10 * invZ;
    const boxH = fontSize + 5 * invZ;
    const ly = n.y + (item.isFolder ? 14 : 11) * invZ;
    const box = { x1: n.x - boxW * 0.5, y1: ly, x2: n.x + boxW * 0.5, y2: ly + boxH };

    if (!forceShow && placedLabels.overlaps(box)) continue;
    placedLabels.add(box);

    ctx.save();
    ctx.globalAlpha = (hl && !isLit) ? 0.16 : 0.96;
    ctx.fillStyle = item.isFolder ? 'rgba(4, 14, 18, 0.84)' : 'rgba(6, 10, 20, 0.78)';
    ctx.beginPath();
    ctx.roundRect(box.x1, box.y1, boxW, boxH, 3.5 * invZ);
    ctx.fill();
    if (isActive || isSearchHit) {
      ctx.strokeStyle = item.isFolder ? '#34d399' : (LANG_STYLE[n.lang]?.color || '#38bdf8');
      ctx.lineWidth = 0.9 * invZ;
      ctx.stroke();
    }
    ctx.fillStyle = item.isFolder ? '#4ade80' : (isActive || isSearchHit ? '#f8fafc' : '#cbd5e1');
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText(n.name, n.x, ly + 2.1 * invZ);
    ctx.restore();
  }

  ctx.restore();
}
