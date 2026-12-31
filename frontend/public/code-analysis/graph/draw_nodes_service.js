/**
 * Làm gì: Vẽ hình đại diện của thư mục, tệp và các phần dữ liệu trên sơ đồ.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */

// Draws glowing folder diamond hubs and geometric language/API/DB table markers on Canvas.

import { LANG_STYLE } from './node_styles.js';

/**
 * Làm gì: Vẽ nút trung tâm đại diện cho một thư mục dưới dạng hình thoi màu xanh ngọc phát sáng.
 * Cách làm:
 * 1. Tính kích cỡ s (lớn hơn khi đang nổi bật) bù trừ theo căn bậc hai của zoom.
 * 2. Vẽ quầng sáng tròn tỏa dần ra ngoài bằng thông tin cần.
 * 3. Vẽ 4 đỉnh hình thoi, tô nền xanh ngọc #34d399 và kẻ viền sáng #a7f3d0.
 */
export function drawFolderDiamond(ctx, n, zoom, highlight) {
  const s = (highlight ? 7.2 : 5.4) / Math.sqrt(zoom);
  ctx.save();
  // Quầng sáng xanh ngọc tỏa mờ quanh tâm thư mục
  const grad = ctx.createRadialGradient(n.x, n.y, 0, n.x, n.y, s * 2.8);
  grad.addColorStop(0, 'rgba(52, 211, 153, 0.45)');
  grad.addColorStop(1, 'rgba(52, 211, 153, 0)');
  ctx.fillStyle = grad;
  ctx.beginPath();
  ctx.arc(n.x, n.y, s * 2.8, 0, Math.PI * 2);
  ctx.fill();

  // Hình thoi đặc nằm chính giữa tâm
  ctx.beginPath();
  ctx.moveTo(n.x, n.y - s);
  ctx.lineTo(n.x + s, n.y);
  ctx.lineTo(n.x, n.y + s);
  ctx.lineTo(n.x - s, n.y);
  ctx.closePath();
  ctx.fillStyle = '#34d399';
  ctx.fill();
  ctx.strokeStyle = '#a7f3d0';
  ctx.lineWidth = 1.1 / Math.sqrt(zoom);
  ctx.stroke();
  ctx.restore();
}

/**
 * Làm gì: Vẽ một nút tệp, dữ liệu hoặc địa chỉ gọi trên sơ đồ.
 * Cách làm:
 * 1. Tính kích thước, màu và độ nổi bật theo trạng thái của nút.
 * 2. Vẽ hình, biểu tượng và tên khi mức phóng hoặc lựa chọn cho phép.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */
