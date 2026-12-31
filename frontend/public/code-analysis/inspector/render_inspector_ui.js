/**
 * Làm gì: Hiển thị thông tin chi tiết và các liên kết của phần đang chọn trên sơ đồ.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 * - frontend/public/code-analysis/inspector/render_code_viewer_ui.js: hiển thị mã của tệp được chọn và đưa người xem đến đúng dòng có liên kết.
 */

// Renders the right-hand Inspector drawer for Folder, Database Table, API Endpoint, and File nodes.

import { LANG_STYLE } from '../graph/node_styles.js';
import { renderCodeViewer, formatRefTag } from './render_code_viewer_ui.js';

/**
 * Làm gì: Chọn lớp màu CSS phù hợp cho viên thuốc nhãn (pill) của một kiểu gọi HTTP/SQL/Code.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Chọn lớp màu CSS phù hợp cho viên thuốc nhãn (pill) của một kiểu gọi HTTP/SQL/Code.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
function methodPillClass(tag) {
  const t = (tag || '').toUpperCase();
  if (t === 'GET' || t === 'SELECT' || t.endsWith(' GET')) return 'm-get';
  if (t === 'POST' || t === 'INSERT' || t.endsWith(' POST')) return 'm-post';
  if (t === 'PUT' || t === 'PATCH' || t === 'UPDATE' || t.endsWith(' PUT')) return 'm-put';
  if (t === 'DELETE' || t.endsWith(' DELETE')) return 'm-delete';
  if (t.startsWith('FK') || t === 'VIEW' || t === 'CREATE' || t === 'ALTER') return 'm-db';
  if (t.includes('CURL') || t === 'WS' || t === 'SSE' || t === 'API') return 'm-api';
  return 'm-code';
}

/**
 * Làm gì: Dựng một nhóm liên kết trong bảng chi tiết.
 * Cách làm:
 * 1. Tạo tiêu đề nhóm và từng hàng liên kết.
 * 2. Gắn thao tác chuyển tới đích hoặc cuộn tới dòng mã đã gọi liên kết đó.
 */
function buildLinkSection(graph, title, items, onSelectNode) {
  const box = document.createElement('div');
  box.className = 'dep-group';
  const label = document.createElement('div');
  label.className = 'section-label';
  label.textContent = `${title} (${items.length})`;
  box.appendChild(label);

  for (const item of items) {
    const n = graph.nodeMap.get(item.id);
    if (!n) continue;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dep-link';

    const left = document.createElement('span');
    left.className = 'dep-link-left';
    if (item.tag) {
      const pill = document.createElement('span');
      pill.className = `method-pill ${methodPillClass(item.tag)}`;
      pill.textContent = item.tag;
      left.appendChild(pill);
    }

    const textWrap = document.createElement('span');
    textWrap.style.cssText = 'min-width:0;flex:1;';
    const pathSpan = document.createElement('span');
    pathSpan.className = 'dep-link-path';
    pathSpan.textContent = n.kind === 'folder' ? `◆ ${n.name}/` : (n.kind === 'api' ? `⬡ ${n.path}` : (n.kind === 'db' ? `⛁ ${n.name}` : n.path));
    textWrap.appendChild(pathSpan);

    if (item.subtitle && item.subtitle !== n.path) {
      const sub = document.createElement('span');
      sub.className = 'dep-sub';
      sub.textContent = item.subtitle;
      textWrap.appendChild(sub);
    }
    left.appendChild(textWrap);
    btn.appendChild(left);

    if (item.lines && item.lines.length > 0) {
      const lnSpan = document.createElement('span');
      lnSpan.className = 'dep-link-lines';
      lnSpan.textContent = item.lines.map(l => `L${l}`).join(', ');
      if (item.onLineClick) {
        lnSpan.addEventListener('click', (ev) => { ev.stopPropagation(); item.onLineClick(item.lines[0]); });
      }
      btn.appendChild(lnSpan);
    }
    if (item.onHover) btn.addEventListener('mouseenter', item.onHover);
    if (item.onLeave) btn.addEventListener('mouseleave', item.onLeave);
    btn.addEventListener('click', () => onSelectNode(n.id, item.jumpToLine ? { focusLine: item.jumpToLine } : {}));
    box.appendChild(btn);
  }
  return box;
}

