/**
 * Làm gì: Hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * Dùng đến:
 * - frontend/public/github/branches/manage-branches.js: hiển thị danh sách nhánh và xử lý thao tác tạo, gộp, đổi tên hoặc xóa nhánh GitHub.
 * - frontend/public/github/collaborators/manage-collaborators.js: hiển thị người cộng tác, lời mời và các thao tác quản lý quyền trong kho GitHub.
 * - frontend/public/github/discovery/find-github.js: gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * - frontend/public/github/forks/create-fork.js: hướng dẫn tạo bản sao kho GitHub của người khác và mở kho mới khi đã sẵn sàng.
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/github/issues/issue-view.js: quản lý danh sách công việc GitHub và chuyển giữa màn hình danh sách, chỉnh sửa và chi tiết.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Repositories/RepositoriesController.php: nhận yêu cầu liệt kê hoặc tạo kho GitHub cùng các lựa chọn cần thiết.
 */
'use strict';

/**
 * Làm gì: Hiển thị các kho GitHub phù hợp với bộ lọc hiện tại.
 * Cách làm:
 * 1. Đọc nội dung tìm kiếm và lựa chọn kho công khai hoặc riêng tư.
 * 2. Dựng thẻ kho bằng thông tin có thật, giữ chữ và địa chỉ an toàn.
 * 3. Hiện danh sách hoặc lời giải thích khi chưa có kết quả.
 * Dùng đến:
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubRepos() {
    const listEl = $('gh-repos-list');
    const emptyEl = $('gh-repos-empty');
    const summaryEl = $('gh-repos-summary');
    const filterInput = $('gh-repos-filter');
    const visSelect = $('gh-repos-visibility');
    const refreshBtn = $('gh-repos-refresh');
    if (!listEl || !emptyEl) return;

    if (refreshBtn) refreshBtn.disabled = !ghAuthenticated;
    if (filterInput) filterInput.disabled = !ghAuthenticated;
    if (visSelect) visSelect.disabled = !ghAuthenticated;

    if (!ghAuthenticated) {
        listEl.replaceChildren();
        listEl.hidden = true;
        emptyEl.hidden = false;
        $('gh-repos-empty-title').textContent = 'Chưa đăng nhập GitHub';
        $('gh-repos-empty-desc').textContent = 'Hãy đăng nhập tài khoản GitHub ở bảng bên trái để liệt kê repository của bạn và repository được cấp quyền cộng tác.';
        if (summaryEl) summaryEl.textContent = 'Đăng nhập GitHub ở cột bên trái để xem danh sách repository.';
        return;
    }

    const query = (filterInput?.value || '').trim().toLowerCase();
    // Nếu người dùng gõ dạng "owner/repo" hoặc "@username" thì đó là tìm kiếm mở rộng (find-github.js), không lọc cục bộ nữa.
    const q = query.includes('/') || query.startsWith('@') ? '' : query;
    const vis = visSelect?.value || 'all';
    const filtered = ghRepos.filter((r) => {
        if (vis === 'public' && r.private) return false;
        if (vis === 'private' && !r.private) return false;
        if (!q) return true;
        return r.name.toLowerCase().includes(q)
            || r.fullName.toLowerCase().includes(q)
            || (r.description && r.description.toLowerCase().includes(q))
            || (r.language && r.language.toLowerCase().includes(q));
    });

    if (summaryEl) {
        summaryEl.textContent = q || vis !== 'all'
            ? `Hiển thị ${filtered.length} / ${ghRepos.length} repository`
            : (ghProfile ? `Đã tải ${ghRepos.length} repository công khai` : `Tổng cộng ${ghRepos.length} repository có quyền truy cập`);
    }

    listEl.replaceChildren();
    if (filtered.length === 0) {
        listEl.hidden = true;
        emptyEl.hidden = false;
        $('gh-repos-empty-title').textContent = ghRepos.length === 0 ? 'Chưa có repository nào' : 'Không tìm thấy repository phù hợp';
        $('gh-repos-empty-desc').textContent = ghRepos.length === 0
            ? (ghProfile ? 'Không có repository công khai để hiển thị.' : 'Chưa có repository được GitHub cho phép truy cập.')
            : 'Thử đổi từ khóa tìm kiếm hoặc bộ lọc Public/Private.';
        return;
    }

    emptyEl.hidden = true;
    listEl.hidden = false;

    for (const repo of filtered) {
        const li = document.createElement('li');
        li.className = 'gh-repo-card';
        const [ownerName, repoName] = repo.fullName.includes('/')
            ? repo.fullName.split('/', 2)
            : ['', repo.name];
        /**
         * Làm gì: Mở kho GitHub được chọn từ một thẻ trong danh sách.
         */
        const openDetail = () => {
            if (ownerName && repoName) openGitHubRepo(ownerName, repoName, repo.defaultBranch || null, '');
        };
        li.addEventListener('click', openDetail);

        const top = document.createElement('div');
        top.className = 'gh-repo-top';
        const titleBtn = document.createElement('button');
        titleBtn.type = 'button';
        titleBtn.className = 'gh-repo-name';
        titleBtn.textContent = repo.name;
        titleBtn.addEventListener('click', (ev) => { ev.stopPropagation(); openDetail(); });
        const badge = document.createElement('span');
        badge.className = 'gh-repo-badge' + (repo.private ? ' is-private' : '');
        badge.textContent = repo.private ? 'Private' : 'Public';
        top.append(titleBtn, badge);
        if (repo.fork) {
            const forkBadge = document.createElement('span');
            forkBadge.className = 'gh-repo-badge';
            forkBadge.textContent = 'Fork';
            top.appendChild(forkBadge);
        }
        li.appendChild(top);

        if (repo.description) {
            const desc = document.createElement('p');
            desc.className = 'gh-repo-desc';
            desc.textContent = repo.description;
            li.appendChild(desc);
        }

        const meta = document.createElement('div');
        meta.className = 'gh-repo-meta';
        const parts = [];
        if (repo.language) parts.push(repo.language);
        if (repo.defaultBranch) parts.push('branch: ' + repo.defaultBranch);
        if (repo.stars > 0) parts.push('★ ' + repo.stars);
        if (repo.updatedAt) parts.push('Cập nhật: ' + new Date(repo.updatedAt).toLocaleDateString('vi-VN'));
        for (const text of parts) {
            const span = document.createElement('span');
            span.textContent = text;
            meta.appendChild(span);
        }
        li.appendChild(meta);
        listEl.appendChild(li);
    }
}


