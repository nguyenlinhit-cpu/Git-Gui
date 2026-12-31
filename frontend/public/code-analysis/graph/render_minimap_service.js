/**
 * Làm gì: Vẽ bản đồ thu nhỏ để người dùng biết đang xem phần nào của sơ đồ.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */

// Renders the bottom-right interactive minimap showing clusters, nodes, and live viewport.

import { LANG_STYLE } from './node_styles.js';

/**
 * Làm gì: Vẽ bản đồ nhỏ để biết vị trí vùng đang xem trong toàn sơ đồ.
 * Cách làm:
 * 1. Tính giới hạn các nút đang hiện và tỷ lệ vừa với bản đồ nhỏ.
 * 2. Vẽ các nút cùng khung đánh dấu vùng nhìn hiện tại.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */
export function renderMinimap({ ctx, width, height, dpr, graph, hulls, camera, mainWidth, mainHeight }) {
  ctx.save();
  ctx.scale(dpr, dpr);
  ctx.clearRect(0, 0, width, height);

  if (!graph || graph.nodes.length === 0) {
    ctx.restore();
    return null;
  }

  // Đo phạm vi không gian của toàn bộ các nút đang hiển thị
  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
  for (const n of graph.nodes) {
    if (n._hidden) continue;
    if (n.x < minX) minX = n.x;
    if (n.y < minY) minY = n.y;
    if (n.x > maxX) maxX = n.x;
    if (n.y > maxY) maxY = n.y;
  }
  const pad = 60;
  minX -= pad; minY -= pad; maxX += pad; maxY += pad;
  const bw = Math.max(100, maxX - minX);
  const bh = Math.max(100, maxY - minY);
  const scale = Math.min((width - 16) / bw, (height - 16) / bh);
  const padX = (width - bw * scale) * 0.5;
  const padY = (height - bh * scale) * 0.5;
  /**
   * Làm gì: Đổi một vị trí của sơ đồ sang vị trí trên bản đồ nhỏ.
   */
  const toMini = (x, y) => ({ x: padX + (x - minX) * scale, y: padY + (y - minY) * scale });

  // Lớp 1: Tô bóng mờ các vùng cụm thư mục
  for (const f of graph.folders) {
    if (f.depth === 0) continue;
    const hull = hulls.get(f.id);
    if (!hull || hull.length < 3) continue;
    ctx.beginPath();
    const first = toMini(hull[0].x, hull[0].y);
    ctx.moveTo(first.x, first.y);
    for (let i = 1; i < hull.length; i++) {
      const p = toMini(hull[i].x, hull[i].y);
      ctx.lineTo(p.x, p.y);
    }
    ctx.closePath();
    ctx.fillStyle = f.color.fill;
    ctx.fill();
  }

  // Lớp 2: Vẽ chấm tròn nhỏ cho từng nút thư mục và file
  for (const n of graph.nodes) {
    if (n._hidden) continue;
    const p = toMini(n.x, n.y);
    ctx.fillStyle = (LANG_STYLE[n.lang] || LANG_STYLE.other).color;
    ctx.beginPath();
    ctx.arc(p.x, p.y, n.kind === 'folder' ? 1.8 : 1.4, 0, Math.PI * 2);
    ctx.fill();
  }

  // Lớp 3: Vẽ khung chữ nhật viền xanh thể hiện vùng camera chính đang quan sát
  const tl = { x: -camera.x / camera.zoom, y: -camera.y / camera.zoom };
  const br = { x: (mainWidth - camera.x) / camera.zoom, y: (mainHeight - camera.y) / camera.zoom };
  const mtl = toMini(tl.x, tl.y);
  const mbr = toMini(br.x, br.y);
  ctx.strokeStyle = 'rgba(56, 189, 248, 0.55)';
  ctx.lineWidth = 1;
  ctx.strokeRect(mtl.x, mtl.y, mbr.x - mtl.x, mbr.y - mtl.y);
  ctx.restore();

  return { minX, minY, scale, padX, padY };
}
