/**
 * Làm gì: Hiển thị mã của tệp được chọn và đưa người xem đến đúng dòng có liên kết.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */

// Renders the highlighted source code viewer with linked-line badges and live code editor.

import { LANG_STYLE, EDGE_TYPE_LABELS } from '../graph/node_styles.js';

/**
 * Làm gì: Chuyển một đối tượng tham chiếu liên kết (nhánh hoặc bản lưu) thành nhãn chữ ngắn gọn để hiển thị trên huy hiệu.
 */
export function formatRefTag(ref) {
  if (ref?.method) return ref.method;
  return EDGE_TYPE_LABELS[ref?.edgeType] || ref?.edgeType || 'link';
}

/**
 * Làm gì: Dựng phần xem và chỉnh sửa mã nguồn của tệp đã chọn.
 * Cách làm:
 * 1. Gom liên kết theo số dòng và tô màu nội dung tệp.
 * 2. Hiện các dòng, đánh dấu liên kết rồi gắn thao tác lưu hoặc mở tệp liên quan.
 * 3. Cuộn tới dòng được yêu cầu nếu có.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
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

      /**
       * Làm gì: Gửi nội dung vừa sửa cho phần quản lý dự án lưu và phân tích lại.
       */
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

  /**
   * Làm gì: Đưa dòng cần xem vào giữa bảng mã và làm nổi bật trong thời gian ngắn.
   * Cách làm:
   * 1. Chỉ tiếp tục nếu dòng còn thuộc bảng đang hiển thị.
   * 2. Cuộn riêng vùng mã, không kéo cả trang hoặc cửa sổ cha.
   * 3. Bật hiệu ứng ở khung hình sau và tự tắt, bỏ qua nếu bảng đã bị thay.
   */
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
