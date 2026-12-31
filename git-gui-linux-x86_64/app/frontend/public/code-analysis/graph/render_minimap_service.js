/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Dịch vụ vẽ bản đồ thu nhỏ (Minimap) ở góc dưới bên phải màn hình, giống như
 *   "bản đồ radar" trong game chiến thuật: hiển thị toàn cảnh các cụm thư mục,
 *   các chấm màu file và một khung chữ nhật màu xanh lam biểu diễn vùng màn hình
 *   chính đang nhìn thấy.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./constellation_graph.js` sau mỗi lần vẽ Canvas chính (`_paintNow`).
 * - Đọc màu ngôn ngữ từ `./node_styles.js` (`LANG_STYLE`).
 * - Trả về đối tượng hệ số quy đổi `{ minX, minY, scale, padX, padY }` để
 *   `constellation_graph.js` dịch cú click/kéo trên minimap thành lệnh di chuyển camera.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Đo khung bao của toàn bộ nút đang hiện và tính tỉ lệ thu nhỏ `scale` vừa khít minimap.
 * 2. Vẽ các vùng màu của cụm thư mục con, chấm tròn từng nút theo màu ngôn ngữ,
 *    và vẽ khung chữ nhật đại diện cho vùng hiển thị hiện tại của camera chính.
 * ==============================================================================
 */
// Renders the bottom-right interactive minimap showing clusters, nodes, and live viewport.

import { LANG_STYLE } from './node_styles.js';

/**
 * Chức năng: Vẽ toàn cảnh thu nhỏ của sơ đồ lên Canvas minimap và khung camera hiện tại.
 * Đầu vào / Đầu ra:
 * - Nhận: `{ ctx, width, height, dpr, graph, hulls, camera, mainWidth, mainHeight }`.
 * - Trả về: `{ minX, minY, scale, padX, padY }` dùng để quy đổi ngược tọa độ chuột trên minimap
 *   sang tọa độ thế giới (hoặc `null` nếu đồ thị rỗng).
 * Gọi đến đâu: tra cứu `LANG_STYLE` (`node_styles.js`) và dùng các hàm vẽ Canvas 2D.
 * Cách hoạt động:
 * - Bước 1: Xóa sạch minimap; nếu chưa có nút nào thì thoát sớm.
 * - Bước 2: Tìm biên `(minX..maxY)` của tất cả nút không bị ẩn, cộng lề 60 đơn vị và tính `scale`, `padX`, `padY` căn giữa.
 * - Bước 3: Vẽ đa giác màu mờ của từng cụm thư mục (bỏ thư mục gốc) rồi chấm tròn từng nút.
 * - Bước 4: Đổi 2 góc trên-trái (`tl`) và dưới-phải (`br`) của màn hình chính về tọa độ thế giới rồi chiếu lên minimap thành khung viền xanh.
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
  // Hàm đổi tọa độ thế giới (x, y) sang tọa độ pixel trên Minimap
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
