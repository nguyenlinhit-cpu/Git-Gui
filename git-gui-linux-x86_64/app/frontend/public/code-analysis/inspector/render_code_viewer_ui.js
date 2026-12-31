/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Thành phần giao diện hiển thị nội dung mã nguồn của một file ngay trong bảng
 *   Inspector bên phải, kèm theo:
 *   + Số dòng code và đánh dấu nổi bật những dòng có gọi sang file/API/DB khác.
 *   + Các huy hiệu liên kết (`[import] → app.js`, `[GET] → /api/...`) bấm vào nhảy
 *     thẳng tới nút đích, rê chuột vào làm sáng đường nối trên Canvas.
 *   + Nút "Sửa code" biến khung đọc thành ô soạn thảo trực tiếp (`Ctrl+S` để lưu
 *     và gửi backend phân tích lại liên kết, `Esc` để hủy).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./render_inspector_ui.js` (`renderCodeViewer` và `formatRefTag`).
 * - Đọc màu ngôn ngữ và nhãn kiểu liên kết từ `./node_styles.js` (`LANG_STYLE`, `EDGE_TYPE_LABELS`).
 * - Gọi ngược các callback do `main.js` truyền xuống: `onHoverEdge`, `onSelectNode`,
 *   `onSaveCode`, `onCancelEdit`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Gom tất cả các tham chiếu `refs` từ `outEdges` theo số dòng (`lineLinks`).
 * 2. Dựng tiêu đề kèm nút "Sửa code" (ẩn với file nhị phân) và khung hiển thị từng dòng code.
 * 3. Trả về `{ section, flashLine }` để bảng Inspector gắn vào DOM và có thể cuộn + nhấp nháy
 *    đến đúng dòng code khi người dùng bấm vào số dòng `L12` ở danh sách liên kết bên dưới.
 * ==============================================================================
 */
// Renders the highlighted source code viewer with linked-line badges and live code editor.

import { LANG_STYLE, EDGE_TYPE_LABELS } from '../graph/node_styles.js';

/**
 * Chức năng: Chuyển một đối tượng tham chiếu liên kết (`ref`) thành nhãn chữ ngắn gọn để hiển thị trên huy hiệu.
 * Đầu vào / Đầu ra: nhận `ref` (`{ method, edgeType, ... }`) -> trả về chuỗi ngắn (vd `'GET'`, `'import'`, `'use'`, `'link'`).
 * Gọi đến đâu: tra cứu bảng `EDGE_TYPE_LABELS` (`node_styles.js`).
 * Cách hoạt động: ưu tiên `ref.method` (như `GET`, `POST`, `SELECT`); nếu không có thì đổi `ref.edgeType` qua bảng nhãn.
 */
export function formatRefTag(ref) {
  if (ref?.method) return ref.method;
  return EDGE_TYPE_LABELS[ref?.edgeType] || ref?.edgeType || 'link';
}

/**
 * Chức năng: Dựng toàn bộ khu vực xem và chỉnh sửa mã nguồn cho một nút file đang chọn trong Inspector.
 * Đầu vào / Đầu ra:
 * - Nhận đối tượng tham số `{ node, graph, outEdges, focusLine, onHoverEdge, onSelectNode, onSaveCode, onCancelEdit }`.
 * - Trả về: `{ section, flashLine }` gồm thẻ DOM `.code-section` và hàm `flashLine(lineNo)` để cuộn & chớp sáng một dòng.
 * Gọi đến đâu: gọi `formatRefTag`, tra cứu `LANG_STYLE`, `graph.nodeMap`, và các callback `onHoverEdge`,
 *   `onSelectNode`, `onSaveCode`, `onCancelEdit`.
 * Cách hoạt động:
 * - Bước 1: Lập bản đồ `lineLinks` (số dòng -> danh sách đích được gọi từ dòng đó, có khử trùng lặp).
 * - Bước 2: Dựng thanh tiêu đề và gắn nút "Sửa code" (khi bấm sẽ thay khung xem bằng `<textarea>`, hỗ trợ `Ctrl+S` và `Esc`).
 * - Bước 3: Nếu là file nhị phân hoặc trống/quá 512 KB thì hiện thông báo nhẹ; ngược lại tách từng dòng code,
 *   gắn huy hiệu `.conn-badge` và sự kiện rê/click cho các dòng có liên kết.
 * - Bước 4: Nếu có `focusLine` truyền vào, tự động cuộn trong Inspector và chớp sáng dòng đó ở khung hình kế tiếp.
 */
export function renderCodeViewer({ node, graph, outEdges, focusLine, onHoverEdge, onSelectNode, onSaveCode, onCancelEdit }) {
  // Gom danh sách liên kết đi ra theo từng số dòng để gắn badge trực tiếp lên đúng dòng code
  const lineLinks = new Map();
  for (const edge of outEdges) {
    const targetNode = graph.nodeMap.get(edge.target);
    if (!targetNode) continue;
    for (const r of edge.refs || []) {
      if (!lineLinks.has(r.line)) lineLinks.set(r.line, []);
      const arr = lineLinks.get(r.line);
      if (!arr.some(item => item.targetNode.id === targetNode.id && item.method === r.method)) {
        arr.push({ targetNode, raw: r.raw, edgeType: r.edgeType, method: r.method, endpoint: r.endpoint });
      }
    }
  }

  const section = document.createElement('div');
  section.className = 'code-section';
  const label = document.createElement('div');
  label.className = 'section-label';
  label.innerHTML = `
    <span>MÃ NGUỒN (${node.lines || 0} dòng · <span style="color:var(--cyan)">${lineLinks.size} nối</span>)</span>
    <span class="code-header-actions">
      ${node.isBinary ? '' : '<button type="button" class="btn btn-xs" id="btnEditCode">Sửa code</button>'}
    </span>
  `;
  section.appendChild(label);

  const codeBox = document.createElement('div');
  codeBox.className = 'code-box';
  const lineRowEls = new Map();

  // Gắn chế độ chỉnh sửa trực tiếp ngay trong bảng Inspector khi bấm nút "Sửa code"
  const editBtn = label.querySelector('#btnEditCode');
  if (editBtn) {
    editBtn.addEventListener('click', () => {
      const actions = label.querySelector('.code-header-actions');
      actions.innerHTML = `
        <button type="button" class="btn btn-primary btn-xs" id="btnSaveCode">Lưu (Ctrl+S)</button>
        <button type="button" class="btn btn-xs" id="btnCancelEdit">Hủy</button>
      `;
      const editor = document.createElement('textarea');
      editor.className = 'code-editor';
      editor.spellcheck = false;
      editor.value = node.content || '';
      codeBox.replaceWith(editor);
      editor.focus();

      // Lưu nội dung mới và yêu cầu backend tính lại liên kết; hỗ trợ phím tắt Ctrl+S / Esc
      const commit = () => onSaveCode(node.path, node.id, editor.value);
      actions.querySelector('#btnSaveCode').addEventListener('click', commit);
      actions.querySelector('#btnCancelEdit').addEventListener('click', onCancelEdit);
      editor.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); commit(); }
        else if (e.key === 'Escape') onCancelEdit();
      });
    });
  }

  // Trường hợp đặc biệt: file nhị phân hoặc file rỗng / vượt ngưỡng đọc 512 KB
  if (node.isBinary) {
    const empty = document.createElement('div');
    empty.style.cssText = 'padding:12px;color:var(--muted);';
    empty.textContent = `(File tài nguyên/nhị phân — ${Math.max(0.1, (node.size || 0) / 1024).toFixed(1)} KB)`;
    codeBox.appendChild(empty);
  } else if (!node.content) {
    const empty = document.createElement('div');
    empty.style.cssText = 'padding:12px;color:var(--muted);';
    empty.textContent = '(File trống hoặc vượt quá giới hạn 512 KB)';
    codeBox.appendChild(empty);
  } else {
    // Dựng từng dòng code kèm cột số dòng và các huy hiệu liên kết (nếu dòng đó gọi ra ngoài)
    node.content.split('\n').forEach((lineText, idx) => {
      const lineNo = idx + 1;
      const links = lineLinks.get(lineNo);
      const row = document.createElement('div');
      row.className = 'code-line' + (links ? ' linked' : '');

      const lnEl = document.createElement('span');
      lnEl.className = 'code-ln';
      lnEl.textContent = String(lineNo);
      row.appendChild(lnEl);

      const bodyEl = document.createElement('span');
      bodyEl.className = 'code-body';
      bodyEl.textContent = lineText || ' ';

      if (links && links.length > 0) {
        const primaryColor = (LANG_STYLE[links[0].targetNode.lang] || LANG_STYLE.other).color;
        row.style.setProperty('--line-accent', primaryColor);

        const badgesWrap = document.createElement('span');
        badgesWrap.className = 'code-badges';
        for (const lk of links) {
          const tNode = lk.targetNode;
          const tColor = (LANG_STYLE[tNode.lang] || LANG_STYLE.other).color;
          const tagText = formatRefTag(lk);
          const badge = document.createElement('button');
          badge.type = 'button';
          badge.className = 'conn-badge';
          badge.style.borderColor = `${tColor}88`;
          badge.title = `${tagText}: ${lk.endpoint || tNode.path}`;
          badge.innerHTML = `<span class="conn-dot" style="background:${tColor}"></span><span style="opacity:.85">[${tagText}]</span><span>→ ${tNode.name}</span>`;
          badge.addEventListener('mouseenter', (ev) => { ev.stopPropagation(); onHoverEdge(node.id, tNode.id); });
          badge.addEventListener('mouseleave', () => onHoverEdge(null, null));
          badge.addEventListener('click', (ev) => { ev.stopPropagation(); onSelectNode(tNode.id); });
          badgesWrap.appendChild(badge);
        }
        bodyEl.appendChild(badgesWrap);

        row.addEventListener('mouseenter', () => onHoverEdge(node.id, links[0].targetNode.id));
        row.addEventListener('mouseleave', () => onHoverEdge(null, null));
        row.addEventListener('click', () => onSelectNode(links[0].targetNode.id));
      }

      row.appendChild(bodyEl);
      codeBox.appendChild(row);
      lineRowEls.set(lineNo, row);
    });
  }

  section.appendChild(codeBox);

  // Keep line navigation inside the Inspector instead of scrolling the iframe and its ancestors.
  const flashLine = (lineNo) => {
    const el = lineRowEls.get(lineNo);
    if (!el || !section.isConnected) return;
    const inspectorScroll = section.closest('.inspector-scroll');
    if (inspectorScroll) inspectorScroll.scrollTop = 0;
    const row = el.getBoundingClientRect();
    const box = codeBox.getBoundingClientRect();
    codeBox.scrollTop += row.top - box.top - (codeBox.clientHeight - row.height) / 2;
    el.classList.remove('flash');
    requestAnimationFrame(() => {
      if (!section.isConnected) return;
      el.classList.add('flash');
      setTimeout(() => el.classList.remove('flash'), 1600);
    });
  };
  if (focusLine) requestAnimationFrame(() => flashLine(focusLine));

  return { section, flashLine };
}
