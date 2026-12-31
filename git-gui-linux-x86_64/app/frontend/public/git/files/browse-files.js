'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/files/browse-files.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Xây dựng và điều khiển cây thư mục "Explorer" ở cột bên trái (giống thanh
 *   thư mục của VS Code). Nó biến danh sách đường dẫn tệp phẳng từ backend
 *   thành cây thư mục có thể đóng/mở, gắn biểu tượng SVG theo từng loại tệp
 *   (JS, PHP, Python, ảnh...), chấm cam báo thư mục chứa tệp đang thay đổi,
 *   nhãn trạng thái Git (M/S/U/!), và ô tìm kiếm lọc nhanh tệp.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ `app.js` (khi chuyển sang tab Explorer), `open-repository.js`
 *     (khi mở kho mới), `manage-changes.js` (vẽ lại chấm trạng thái khi `dirtyMap`
 *     đổi) và `restore-files.js` (sau khi khôi phục tệp).
 *   - Gọi API backend: `/api/explorer` để lấy danh sách tất cả tệp trong kho.
 *   - Gọi `openCodeView()` (`read-file.js`) khi người dùng bấm vào một tệp,
 *     và dùng các hàm/biến chung từ `app.js` (`$`, `api`, `dirtyMap`, `expandedDirs`,
 *     `explorerFiles`, `selectedFile`, `showMsg`, `hideMsg`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `loadExplorerList()` gọi `/api/explorer` lấy mảng đường dẫn tệp.
 *   Bước 2: `renderExplorer()` kiểm tra ô tìm kiếm `#explorer-filter`:
 *           - Nếu có từ khóa: hiển thị danh sách phẳng tối đa 300 tệp khớp tên.
 *           - Nếu trống: dựng cây phân cấp bằng `buildFileTree()` rồi vẽ đệ quy
 *             bằng `renderTreeNode()`.
 *   Bước 3: Bấm vào thư mục sẽ lưu trạng thái đóng/mở vào `expandedDirs`; bấm
 *           vào tệp sẽ mở nội dung mã nguồn qua `openCodeView()`.
 * ============================================================================
 */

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

/*
 * Chức năng: Chọn tên file ảnh biểu tượng SVG phù hợp nhất cho một đường dẫn tệp.
 * Đầu vào / Đầu ra: Nhận `path` (ví dụ `'src/app.js'` hoặc `'Dockerfile'`); trả về tên file SVG (mặc định `'default_file.svg'`).
 * Gọi đến đâu: Tra cứu hằng số `FILE_ICONS`.
 * Cách hoạt động:
 *   Bước 1: Lấy phần tên tệp cuối cùng sau dấu `/` và đổi thành chữ thường.
 *   Bước 2: Ưu tiên khớp đúng cả tên tệp (ví dụ `package.json`, `dockerfile`), nếu không có thì khớp theo đuôi mở rộng sau dấu `.`, cuối cùng trả về `default_file.svg`.
 */
function fileIconCode(path) {
    const name = path.split("/").pop().toLowerCase();
    return FILE_ICONS[name] ?? FILE_ICONS[name.split(".").pop()] ?? "default_file.svg";
}

/*
 * Chức năng: Chuyển danh sách đường dẫn tệp dạng phẳng (`['a/b/c.js', ...]`) thành cấu trúc cây thư mục lồng nhau.
 * Đầu vào / Đầu ra: Nhận `paths` (mảng chuỗi đường dẫn); trả về nút gốc `{ dirs: Map, files: Array }`.
 * Gọi đến đâu: Không gọi hàm ngoài (dùng `Map` và `String.prototype.split`).
 * Cách hoạt động:
 *   Bước 1: Tạo nút gốc `root` rỗng.
 *   Bước 2: Với mỗi đường dẫn, tách theo dấu `/`; tạo dần các nút thư mục trung gian trong `node.dirs` nếu chưa có.
 *   Bước 3: Đưa tệp cuối cùng (`{ name, path: fullPath }`) vào mảng `node.files` của thư mục chứa nó.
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

/*
 * Chức năng: Kiểm tra đệ quy xem một thư mục (hoặc bất kỳ thư mục con nào bên trong nó) có chứa tệp đang thay đổi Git hay không.
 * Đầu vào / Đầu ra: Nhận `node` (nút thư mục trong cây); trả về `true` nếu có ít nhất 1 tệp nằm trong `dirtyMap`, ngược lại `false`.
 * Gọi đến đâu: Đọc `dirtyMap` (`app.js`) và tự gọi đệ quy `hasDirtyInNode(sub)`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra các tệp trực tiếp trong `node.files`; gặp tệp nào thuộc `dirtyMap` thì trả `true` ngay.
 *   Bước 2: Duyệt đệ quy các thư mục con trong `node.dirs`; nếu không có thư mục con nào thay đổi thì trả `false`.
 */
function hasDirtyInNode(node) {
    for (const f of node.files) if (dirtyMap.has(f.path)) return true;
    for (const sub of node.dirs.values()) if (hasDirtyInNode(sub)) return true;
    return false;
}

/*
 * Chức năng: Tạo một dòng giao diện (`<li>` chứa `<button>`) cho một thư mục hoặc một tệp trong cây Explorer.
 * Đầu vào / Đầu ra: Nhận `depth` (khoảng thụt lề trái theo pixel), `iconText` (tên file ảnh SVG), `nameText` (tên hiển thị),
 *                   và `opts` (`{ selected, arrow, dirDot, badge }`); trả về `{ li, btn }`.
 * Gọi đến đâu: Thao tác trực tiếp DOM (`document.createElement`).
 * Cách hoạt động:
 *   Bước 1: Tạo nút `.tree-btn`, thụt lề theo `depth` và gắn lớp `selected` nếu là tệp đang chọn.
 *   Bước 2: Thêm mũi tên đóng/mở (nếu là thư mục), ảnh biểu tượng `files/icons/<iconText>` và tên tệp/thư mục.
 *   Bước 3: Nếu có cờ `dirDot` thì gắn chấm cam nhỏ báo thư mục có thay đổi; nếu có `badge` thì gắn chữ ký hiệu Git (M/S/U/!).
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

/*
 * Chức năng: Vẽ đệ quy toàn bộ thư mục con và tệp tin bên trong một nút cây vào thẻ danh sách `container`.
 * Đầu vào / Đầu ra: Nhận `container` (thẻ `<ul>`), `node` (nút cây thư mục), `depth` (cấp độ lồng nhau, bắt đầu từ 0);
 *                   chèn trực tiếp các dòng vào `container`.
 * Gọi đến đâu: Gọi `createTreeItem`, `hasDirtyInNode`, `fileIconCode`, `renderExplorer`, `openCodeView` (`read-file.js`), và tự gọi đệ quy `renderTreeNode`.
 * Cách hoạt động:
 *   Bước 1: Sắp xếp thư mục theo bảng chữ cái tiếng Việt (`localeCompare('vi')`), vẽ từng thư mục trước (kèm sự kiện click đóng/mở lưu vào `expandedDirs`).
 *   Bước 2: Nếu thư mục đang mở (`isOpen`), gọi đệ quy `renderTreeNode(..., depth + 1)` để vẽ nội dung bên trong.
 *   Bước 3: Sau khi vẽ xong thư mục, sắp xếp và vẽ các tệp trong nút hiện tại; bấm vào tệp sẽ chọn tệp và gọi `openCodeView(file.path)`.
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

/*
 * Chức năng: Vẽ lại toàn bộ cột Explorer (dạng kết quả tìm kiếm phẳng nếu đang gõ từ khóa lọc, hoặc dạng cây thư mục đầy đủ).
 * Đầu vào / Đầu ra: Không nhận tham số (đọc `#explorer-filter` và `explorerFiles`); cập nhật `#explorer-tree`, `#explorer-count`, `#explorer-empty`.
 * Gọi đến đâu: Gọi `createTreeItem`, `fileIconCode`, `openCodeView`, `buildFileTree`, `renderTreeNode`, `$`.
 * Cách hoạt động:
 *   Bước 1: Đọc từ khóa lọc `q` và lọc mảng `explorerFiles` không phân biệt hoa/thường.
 *   Bước 2: Cập nhật bộ đếm tổng số tệp và trạng thái rỗng.
 *   Bước 3: Nếu đang tìm kiếm (`q` khác rỗng), hiện tối đa 300 tệp khớp theo đường dẫn đầy đủ; ngược lại dựng cây và vẽ từ cấp 0.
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

/*
 * Chức năng: Gọi máy chủ lấy danh sách toàn bộ tệp hiện có trong kho Git và vẽ lên cây Explorer.
 * Đầu vào / Đầu ra: Không nhận tham số (dùng `repoCwd`); cập nhật `explorerFiles`, `explorerLoadedOnce` và gọi `renderExplorer()`.
 * Gọi đến đâu: Gọi `hideMsg`, `api('/api/explorer?...')`, `renderExplorer`.
 * Cách hoạt động:
 *   Bước 1: Nếu chưa mở kho thì dừng; tăng `explorerSeq` để chống ghi đè bởi yêu cầu cũ.
 *   Bước 2: Gọi `/api/explorer?cwd=...`; nếu vẫn là lượt tải mới nhất, lưu mảng tệp và gọi `renderExplorer()`.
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
