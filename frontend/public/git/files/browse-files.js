/**
 * Làm gì: Hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * Dùng đến:
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
'use strict';



/* --- Bảng ánh xạ tên tệp đặc biệt hoặc phần mở rộng sang tên file biểu tượng SVG --- */
const FILE_ICONS = {
    "js": "file_type_js.svg",
    "jsx": "file_type_reactjs.svg",
    "ts": "file_type_typescript.svg",
    "tsx": "file_type_reactts.svg",
    "php": "file_type_php.svg",
    "zig": "file_type_zig.svg",
    "json": "file_type_json.svg",
    "md": "file_type_markdown.svg",
    "sh": "file_type_shell.svg",
    "bash": "file_type_shell.svg",
    "py": "file_type_python.svg",
    "rs": "file_type_rust.svg",
    "go": "file_type_go.svg",
    "c": "file_type_c.svg",
    "h": "file_type_cheader.svg",
    "cpp": "file_type_cpp.svg",
    "hpp": "file_type_cppheader.svg",
    "cs": "file_type_csharp.svg",
    "java": "file_type_java.svg",
    "html": "file_type_html.svg",
    "css": "file_type_css.svg",
    "scss": "file_type_scss.svg",
    "vue": "file_type_vue.svg",
    "svelte": "file_type_svelte.svg",
    "yaml": "file_type_yaml.svg",
    "yml": "file_type_yaml.svg",
    "toml": "file_type_toml.svg",
    "xml": "file_type_xml.svg",
    "sql": "file_type_sql.svg",
    "rb": "file_type_ruby.svg",
    "swift": "file_type_swift.svg",
    "kt": "file_type_kotlin.svg",
    "nix": "file_type_nix.svg",
    "svg": "file_type_svg.svg",
    "png": "file_type_image.svg",
    "jpg": "file_type_image.svg",
    "jpeg": "file_type_image.svg",
    "gif": "file_type_image.svg",
    "zip": "file_type_zip.svg",
    "gz": "file_type_zip.svg",
    "pdf": "file_type_pdf.svg",
    "txt": "file_type_text.svg",
    "dockerfile": "file_type_docker.svg",
    "compose.yaml": "file_type_docker.svg",
    "compose.yml": "file_type_docker.svg",
    ".gitignore": "file_type_git.svg",
    "license": "file_type_license.svg",
    "composer.json": "file_type_composer.svg",
    "package.json": "file_type_npm.svg",
    "cargo.toml": "file_type_cargo.svg"
};

/**
 * Làm gì: Chọn tên tệp ảnh biểu tượng SVG phù hợp nhất cho một đường dẫn tệp.
 */
function fileIconCode(path) {
    const name = path.split("/").pop().toLowerCase();
    return FILE_ICONS[name] ?? FILE_ICONS[name.split(".").pop()] ?? "default_file.svg";
}

/**
 * Làm gì: Sắp danh sách đường dẫn thành cây thư mục và tệp.
 * Cách làm:
 * 1. Tách từng đường dẫn thành các phần thư mục.
 * 2. Tạo các nhánh còn thiếu và đặt tệp vào đúng thư mục chứa nó.
 */
function buildFileTree(paths) {
    const root = { dirs: new Map(), files: [] };
    for (const fullPath of paths) {
        const parts = fullPath.split('/');
        let node = root;
        for (let i = 0; i < parts.length - 1; i++) {
            const name = parts[i];
            if (!node.dirs.has(name)) {
                node.dirs.set(name, { dirs: new Map(), files: [], path: parts.slice(0, i + 1).join('/') });
            }
            node = node.dirs.get(name);
        }
        node.files.push({ name: parts[parts.length - 1], path: fullPath });
    }
    return root;
}

/**
 * Làm gì: Kiểm tra thư mục có chứa tệp đang thay đổi hay không.
 * Cách làm:
 * 1. Xét các tệp trực tiếp của thư mục.
 * 2. Nếu chưa thấy thì tìm tiếp trong các thư mục con.
 */
function hasDirtyInNode(node) {
    for (const f of node.files) if (dirtyMap.has(f.path)) return true;
    for (const sub of node.dirs.values()) if (hasDirtyInNode(sub)) return true;
    return false;
}

/**
 * Làm gì: Tạo một hàng tệp hoặc thư mục trong cây.
 * Cách làm:
 * 1. Dựng tên, biểu tượng và dấu đóng mở nếu là thư mục.
 * 2. Gắn trạng thái thay đổi và thao tác mở, chọn tương ứng.
 */
function createTreeItem(depth, iconText, nameText, opts = {}) {
    const li = document.createElement('li');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tree-btn' + (opts.selected ? ' selected' : '');
    btn.style.paddingLeft = `${depth}px`;
    if (opts.arrow !== undefined) {
        const arr = document.createElement('span');
        arr.className = 'tree-arrow';
        arr.textContent = opts.arrow;
        btn.appendChild(arr);
    }
    const ico = document.createElement('img');
    ico.className = 'tree-ico';
    ico.src = 'shared/icons/' + iconText;
    ico.alt = '';
    ico.width = 16;
    ico.height = 16;
    const nm = document.createElement('span');
    nm.className = 'tree-name';
    nm.textContent = nameText;
    btn.append(ico, nm);
    if (opts.dirDot) {
        const dot = document.createElement('span');
        dot.className = 'dir-dot';
        btn.appendChild(dot);
    }
    if (opts.badge) {
        const tag = document.createElement('span');
        tag.className = 'st-tag ' + opts.badge[1];
        tag.textContent = opts.badge[0];
        btn.appendChild(tag);
    }
    li.appendChild(btn);
    return { li, btn };
}

