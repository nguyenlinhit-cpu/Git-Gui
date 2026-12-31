/**
 * Làm gì: Vẽ cây thư mục của sơ đồ và chuyển thao tác thêm, đổi tên hoặc xóa cho phần quản lý dự án.
 */

// Renders the VS Code-style collapsible folder & file explorer tree with inline editing UI.

/**
 * Làm gì: Tạo mã SVG biểu tượng thư mục (trạng thái đóng hoặc đang mở) theo màu của cụm thư mục.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Tạo mã SVG biểu tượng thư mục (trạng thái đóng hoặc đang mở) theo màu của cụm thư mục.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
function folderSvg(color, isOpen) {
  if (isOpen) {
    return `<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M1.5 3.5h4.2l1.4 1.5h7.4v1.8H3.2L1.5 13V3.5z" fill="${color}" fill-opacity="0.35" stroke="${color}" stroke-width="1.1"/><path d="M2.6 6.8h12l-1.4 6.2H1.5l1.1-6.2z" fill="${color}" fill-opacity="0.22" stroke="${color}" stroke-width="1.1"/></svg>`;
  }
  return `<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M1.5 3.5h4.4l1.4 1.5h7.2v8h-13v-9.5z" fill="${color}" fill-opacity="0.24" stroke="${color}" stroke-width="1.1"/></svg>`;
}

/**
 * Làm gì: Mở ô nhập ngay trên cây tệp để tạo hoặc đổi tên.
 * Cách làm:
 * 1. Đóng ô nhập trước rồi dựng ô mới ở vị trí được chọn.
 * 2. Xử lý xác nhận, hủy và lỗi nhập; dọn ô nhập khi xong.
 */
export function openInlineTreePrompt(container, placeholder, onCommit) {
  document.querySelectorAll('.tree-inline-row').forEach(el => el.remove());
  const row = document.createElement('div');
  row.className = 'tree-row tree-inline-row';
  const input = document.createElement('input');
  input.type = 'text';
  input.className = 'tree-inline-input';
  input.placeholder = placeholder;
  row.appendChild(input);
  container.prepend(row);
  input.focus();

  let done = false;
  /**
   * Làm gì: Hoàn tất hoặc hủy ô nhập ngay trên cây thư mục.
   * Cách làm:
   * 1. Chặn xử lý lặp khi người dùng vừa nhấn phím vừa rời ô nhập.
   * 2. Đóng ô nhập và chỉ gửi tên mới khi người dùng đã xác nhận tên hợp lệ.
   */
  const finish = (commit) => {
    if (done) return;
    done = true;
    const val = input.value.trim();
    row.remove();
    if (commit && val) onCommit(val);
  };
  input.addEventListener('keydown', (e) => {
    e.stopPropagation();
    if (e.key === 'Enter') finish(true);
    else if (e.key === 'Escape') finish(false);
  });
  input.addEventListener('blur', () => finish(true));
}

/**
 * Làm gì: Cho phép đổi tên tệp hoặc thư mục ngay trong cây.
 * Cách làm:
 * 1. Lấy tên hiện tại và mở ô nhập tại hàng tương ứng.
 * 2. Khi xác nhận, chuyển tên mới cho phần xử lý đổi tên phù hợp.
 */
function startInlineRename(rowEl, currentName, onRename, onCancel) {
  const labelEl = rowEl.querySelector('.tree-label');
  if (!labelEl) return;
  const input = document.createElement('input');
  input.type = 'text';
  input.className = 'tree-inline-input';
  input.value = currentName;
  labelEl.replaceWith(input);
  input.focus();
  // Bôi đen phần tên file trước dấu chấm mở rộng để người dùng gõ đè nhanh mà giữ nguyên đuôi file
  const dotIdx = currentName.lastIndexOf('.');
  if (dotIdx > 0) input.setSelectionRange(0, dotIdx);
  else input.select();

  let done = false;
  /**
   * Làm gì: Hoàn tất hoặc hủy ô nhập ngay trên cây thư mục.
   * Cách làm:
   * 1. Chặn xử lý lặp khi người dùng vừa nhấn phím vừa rời ô nhập.
   * 2. Đóng ô nhập và chỉ gửi tên mới khi người dùng đã xác nhận tên hợp lệ.
   */
  const finish = (commit) => {
    if (done) return;
    done = true;
    const val = input.value.trim();
    if (commit && val && val !== currentName) onRename(val);
    else onCancel();
  };
  input.addEventListener('click', (e) => e.stopPropagation());
  input.addEventListener('keydown', (e) => {
    e.stopPropagation();
    if (e.key === 'Enter') finish(true);
    else if (e.key === 'Escape') finish(false);
  });
  input.addEventListener('blur', () => finish(true));
}

