/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Thành phần giao diện vẽ cây thư mục & file bên bảng Sidebar trái (giống thanh
 *   Explorer của VS Code): có thể đóng/mở từng nhánh thư mục, tạo file/thư mục mới
 *   ngay tại chỗ, đổi tên tại chỗ (nhấp đúp hoặc bấm nút bút chì) và xóa.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./main.js` (`renderExplorerTree`, `openInlineTreePrompt`, `syncExplorerSelection`).
 * - Không gọi API trực tiếp; mọi hành động của người dùng đều chuyển lên `main.js`
 *   thông qua đối tượng `actions` (`onFocusFolder`, `onSelectNode`, `onCreateFile`,
 *   `onCreateFolder`, `onRenameFile`, `onRenameFolder`, `onDeleteFile`, `onDeleteFolder`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Dựng dòng thư mục gốc của dự án rồi gọi đệ quy `renderChildren()` để vẽ thư mục con
 *    (sắp xếp A-Z) trước, rồi đến danh sách file/API/DB trực tiếp (sắp xếp A-Z).
 * 2. Các cụm ảo do hệ thống tự sinh (`database`, `external_api`, `api_endpoints`) không
 *    hiện nút thêm/sửa/xóa để tránh sửa nhầm.
 * 3. Hỗ trợ nhập liệu ngay trên cây (`openInlineTreePrompt`, `startInlineRename`) với
 *    `Enter`/mất tiêu điểm để xác nhận và `Esc` để hủy.
 * ==============================================================================
 */
// Renders the VS Code-style collapsible folder & file explorer tree with inline editing UI.

/**
 * Chức năng: Tạo mã SVG biểu tượng thư mục (trạng thái đóng hoặc đang mở) theo màu của cụm thư mục.
 * Đầu vào / Đầu ra: nhận `color` (mã màu CSS) và `isOpen` (`true`/`false`) -> trả về chuỗi HTML `<svg>...</svg>`.
 * Gọi đến đâu: không gọi hàm ngoài (trả chuỗi SVG tĩnh).
 * Cách hoạt động: nếu `isOpen` là `true` thì vẽ hình thư mục có nắp mở nghiêng, ngược lại vẽ hình thư mục khép kín.
 */
function folderSvg(color, isOpen) {
  if (isOpen) {
    return `<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M1.5 3.5h4.2l1.4 1.5h7.4v1.8H3.2L1.5 13V3.5z" fill="${color}" fill-opacity="0.35" stroke="${color}" stroke-width="1.1"/><path d="M2.6 6.8h12l-1.4 6.2H1.5l1.1-6.2z" fill="${color}" fill-opacity="0.22" stroke="${color}" stroke-width="1.1"/></svg>`;
  }
  return `<svg width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M1.5 3.5h4.4l1.4 1.5h7.2v8h-13v-9.5z" fill="${color}" fill-opacity="0.24" stroke="${color}" stroke-width="1.1"/></svg>`;
}