/**
 * Làm gì: Quay từ trang chi tiết về danh sách kho GitHub.
 * Cách làm:
 * 1. Dọn các màn hình con và thông tin kho đang chọn.
 * 2. Hiện lại danh sách cùng các thao tác dành cho tài khoản.
 * 3. Giữ bố cục thanh bên đúng với vùng làm việc đang mở.
 * Dùng đến:
 * - frontend/public/github/branches/manage-branches.js: hiển thị danh sách nhánh và xử lý thao tác tạo, gộp, đổi tên hoặc xóa nhánh GitHub.
 * - frontend/public/github/collaborators/manage-collaborators.js: hiển thị người cộng tác, lời mời và các thao tác quản lý quyền trong kho GitHub.
 * - frontend/public/github/discovery/find-github.js: gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * - frontend/public/github/forks/create-fork.js: hướng dẫn tạo bản sao kho GitHub của người khác và mở kho mới khi đã sẵn sàng.
 * - frontend/public/github/history/read-history.js: hiển thị lịch sử GitHub theo trang, nhánh, người tạo và khoảng thời gian được chọn.
 * - frontend/public/github/issues/issue-view.js: quản lý danh sách công việc GitHub và chuyển giữa màn hình danh sách, chỉnh sửa và chi tiết.
 * - frontend/public/github/push/push-commits.js: cho người dùng xem trước, chọn tệp và theo dõi việc gửi bản lưu lên GitHub.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function showGitHubReposList() {
    if (typeof resetGitHubFork === 'function') resetGitHubFork();
    if (typeof syncGitHubRepoActions === 'function') syncGitHubRepoActions(null);
    if (typeof closeGitHubSuggestions === 'function') closeGitHubSuggestions();
    if(typeof resetGitHubCollaborators==='function')resetGitHubCollaborators();
    $('github-manage-btn').disabled=true;
    if(typeof resetGitHubHistory==='function')resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    $('github-issue-btn').disabled = true;
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    $('github-branch-btn').disabled = true;
    $('gh-push-panel').hidden = true;
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    $('github-account-actions').hidden = false;
    $('github-repo-actions').hidden = true;
    $('gh-create-panel').hidden = true;
    ghActiveRepo = null;
    ghDetailSeq++;
    $('gh-repo-detail').hidden = true;
    $('gh-repos-panel').hidden = false;
}


/**
 * Làm gì: Đọc danh sách kho của tài khoản GitHub đang.
 * Cách làm:
 * 1. Chỉ tải khi đã đăng nhập và chưa có dữ liệu phù hợp, trừ khi yêu cầu làm mới.
 * 2. Ghi nhận lượt tải và hỏi phần xử lý lấy danh sách.
 * 3. Chỉ hiển thị lượt còn hiệu lực; nếu lỗi thì hiện thông báo có thể thử lại.
 * Dùng đến:
 * - frontend/public/github/discovery/find-github.js: gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Repositories/RepositoriesController.php: nhận yêu cầu liệt kê hoặc tạo kho GitHub cùng các lựa chọn cần thiết.
 */
async function loadGitHubRepos(force = false) {
    if (ghAuthenticated && ghProfile) return loadGitHubProfile(ghProfile.login);
    if (!ghAuthenticated) {
        ghRepos = [];
        ghReposLoaded = false;
        hideMsg($('gh-repos-error'));
        renderGitHubRepos();
        return;
    }
    if (ghReposLoaded && !force) {
        renderGitHubRepos();
        return;
    }

    const seq = ++ghReposSeq;
    hideMsg($('gh-repos-error'));
    const summaryEl = $('gh-repos-summary');
    if (summaryEl) summaryEl.textContent = 'Đang tải danh sách repository từ GitHub…';
    const refreshBtn = $('gh-repos-refresh');
    if (refreshBtn) refreshBtn.disabled = true;

    try {
        const { repos } = await api('/api/github/repos');
        if (seq !== ghReposSeq) return;
        ghRepos = Array.isArray(repos) ? repos : [];
        ghReposLoaded = true;
        renderGitHubRepos();
    } catch (err) {
        if (seq !== ghReposSeq) return;
        ghRepos = [];
        ghReposLoaded = false;
        $('gh-repos-list').hidden = true;
        $('gh-repos-empty').hidden = true;
        if (summaryEl) summaryEl.textContent = 'Không tải được danh sách repository.';
        showMsg($('gh-repos-error'), err.message, true);
    } finally {
        if (refreshBtn && seq === ghReposSeq) refreshBtn.disabled = !ghAuthenticated;
    }
}