/**
 * Làm gì: Hiển thị thông tin của nút đang chọn trên sơ đồ.
 * Cách làm:
 * 1. Nếu chưa chọn nút thì hiện hướng dẫn.
 * 2. Tùy loại nút, dựng thông tin thư mục, bảng dữ liệu, địa chỉ gọi hoặc nội dung tệp.
 * 3. Gắn các nhóm quan hệ để người dùng mở đích liên quan.
 * Dùng đến:
 * - frontend/public/code-analysis/graph/node_styles.js: giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 * - frontend/public/code-analysis/inspector/render_code_viewer_ui.js: hiển thị mã của tệp được chọn và đưa người xem đến đúng dòng có liên kết.
 */
export function renderNodeInspector({ elements, node, graph, opts = {}, callbacks }) {
  const { panel, titleEl, pathEl, metaEl, codeWrap, depsWrap } = elements;
  callbacks.onHoverEdge(null, null);

  if (!node || !graph) {
    panel.classList.remove('visible', 'is-file');
    return;
  }
  panel.classList.add('visible');
  panel.classList.toggle('is-file', node.kind === 'file');
  titleEl.textContent = node.kind === 'db' ? `⛁ ${node.name}` : node.name;
  pathEl.textContent = node.kind === 'folder'
    ? `Folder: ${node.path}`
    : (node.kind === 'api'
      ? `API Endpoint (${node.host})`
      : (node.kind === 'db' ? `${node.dialect} ${node.dbKind} · ${(node.sqlFiles || []).join(', ') || 'inferred'}` : node.path));

  codeWrap.innerHTML = '';
  depsWrap.innerHTML = '';

  /**
   * Làm gì: Thêm một nhóm liên kết vào bảng chi tiết khi nhóm đó có nội dung.
   */
  const addSection = (title, items) => {
    if (items.length > 0) depsWrap.appendChild(buildLinkSection(graph, title, items, callbacks.onSelectNode));
  };

  // Nhánh 1: Nút thư mục
  if (node.kind === 'folder') {
    const f = graph.folderMap.get(node.id);
    metaEl.innerHTML = `
      <div class="stat-cell"><div class="stat-val">${f.totalFiles}</div><div class="stat-key">Tổng mục</div></div>
      <div class="stat-cell"><div class="stat-val">${f.childFolderIds.length}</div><div class="stat-key">Cụm con</div></div>
      <div class="stat-cell"><div class="stat-val">L${f.depth}</div><div class="stat-key">Tầng</div></div>
    `;
    addSection('FILE / MỤC TRỰC TIẾP', f.directFileIds.map(id => ({ id })));
    addSection('FOLDER CON', f.childFolderIds.map(id => ({ id })));
    return;
  }

  // Lọc sẵn các cạnh phụ thuộc đi ra (outEdges) và đi vào (inEdges) của nút đang xem
  const outEdges = graph.edges.filter(e => e.kind === 'dependency' && e.source === node.id);
  const inEdges = graph.edges.filter(e => e.kind === 'dependency' && e.target === node.id);

  // Nhánh 2: Nút bảng cơ sở dữ liệu (Database Table / View)
  if (node.kind === 'db') {
    const fkIn = inEdges.filter(e => e.edgeType === 'db-fk' || e.edgeType === 'db-view');
    const queries = inEdges.filter(e => e.edgeType === 'sql-query');
    const ddls = inEdges.filter(e => e.edgeType === 'sql-ddl');
    metaEl.innerHTML = `
      <div class="stat-cell"><div class="stat-val" style="color:#2dd4bf">${node.dialect}</div><div class="stat-key">${node.dbKind}</div></div>
      <div class="stat-cell"><div class="stat-val">${outEdges.length} / ${fkIn.length}</div><div class="stat-key">FK đi / đến</div></div>
      <div class="stat-cell"><div class="stat-val">${queries.length}</div><div class="stat-key">File gọi</div></div>
    `;
    if ((node.columns || []).length > 0) {
      const card = document.createElement('div');
      card.className = 'db-card';
      card.innerHTML = `<div class="section-label" style="margin-bottom:2px">CỘT & KHÓA (${node.columns.length})</div>`;
      for (const col of node.columns) {
        const row = document.createElement('div');
        row.className = 'db-col-row';
        const left = document.createElement('span');
        left.className = 'db-col-name';
        left.textContent = col.name;
        if (col.isPk) { const pk = document.createElement('span'); pk.className = 'db-pk'; pk.textContent = 'PK'; left.appendChild(pk); }
        if (col.fk) {
          const fk = document.createElement('span');
          fk.className = 'db-fk';
          fk.textContent = `→ ${col.fk.refTable}${col.fk.refCol ? '.' + col.fk.refCol : ''}`;
          fk.addEventListener('click', () => callbacks.onSelectNode(`db:${col.fk.refTable.toLowerCase()}`));
          left.appendChild(fk);
        }
        const right = document.createElement('span');
        right.className = 'db-col-type';
        right.textContent = col.type || '';
        row.appendChild(left); row.appendChild(right); card.appendChild(row);
      }
      codeWrap.appendChild(card);
    }
    addSection('KHÓA NGOẠI TRỎ TỚI (FK OUT)', outEdges.map(e => ({ id: e.target, tag: formatRefTag(e.refs?.[0]), subtitle: e.refs?.[0]?.endpoint, onHover: () => callbacks.onHoverEdge(node.id, e.target), onLeave: () => callbacks.onHoverEdge(null, null) })));
    addSection('BẢNG TRỎ TỚI BẢNG NÀY (FK IN)', fkIn.map(e => ({ id: e.source, tag: formatRefTag(e.refs?.[0]), subtitle: e.refs?.[0]?.endpoint, onHover: () => callbacks.onHoverEdge(e.source, node.id), onLeave: () => callbacks.onHoverEdge(null, null) })));
    addSection('FILE CODE TRUY VẤN BẢNG NÀY', queries.map(e => {
      const ops = [...new Set((e.refs || []).map(r => r.method).filter(Boolean))];
      return { id: e.source, tag: ops[0] || 'SQL', subtitle: ops.length > 1 ? ops.join(' · ') : null, lines: (e.refs || []).map(r => r.line), jumpToLine: e.refs?.[0]?.line, onHover: () => callbacks.onHoverEdge(e.source, node.id), onLeave: () => callbacks.onHoverEdge(null, null) };
    }));
    addSection('FILE .SQL ĐỊNH NGHĨA / SỬA BẢNG', ddls.map(e => ({ id: e.source, tag: e.refs?.[0]?.method || 'SQL', lines: (e.refs || []).map(r => r.line), jumpToLine: e.refs?.[0]?.line, onHover: () => callbacks.onHoverEdge(e.source, node.id), onLeave: () => callbacks.onHoverEdge(null, null) })));
    return;
  }

  // Nhánh 3: Nút điểm cuối API (API Endpoint)
  if (node.kind === 'api') {
    metaEl.innerHTML = `
      <div class="stat-cell"><div class="stat-val" style="color:#f472b6">${node.isExternal ? 'Ngoài' : 'Nội bộ'}</div><div class="stat-key">Loại API</div></div>
      <div class="stat-cell"><div class="stat-val">${(node.methods || []).join('/') || 'HTTP'}</div><div class="stat-key">Method</div></div>
      <div class="stat-cell"><div class="stat-val">${inEdges.length}</div><div class="stat-key">File gọi</div></div>
    `;
    const card = document.createElement('div');
    card.className = 'api-card';
    // Thoát ký tự `<` để chuỗi URL endpoint không thể chèn thẻ HTML ngoài ý muốn
    card.innerHTML = `<div class="section-label" style="margin:0"><span>ENDPOINT ĐẦY ĐỦ</span></div>` +
      (node.endpoints || []).map(ep => `<div class="api-url-line">${ep.replace(/</g, '&lt;')}</div>`).join('');
    codeWrap.appendChild(card);
    addSection('ĐƯỢC GỌI TỪ FILE', inEdges.map(e => ({ id: e.source, tag: formatRefTag(e.refs?.[0]), subtitle: e.refs?.[0]?.endpoint, lines: (e.refs || []).map(r => r.line), jumpToLine: e.refs?.[0]?.line, onHover: () => callbacks.onHoverEdge(e.source, node.id), onLeave: () => callbacks.onHoverEdge(null, null) })));
    return;
  }

  // Nhánh 4: Nút file mã nguồn — phân loại các cạnh đi ra theo API, DB và Code thường
  const apiOut = outEdges.filter(e => e.isApi || graph.nodeMap.get(e.target)?.kind === 'api');
  const dbOut = outEdges.filter(e => !apiOut.includes(e) && graph.nodeMap.get(e.target)?.kind === 'db');
  const codeOut = outEdges.filter(e => !apiOut.includes(e) && !dbOut.includes(e));

  metaEl.innerHTML = `
    <div class="stat-cell"><div class="stat-val">${LANG_STYLE[node.lang]?.label || node.lang}</div><div class="stat-key">Loại</div></div>
    <div class="stat-cell"><div class="stat-val">${outEdges.length}</div><div class="stat-key">Gọi đi (${dbOut.length} DB)</div></div>
    <div class="stat-cell"><div class="stat-val">${inEdges.length}</div><div class="stat-key">Được gọi</div></div>
  `;

  const { section, flashLine } = renderCodeViewer({
    node, graph, outEdges, focusLine: opts.focusLine,
    onHoverEdge: callbacks.onHoverEdge,
    onSelectNode: callbacks.onSelectNode,
    onSaveCode: callbacks.onSaveCode,
    onCancelEdit: () => renderNodeInspector({ elements, node, graph, opts: {}, callbacks }),
  });
  codeWrap.appendChild(section);

  addSection('DATABASE / BẢNG SQL', dbOut.map(e => {
    const tbl = graph.nodeMap.get(e.target);
    const ops = [...new Set((e.refs || []).map(r => r.method).filter(Boolean))];
    return {
      id: e.target, tag: ops[0] || 'SQL',
      subtitle: [ops.length > 1 ? ops.join(' · ') : null, tbl?.sqlFiles?.length ? `SQL: ${tbl.sqlFiles.join(', ')}` : null].filter(Boolean).join(' — '),
      lines: (e.refs || []).map(r => r.line),
      onHover: () => callbacks.onHoverEdge(node.id, e.target),
      onLeave: () => callbacks.onHoverEdge(null, null),
      onLineClick: flashLine,
    };
  }));
  addSection('API / FORM GỌI RA', apiOut.map(e => ({ id: e.target, tag: formatRefTag(e.refs?.[0]), subtitle: e.refs?.[0]?.endpoint, lines: (e.refs || []).map(r => r.line), onHover: () => callbacks.onHoverEdge(node.id, e.target), onLeave: () => callbacks.onHoverEdge(null, null), onLineClick: flashLine })));
  addSection('PHỤ THUỘC CODE (OUT)', codeOut.map(e => ({ id: e.target, tag: formatRefTag(e.refs?.[0]), lines: (e.refs || []).map(r => r.line), onHover: () => callbacks.onHoverEdge(node.id, e.target), onLeave: () => callbacks.onHoverEdge(null, null), onLineClick: flashLine })));
  addSection('ĐƯỢC GỌI TỪ (IN)', inEdges.map(e => ({ id: e.source, tag: formatRefTag(e.refs?.[0]), subtitle: e.isApi ? e.refs?.[0]?.endpoint : null, lines: (e.refs || []).map(r => r.line), jumpToLine: e.refs?.[0]?.line, onHover: () => callbacks.onHoverEdge(e.source, node.id), onLeave: () => callbacks.onHoverEdge(null, null) })));
}