/**
 * Làm gì: Hiển thị một nhánh thư mục trong cây tệp.
 * Cách làm:
 * 1. Sắp và tạo hàng cho các thư mục, tệp trực tiếp.
 * 2. Với thư mục đang mở, dựng tiếp các nhánh con.
 * Dùng đến:
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 */
function renderTreeNode(container, node, depth) {
    for (const [name, sub] of [...node.dirs.entries()].sort((a, b) => a[0].localeCompare(b[0], 'vi'))) {
        const isOpen = expandedDirs.has(sub.path);
        const { li, btn } = createTreeItem(6 + depth * 12, isOpen ? 'default_folder_opened.svg' : 'default_folder.svg', name, {
            arrow: isOpen ? '▾' : '▸',
            dirDot: hasDirtyInNode(sub),
        });
        btn.addEventListener('click', () => {
            if (expandedDirs.has(sub.path)) expandedDirs.delete(sub.path);
            else expandedDirs.add(sub.path);
            renderExplorer();
        });
        container.appendChild(li);
        if (isOpen) renderTreeNode(container, sub, depth + 1);
    }

    for (const file of [...node.files].sort((a, b) => a.name.localeCompare(b.name, 'vi'))) {
        const { li, btn } = createTreeItem(18 + depth * 12, fileIconCode(file.path), file.name, {
            selected: selectedFile === file.path,
            badge: dirtyMap.get(file.path) ?? null,
        });
        btn.addEventListener('click', () => {
            selectedFile = file.path;
            renderExplorer();
            openCodeView(file.path);
        });
        container.appendChild(li);
    }
}

/**
 * Làm gì: Cập nhật toàn bộ cây tệp của kho đang mở.
 * Cách làm:
 * 1. Chuẩn bị bộ đường dẫn có thay đổi và lọc danh sách theo lựa chọn.
 * 2. Dựng cây, cập nhật lựa chọn và thông báo khi không có tệp.
 * Dùng đến:
 * - frontend/public/git/files/read-file.js: hiển thị, chỉnh sửa và lưu nội dung tệp, kèm thông tin người sửa từng dòng.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderExplorer() {
    const q = $('explorer-filter').value.trim().toLowerCase();
    const ul = $('explorer-tree');
    ul.replaceChildren();
    const list = q ? explorerFiles.filter((p) => p.toLowerCase().includes(q)) : explorerFiles;
    $('explorer-count').textContent = `${list.length} tệp`;
    $('explorer-empty').hidden = list.length !== 0;
    if (q) {
        for (const path of list.slice(0, 300)) {
            const { li, btn } = createTreeItem(8, fileIconCode(path), path, {
                selected: selectedFile === path,
                badge: dirtyMap.get(path) ?? null,
            });
            btn.addEventListener('click', () => { selectedFile = path; openCodeView(path); });
            ul.appendChild(li);
        }
        return;
    }
    renderTreeNode(ul, buildFileTree(explorerFiles), 0);
}

/**
 * Làm gì: Tải danh sách tệp của kho Git.
 * Cách làm:
 * 1. Gửi yêu cầu đọc tệp và loại kết quả tải đã cũ.
 * 2. Lưu danh sách rồi dựng lại cây; báo lỗi khi đọc thất bại.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Git/FilesController.php: nhận yêu cầu xem, sửa, lưu hoặc khôi phục tệp trong kho Git đang mở.
 */
async function loadExplorerList() {
    if (!repoCwd) return;
    const seq = ++explorerSeq;
    hideMsg($('explorer-error'));
    const { files } = await api('/api/explorer?cwd=' + encodeURIComponent(repoCwd));
    if (seq !== explorerSeq) return;
    explorerLoadedOnce = true;
    explorerFiles = Array.isArray(files) ? files : [];
    renderExplorer();
}

/*
 * Chức năng: Gắn sự kiện gõ tìm kiếm lọc tệp (`#explorer-filter`) và bấm nút làm mới danh sách tệp (`#explorer-refresh`).
 * Đầu vào / Đầu ra: Sự kiện `input` và `click`; lọc ngay cây tệp hoặc tải lại danh sách từ server.
 * Gọi đến đâu: Gọi `renderExplorer()`, `loadExplorerList()`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Mỗi lần gõ vào `#explorer-filter`, vẽ lại ngay danh sách khớp từ khóa.
 *   Bước 2: Bấm `#explorer-refresh` gọi lại `loadExplorerList()` để cập nhật các tệp vừa thêm/xóa trên đĩa.
 */
$('explorer-filter').addEventListener('input', renderExplorer);
$('explorer-refresh').addEventListener('click', () => loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true)));
