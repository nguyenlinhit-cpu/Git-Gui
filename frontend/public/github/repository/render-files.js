/**
 * Làm gì: Vẽ đường dẫn, danh sách tệp và các thông tin ngắn trong trang xem kho GitHub.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/github/repository/read-file.js: đọc và hiển thị nội dung một tệp ở đúng nhánh hoặc bản lưu GitHub được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';

/**
 * Làm gì: Đổi kích thước tệp thành đơn vị ngắn gọn dễ đọc.
 * Cách làm:
 * 1. Chọn đơn vị phù hợp với số byte.
 * 2. Làm tròn vừa đủ để hiển thị kích thước trong danh sách.
 */
function formatBytes(size) {
    if (!Number.isFinite(size) || size <= 0) return '';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}


/**
 * Làm gì: Vẽ đường dẫn để người dùng quay về từng thư mục trong kho.
 * Cách làm:
 * 1. Chia đường dẫn thành tên kho và các cấp thư mục.
 * 2. Tạo từng nút dẫn về đúng nhánh, đúng vị trí đã chọn.
 * Dùng đến:
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubBreadcrumb(owner, repo, branch, currentPath) {
    const nav = $('gh-detail-breadcrumb');
    if (!currentPath) {
        nav.hidden = true;
        nav.replaceChildren();
        return;
    }
    nav.hidden = false;
    nav.replaceChildren();

    const rootBtn = document.createElement('button');
    rootBtn.type = 'button';
    rootBtn.className = 'gh-crumb-btn';
    rootBtn.textContent = repo;
    rootBtn.addEventListener('click', () => openGitHubRepo(owner, repo, branch, ''));
    nav.appendChild(rootBtn);

    const parts = currentPath.split('/').filter(Boolean);
    parts.forEach((part, index) => {
        const sep = document.createElement('span');
        sep.className = 'muted';
        sep.textContent = '/';
        nav.appendChild(sep);

        const targetPath = parts.slice(0, index + 1).join('/');
        if (index === parts.length - 1) {
            const strong = document.createElement('strong');
            strong.textContent = part;
            nav.appendChild(strong);
        } else {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'gh-crumb-btn';
            btn.textContent = part;
            btn.addEventListener('click', () => openGitHubRepo(owner, repo, branch, targetPath));
            nav.appendChild(btn);
        }
    });
}


/**
 * Làm gì: Hiển thị các tệp và thư mục của kho GitHub.
 * Cách làm:
 * 1. Lọc danh sách theo chữ đang tìm và thêm đường quay lên nếu cần.
 * 2. Tạo từng dòng tên, biểu tượng và kích thước bằng nội dung an toàn.
 * 3. Gắn thao tác mở thư mục hoặc đọc tệp tương ứng.
 * Dùng đến:
 * - frontend/public/git/files/browse-files.js: hiển thị cây tệp của kho Git và đánh dấu các tệp đang thay đổi.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/github/repository/read-file.js: đọc và hiển thị nội dung một tệp ở đúng nhánh hoặc bản lưu GitHub được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubEntries() {
    const ul = $('gh-detail-entries');
    ul.replaceChildren();
    if (!ghActiveRepo) return;

    const { owner, repo, branch, path, entries } = ghActiveRepo;
    const q = ($('gh-detail-file-filter').value || '').trim().toLowerCase();
    const list = q ? entries.filter((e) => e.name.toLowerCase().includes(q)) : entries;

    // Thêm hàng ".." để quay về thư mục cha khi đang đứng sâu bên trong cây thư mục.
    if (path && !q) {
        const parentPath = path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : '';
        const upLi = document.createElement('li');
        upLi.className = 'gh-entry-row';
        upLi.innerHTML = '<span class="muted">📁</span><span class="gh-entry-name">..</span>';
        upLi.addEventListener('click', () => openGitHubRepo(owner, repo, branch, parentPath));
        ul.appendChild(upLi);
    }

    if (list.length === 0) {
        const empty = document.createElement('li');
        empty.className = 'gh-entries-empty muted';
        empty.textContent = entries.length === 0 ? 'Thư mục này chưa có tệp nào.' : 'Không tìm thấy tệp khớp bộ lọc.';
        ul.appendChild(empty);
        return;
    }

    for (const entry of list) {
        const li = document.createElement('li');
        li.className = 'gh-entry-row';

        const ico = document.createElement('img');
        ico.className = 'tree-ico';
        ico.width = 16;
        ico.height = 16;
        ico.alt = '';
        ico.src = 'shared/icons/' + (entry.type === 'dir'
            ? 'default_folder.svg'
            : (typeof fileIconCode === 'function' ? fileIconCode(entry.name) : 'default_file.svg'));

        const nameEl = document.createElement('span');
        nameEl.className = 'gh-entry-name';
        nameEl.textContent = entry.name;

        const sizeEl = document.createElement('span');
        sizeEl.className = 'gh-entry-size';
        sizeEl.textContent = entry.type === 'dir' ? 'Thư mục' : formatBytes(entry.size);

        li.append(ico, nameEl, sizeEl);
        li.addEventListener('click', () => {
            if (entry.type === 'dir') openGitHubRepo(owner, repo, branch, entry.path);
            else openGitHubFile(owner, repo, branch, entry.path);
        });
        ul.appendChild(li);
    }
}


/**
 * Làm gì: Tạo tên thư mục gồm tên kho và nhánh hợp lệ trên máy.
 * Cách làm:
 * 1. Bỏ hoặc thay các ký tự không được dùng trong tên thư mục.
 * 2. Ghép tên kho với phần tên nhánh đã làm sạch.
 */
function buildGitHubBranchLabel(repo, branch) {
    const clean = String(branch || '')
        .trim()
        .replace(/[\/\\:*?"<>|\x00-\x1f]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^[ .\t\r\n-]+|[ .\t\r\n-]+$/g, '');
    return `${repo}-${clean || 'branch'}`;
}