/**
 * Làm gì: Tô sáng đúng dòng đang được chọn trên cây thư mục (đồng bộ khi người dùng click nút trên Canvas).
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Tô sáng đúng dòng đang được chọn trên cây thư mục (đồng bộ khi người dùng click nút trên Canvas).
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
export function syncExplorerSelection(container, activeId) {
  container.querySelectorAll('.tree-row').forEach(el => {
    el.classList.toggle('active', Boolean(activeId && el.dataset.nodeId === activeId));
  });
}

/**
 * Làm gì: Dựng cây tệp và thư mục cho dự án đang xem.
 * Cách làm:
 * 1. Lọc và sắp các thư mục, tệp theo trạng thái tìm kiếm.
 * 2. Tạo từng hàng với thao tác mở, chọn và menu rồi ghép vào bảng cây.
 */
export function renderExplorerTree({ container, graph, expandedFolders, activeNodeId, focusedFolderId, actions }) {
  container.innerHTML = '';
  /**
   * Làm gì: Vẽ lại cây thư mục theo trạng thái đang được giữ.
   */
  const redraw = () => renderExplorerTree({ container, graph, expandedFolders, activeNodeId, focusedFolderId, actions });

  /**
   * Làm gì: Dựng các thư mục con và tệp nằm trong một thư mục.
   * Cách làm:
   * 1. Xếp các thư mục con theo tên và dựng trạng thái đóng hoặc mở.
   * 2. Đi tiếp vào các thư mục đang mở rồi thêm các tệp trực tiếp.
   * 3. Gắn thao tác chọn hoặc chỉnh sửa, nhưng không cho sửa những nhóm do hệ thống tự tạo.
   */
  const renderChildren = (folderId, parentEl) => {
    const f = graph.folderMap.get(folderId);
    if (!f) return;

    // 1. Dựng các thư mục con trước (sắp xếp theo tên A-Z)
    const childFolders = f.childFolderIds
      .map(id => graph.folderMap.get(id))
      .filter(Boolean)
      .sort((a, b) => a.name.localeCompare(b.name));

    for (const cf of childFolders) {
      const isOpen = expandedFolders.has(cf.id);
      const dirPath = cf.id.slice(4); // Cắt tiền tố "dir:" dài 4 ký tự để lấy đường dẫn thư mục thật
      const isVirtual = dirPath === 'database' || dirPath.startsWith('external_api') || dirPath === 'api_endpoints';
      const wrap = document.createElement('div');
      wrap.className = 'tree-node';

      const row = document.createElement('div');
      row.className = 'tree-row' + (focusedFolderId === cf.id ? ' active' : '');
      row.dataset.nodeId = cf.id;
      row.innerHTML = `
        <span class="tree-main">
          <span class="tree-chevron ${isOpen ? 'open' : ''}">▸</span>
          <span class="tree-icon">${folderSvg(cf.color.stroke, isOpen)}</span>
          <span class="tree-label"></span>
        </span>
        <span class="tree-right">
          <span class="folder-count">${cf.totalFiles}</span>
          ${isVirtual ? '' : `<span class="tree-actions">
            <button type="button" class="icon-btn act-newfile" title="Tạo file mới">+</button>
            <button type="button" class="icon-btn act-newdir" title="Tạo thư mục con">⊞</button>
            <button type="button" class="icon-btn act-rename" title="Đổi tên">✎</button>
            <button type="button" class="icon-btn danger act-del" title="Xóa">✕</button>
          </span>`}
        </span>
      `;
      row.querySelector('.tree-label').textContent = cf.name;

      const box = document.createElement('div');
      box.className = 'tree-children' + (isOpen ? '' : ' collapsed');

      row.addEventListener('click', () => {
        if (expandedFolders.has(cf.id)) expandedFolders.delete(cf.id);
        else expandedFolders.add(cf.id);
        const nowOpen = expandedFolders.has(cf.id);
        box.classList.toggle('collapsed', !nowOpen);
        row.querySelector('.tree-chevron').classList.toggle('open', nowOpen);
        row.querySelector('.tree-icon').innerHTML = folderSvg(cf.color.stroke, nowOpen);
        actions.onFocusFolder(cf.id, nowOpen);
        syncExplorerSelection(container, cf.id);
      });

      if (!isVirtual) {
        row.querySelector('.act-newfile').addEventListener('click', (e) => {
          e.stopPropagation();
          expandedFolders.add(cf.id);
          box.classList.remove('collapsed');
          openInlineTreePrompt(box, 'ten-file...', (name) => actions.onCreateFile(dirPath, name));
        });
        row.querySelector('.act-newdir').addEventListener('click', (e) => {
          e.stopPropagation();
          expandedFolders.add(cf.id);
          box.classList.remove('collapsed');
          openInlineTreePrompt(box, 'ten-thu-muc...', (name) => actions.onCreateFolder(dirPath, name));
        });
        row.querySelector('.act-rename').addEventListener('click', (e) => {
          e.stopPropagation();
          startInlineRename(row, cf.name, (n) => actions.onRenameFolder(dirPath, n), redraw);
        });
        row.querySelector('.act-del').addEventListener('click', (e) => {
          e.stopPropagation();
          actions.onDeleteFolder(dirPath, cf.totalFiles);
        });
      }

      wrap.appendChild(row);
      renderChildren(cf.id, box);
      wrap.appendChild(box);
      parentEl.appendChild(wrap);
    }

    // 2. Dựng các file / bảng DB / API nằm trực tiếp trong thư mục hiện tại
    const directItems = f.directFileIds
      .map(id => graph.nodeMap.get(id))
      .filter(Boolean)
      .sort((a, b) => a.name.localeCompare(b.name));

    for (const item of directItems) {
      const editable = item.kind === 'file';
      const row = document.createElement('div');
      row.className = 'tree-row' + (activeNodeId === item.id ? ' active' : '');
      row.dataset.nodeId = item.id;
      row.innerHTML = `
        <span class="tree-main">
          <span class="tree-chevron"></span>
          <span class="tree-icon"><span class="lang-dot ${item.lang}"></span></span>
          <span class="tree-label"></span>
        </span>
        <span class="tree-right">
          ${editable ? `<span class="tree-actions">
            <button type="button" class="icon-btn act-rename" title="Đổi tên file">✎</button>
            <button type="button" class="icon-btn danger act-del" title="Xóa file">✕</button>
          </span>` : ''}
        </span>
      `;
      row.querySelector('.tree-label').textContent = item.name;
      row.addEventListener('click', () => actions.onSelectNode(item.id));
      if (editable) {
        row.addEventListener('dblclick', (e) => {
          e.stopPropagation();
          startInlineRename(row, item.name, (n) => actions.onRenameFile(item.path, n), redraw);
        });
        row.querySelector('.act-rename').addEventListener('click', (e) => {
          e.stopPropagation();
          startInlineRename(row, item.name, (n) => actions.onRenameFile(item.path, n), redraw);
        });
        row.querySelector('.act-del').addEventListener('click', (e) => {
          e.stopPropagation();
          actions.onDeleteFile(item.path);
        });
      }
      parentEl.appendChild(row);
    }
  };

  // Root workspace node wrapping the exact project hierarchy
  const rootFolder = graph.folderMap.get(graph.rootFolderId);
  const rootWrap = document.createElement('div');
  rootWrap.className = 'tree-node';
  const rootOpen = expandedFolders.has(graph.rootFolderId);
  const rootRow = document.createElement('div');
  rootRow.className = 'tree-row';
  rootRow.dataset.nodeId = graph.rootFolderId;
  rootRow.innerHTML = `
    <span class="tree-main">
      <span class="tree-chevron ${rootOpen ? 'open' : ''}">▸</span>
      <span class="tree-icon">${folderSvg('#34d399', rootOpen)}</span>
      <span class="tree-label" style="font-weight:600;color:#e2e8f0"></span>
    </span>
    <span class="tree-right">
      <span class="folder-count">${rootFolder?.totalFiles || 0}</span>
      <span class="tree-actions">
        <button type="button" class="icon-btn act-newfile" title="Tạo file ở gốc">+</button>
        <button type="button" class="icon-btn act-newdir" title="Tạo thư mục ở gốc">⊞</button>
      </span>
    </span>
  `;
  rootRow.querySelector('.tree-label').textContent = graph.projectName;

  const rootBox = document.createElement('div');
  rootBox.className = 'tree-children' + (rootOpen ? '' : ' collapsed');
  rootRow.addEventListener('click', () => {
    if (expandedFolders.has(graph.rootFolderId)) expandedFolders.delete(graph.rootFolderId);
    else expandedFolders.add(graph.rootFolderId);
    const nowOpen = expandedFolders.has(graph.rootFolderId);
    rootBox.classList.toggle('collapsed', !nowOpen);
    rootRow.querySelector('.tree-chevron').classList.toggle('open', nowOpen);
    rootRow.querySelector('.tree-icon').innerHTML = folderSvg('#34d399', nowOpen);
    actions.onFocusFolder(graph.rootFolderId, nowOpen);
  });
  rootRow.querySelector('.act-newfile').addEventListener('click', (e) => {
    e.stopPropagation();
    expandedFolders.add(graph.rootFolderId);
    rootBox.classList.remove('collapsed');
    openInlineTreePrompt(rootBox, 'ten-file...', (name) => actions.onCreateFile('', name));
  });
  rootRow.querySelector('.act-newdir').addEventListener('click', (e) => {
    e.stopPropagation();
    expandedFolders.add(graph.rootFolderId);
    rootBox.classList.remove('collapsed');
    openInlineTreePrompt(rootBox, 'ten-thu-muc...', (name) => actions.onCreateFolder('', name));
  });

  rootWrap.appendChild(rootRow);
  renderChildren(graph.rootFolderId, rootBox);
  rootWrap.appendChild(rootBox);
  container.appendChild(rootWrap);
}