export function drawLeafNode(ctx, n, zoom, highlight) {
  const style = LANG_STYLE[n.lang] || LANG_STYLE.other;
  const invZ = 1 / Math.sqrt(zoom);
  // Nút có càng nhiều liên kết (inDegree + outDegree) thì kích thước càng lớn nhẹ (tối đa +2.6)
  const r = ((highlight ? 6.2 : 4.2) + Math.min(2.6, (n.inDegree + n.outDegree) * 0.28)) * invZ;

  ctx.save();
  // Lớp 1: Quầng hào quang phát sáng bên dưới
  const glowR = r * (highlight ? 3.4 : 2.5);
  const grad = ctx.createRadialGradient(n.x, n.y, 0, n.x, n.y, glowR);
  grad.addColorStop(0, style.glow);
  grad.addColorStop(1, 'rgba(0,0,0,0)');
  ctx.fillStyle = grad;
  ctx.beginPath();
  ctx.arc(n.x, n.y, glowR, 0, Math.PI * 2);
  ctx.fill();

  ctx.fillStyle = style.color;
  ctx.strokeStyle = '#f8fafc';
  ctx.lineWidth = (highlight ? 1.4 : 0.7) * invZ;

  // Lớp 2: Hình khối đại diện cho từng loại ngôn ngữ / thành phần
  if (style.shape === 'triangle') {
    ctx.beginPath();
    ctx.moveTo(n.x, n.y - r * 1.15);
    ctx.lineTo(n.x + r * 1.05, n.y + r * 0.85);
    ctx.lineTo(n.x - r * 1.05, n.y + r * 0.85);
    ctx.closePath();
    ctx.fill();
    if (highlight) ctx.stroke();
  } else if (style.shape === 'square') {
    ctx.fillStyle = 'rgba(8, 28, 46, 0.85)';
    ctx.fillRect(n.x - r, n.y - r, r * 2, r * 2);
    ctx.strokeStyle = style.color;
    ctx.lineWidth = 1.35 * invZ;
    ctx.strokeRect(n.x - r, n.y - r, r * 2, r * 2);
    ctx.fillStyle = '#e0f2fe';
    ctx.fillRect(n.x - r * 0.38, n.y - r * 0.38, r * 0.76, r * 0.76);
  } else if (style.shape === 'diamond-ring') {
    ctx.beginPath();
    ctx.moveTo(n.x, n.y - r * 1.15);
    ctx.lineTo(n.x + r * 1.15, n.y);
    ctx.lineTo(n.x, n.y + r * 1.15);
    ctx.lineTo(n.x - r * 1.15, n.y);
    ctx.closePath();
    ctx.fill();
    if (highlight) ctx.stroke();
  } else if (style.shape === 'ring') {
    ctx.beginPath();
    ctx.arc(n.x, n.y, r, 0, Math.PI * 2);
    ctx.fillStyle = 'rgba(22, 16, 44, 0.85)';
    ctx.fill();
    ctx.strokeStyle = style.color;
    ctx.lineWidth = 1.5 * invZ;
    ctx.stroke();
    ctx.beginPath();
    ctx.arc(n.x, n.y, r * 0.38, 0, Math.PI * 2);
    ctx.fillStyle = '#ede9fe';
    ctx.fill();
  } else if (style.shape === 'cylinder') {
    // Vẽ biểu tượng hình trụ 3D (thân + nắp elip phía trên) cho bảng cơ sở dữ liệu
    const cw = r * 1.25;
    const ch = r * 1.15;
    const ry = ch * 0.36;
    ctx.fillStyle = 'rgba(7, 34, 38, 0.92)';
    ctx.strokeStyle = style.color;
    ctx.lineWidth = (highlight ? 1.9 : 1.4) * invZ;
    ctx.beginPath();
    ctx.moveTo(n.x - cw, n.y - ch * 0.55);
    ctx.lineTo(n.x - cw, n.y + ch * 0.55);
    ctx.ellipse(n.x, n.y + ch * 0.55, cw, ry, 0, Math.PI, 0, true);
    ctx.lineTo(n.x + cw, n.y - ch * 0.55);
    ctx.closePath();
    ctx.fill();
    ctx.stroke();
    ctx.beginPath();
    ctx.ellipse(n.x, n.y - ch * 0.55, cw, ry, 0, 0, Math.PI * 2);
    ctx.fillStyle = 'rgba(20, 184, 166, 0.38)';
    ctx.fill();
    ctx.stroke();
  } else if (style.shape === 'hexagon') {
    // Vẽ hình lục giác 6 cạnh kèm lõi tròn sáng đại diện cho điểm cuối API
    const hr = r * 1.28;
    ctx.beginPath();
    for (let i = 0; i < 6; i++) {
      const a = (Math.PI / 3) * i - Math.PI / 6;
      const hx = n.x + Math.cos(a) * hr;
      const hy = n.y + Math.sin(a) * hr;
      if (i === 0) ctx.moveTo(hx, hy); else ctx.lineTo(hx, hy);
    }
    ctx.closePath();
    ctx.fillStyle = 'rgba(42, 10, 34, 0.90)';
    ctx.fill();
    ctx.strokeStyle = style.color;
    ctx.lineWidth = (highlight ? 2.0 : 1.5) * invZ;
    ctx.stroke();
    ctx.beginPath();
    ctx.arc(n.x, n.y, hr * 0.36, 0, Math.PI * 2);
    ctx.fillStyle = '#fbcfe8';
    ctx.fill();
  } else {
    ctx.beginPath();
    ctx.arc(n.x, n.y, r * 0.75, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}