/**
 * Chức năng: Chèn một ô nhập văn bản tạm ngay trên đầu danh sách thư mục để người dùng gõ tên file/thư mục mới.
 * Đầu vào / Đầu ra:
 * - Nhận: `container` (vùng chứa sẽ chèn ô nhập), `placeholder` (chữ gợi ý), `onCommit(val)` (hàm chạy khi xác nhận).
 * - Trả về: không trả về giá trị; thêm ô nhập tạm vào DOM và tự xóa sau khi xác nhận/hủy.
 * Gọi đến đâu: gọi callback `onCommit` (từ `main.js` như `mutateCreateFile` / `mutateCreateFolder`).
 * Cách hoạt động:
 * - Bước 1: Dọn mọi ô nhập tạm `.tree-inline-row` cũ nếu đang mở dở, rồi tạo ô mới và đặt con trỏ gõ vào.
 * - Bước 2: Dùng cờ `done` để tránh gọi `finish` hai lần (khi bấm Enter rồi mất focus).
 * - Bước 3: `Enter` hoặc click ra ngoài (`blur`) sẽ gửi giá trị không rỗng cho `onCommit`; `Escape` sẽ hủy.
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
 * Chức năng: Chuyển nhãn tên của một dòng trên cây thành ô nhập tại chỗ để đổi tên file/thư mục (như F2 trong VS Code).
 * Đầu vào / Đầu ra:
 * - Nhận: `rowEl` (dòng `.tree-row`), `currentName` (tên hiện tại), `onRename(newName)`, `onCancel()`.
 * - Trả về: không trả về giá trị; thay thế tạm `.tree-label` bằng `<input>`.
 * Gọi đến đâu: gọi callback `onRename` hoặc `onCancel` (thường vẽ lại cây để khôi phục nhãn).
 * Cách hoạt động:
 * - Bước 1: Thay `.tree-label` bằng ô nhập, tự bôi đen phần tên trước dấu chấm đuôi file (ví dụ chọn `app` trong `app.js`).
 * - Bước 2: `Enter` hoặc `blur` nếu tên mới khác tên cũ thì gọi `onRename`, ngược lại (hoặc bấm `Esc`) gọi `onCancel`.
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
 * Chức năng: Tô sáng đúng dòng đang được chọn trên cây thư mục (đồng bộ khi người dùng click nút trên Canvas).
 * Đầu vào / Đầu ra: nhận `container` (`#folderList`) và `activeId` (ID nút đang chọn hoặc `null`) -> không trả về.
 * Gọi đến đâu: thao tác class `.active` trên các thẻ `.tree-row` trong `container`.
 * Cách hoạt động: duyệt mọi dòng `.tree-row` và bật `.active` chỉ cho dòng có `data-node-id === activeId`.
 */
export function syncExplorerSelection(container, activeId) {
  container.querySelectorAll('.tree-row').forEach(el => {
    el.classList.toggle('active', Boolean(activeId && el.dataset.nodeId === activeId));
  });
}

/**
 * Chức năng: Dựng lại toàn bộ cây thư mục & file đa cấp bên Sidebar trái kèm các nút tạo, đổi tên, xóa.
 * Đầu vào / Đầu ra:
 * - Nhận đối tượng `{ container, graph, expandedFolders, activeNodeId, focusedFolderId, actions }`.
 * - Trả về: không trả về giá trị; điền toàn bộ cây HTML vào `container`.
 * Gọi đến đâu: gọi `folderSvg`, `openInlineTreePrompt`, `startInlineRename`, `syncExplorerSelection`,
 *   và các hàm phản hồi trong `actions`.
 * Cách hoạt động:
 * - Bước 1: Xóa sạch cây cũ và định nghĩa hàm đệ quy `renderChildren(folderId, parentEl)`:
 *   + Vẽ các thư mục con theo thứ tự bảng chữ cái; ẩn nút sửa/xóa cho thư mục ảo (`database`, `external_api`, `api_endpoints`).
 *   + Gắn sự kiện click để xổ/gập thư mục và báo `onFocusFolder` để đồng bộ với Canvas.
 *   + Vẽ tiếp các file/API/DB nằm trực tiếp trong thư mục (file thật hỗ trợ nhấp đúp để đổi tên và nút xóa).
 * - Bước 2: Dựng dòng gốc dự án (`rootFolder`) bọc ngoài cùng rồi gọi `renderChildren` từ thư mục gốc.
 */
export function renderExplorerTree({ container, graph, expandedFolders, activeNodeId, focusedFolderId, actions }) {
  container.innerHTML = '';
  const redraw = () => renderExplorerTree({ container, graph, expandedFolders, activeNodeId, focusedFolderId, actions });

  // Hàm đệ quy dựng toàn bộ thư mục con và file trực tiếp bên trong một thư mục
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
