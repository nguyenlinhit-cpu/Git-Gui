/**
 * Làm gì: Gợi ý kho và tài khoản GitHub khi tìm kiếm, đồng thời mở đúng kết quả được chọn.
 * Dùng đến:
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Discovery/DiscoveryController.php: nhận yêu cầu tìm kho, tìm tài khoản và xem trang cá nhân GitHub.
 */
'use strict';



// Bộ hẹn giờ trễ (debounce 600ms) tránh gọi API tìm kiếm liên tục sau từng phím gõ.
let ghSearchTimer = null;
// Số thứ tự yêu cầu tìm kiếm để bỏ qua kết quả cũ trả về muộn.
let ghSearchSeq = 0;
// Danh sách các mục gợi ý hiện đang hiển thị trong popup tìm kiếm.
let ghSearchOptions = [];
// Chỉ số của mục gợi ý đang được tô sáng bằng bàn phím (-1 là chưa chọn mục nào).
let ghSearchSelected = -1;
// Bộ nhớ đệm lưu tối đa 10 kết quả tìm kiếm gần nhất theo từ khóa (Map giữ thứ tự chèn).
const ghSearchCache = new Map();

/**
 * Làm gì: Đóng bảng gợi ý tìm kiếm và bỏ dòng đang chọn.
 * Cách làm:
 * 1. Ẩn bảng kết quả và đặt lại vị trí chọn.
 * 2. Cập nhật trạng thái ô tìm để bàn phím không trỏ vào gợi ý đã đóng.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function closeGitHubSuggestions() {
    clearTimeout(ghSearchTimer);
    ghSearchSeq++;
    ghSearchOptions = [];
    ghSearchSelected = -1;
    $('gh-discovery-popup').hidden = true;
    $('gh-repos-filter').setAttribute('aria-expanded', 'false');
    $('gh-repos-filter').removeAttribute('aria-activedescendant');
}

/**
 * Làm gì: Bật hoặc khóa ô tìm kiếm và nút tìm kiếm GitHub tùy theo trạng thái đã đăng nhập hay chưa.
 */
function syncGitHubDiscovery() {
    $('gh-repos-filter').disabled = !ghAuthenticated;
    $('gh-discovery-submit').disabled = !ghAuthenticated;
}

/**
 * Làm gì: Xóa kết quả tìm kiếm và tài khoản của lần xem trước.
 * Cách làm:
 * 1. Làm mất hiệu lực các yêu cầu cũ.
 * 2. Dọn gợi ý, thông tin tài khoản và các lựa chọn tìm kiếm.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function resetGitHubDiscovery() {
    closeGitHubSuggestions();
    ghSearchCache.clear();
    ghReposSeq++;
    ghProfile = null;
    $('gh-profile').hidden = true;
    $('gh-profile').replaceChildren();
    $('gh-profile-back').hidden = true;
    $('gh-profile-more').hidden = true;
    $('gh-repos-title').textContent = 'Repository GitHub của bạn';
    $('gh-repos-filter').value = '';
    syncGitHubDiscovery();
}

/**
 * Làm gì: Hiển thị thông tin công khai của tài khoản GitHub.
 * Cách làm:
 * 1. Dựng ảnh, tên và các thông tin mô tả có sẵn.
 * 2. Hiện các liên kết phù hợp và điều chỉnh nút quay về kho của mình.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function renderGitHubProfile(user) {
    const box = $('gh-profile');
    box.replaceChildren();
    const avatar = document.createElement('img');
    avatar.className = 'gh-profile-avatar';
    avatar.alt = '';
    if (/^https:\/\//i.test(user.avatarUrl)) {
        avatar.src = user.avatarUrl;
        avatar.addEventListener('error', () => { avatar.hidden = true; }, { once: true });
        box.appendChild(avatar);
    }
    const info = document.createElement('div');
    const name = document.createElement('h2');
    name.textContent = user.name || user.login;
    const login = document.createElement('div');
    login.className = 'muted';
    login.textContent = '@' + user.login + (user.type === 'Organization' ? ' · Tổ chức' : '');
    info.append(name, login);
    if (user.bio) { const bio = document.createElement('p'); bio.textContent = user.bio; info.appendChild(bio); }
    const meta = document.createElement('p');
    meta.className = 'muted';
    meta.textContent = [user.company, user.location, user.email, `${user.publicRepos} repo công khai`, `${user.followers} người theo dõi`].filter(Boolean).join(' · ');
    info.appendChild(meta);
    box.appendChild(info);
    box.hidden = false;
}

/**
 * Làm gì: Tải thông tin tài khoản và các kho của tài khoản đó.
 * Cách làm:
 * 1. Ghi nhận tài khoản cần xem và gửi yêu cầu lấy hồ sơ.
 * 2. Bỏ kết quả đã cũ rồi hiển thị hồ sơ, danh sách kho hoặc lỗi.
 * Dùng đến:
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Discovery/DiscoveryController.php: nhận yêu cầu tìm kho, tìm tài khoản và xem trang cá nhân GitHub.
 */
async function loadGitHubProfile(login, append = false) {
    if (!ghAuthenticated || (append && (!ghProfile || ghProfile.busy || !ghProfile.nextPage))) return;
    closeGitHubSuggestions();
    if (!append) {
        showGitHubReposList();
        ghProfile = { login, nextPage: null, busy: false };
        ghRepos = [];
        ghReposLoaded = false;
        $('gh-profile').hidden = true;
        $('gh-repos-filter').value = '';
        $('gh-repos-visibility').value = 'all';
        $('gh-repos-title').textContent = 'Repository của @' + login;
        $('gh-profile-back').hidden = false;
        renderGitHubRepos();
    }
    const profile = ghProfile;
    const page = append ? profile.nextPage : 1;
    const seq = ++ghReposSeq;
    profile.busy = true;
    hideMsg($('gh-repos-error'));
    $('gh-repos-refresh').disabled = true;
    $('gh-profile-more').disabled = true;
    if (!append) {
        $('gh-repos-empty').hidden = true;
        $('gh-profile-more').hidden = true;
        $('gh-repos-summary').textContent = 'Đang tải tài khoản và repository…';
    }
    try {
        const data = await api('/api/github/profile?' + new URLSearchParams({ login, page }));
        if (seq !== ghReposSeq || profile !== ghProfile || !ghAuthenticated) return;
        profile.login = data.user.login;
        profile.nextPage = data.nextPage;
        const repos = append ? [...ghRepos, ...data.repos] : data.repos;
        // Dùng Map theo fullName viết thường để chống trùng repository giữa các trang khi GitHub thay đổi thứ tự.
        ghRepos = [...new Map(repos.map(repo => [repo.fullName.toLowerCase(), repo])).values()];
        renderGitHubProfile(data.user);
        renderGitHubRepos();
        $('gh-repos-title').textContent = 'Repository của @' + data.user.login;
        $('gh-profile-more').hidden = !profile.nextPage;
    } catch (error) {
        if (seq !== ghReposSeq || profile !== ghProfile) return;
        showMsg($('gh-repos-error'), error.message, true);
        if (!append) $('gh-repos-summary').textContent = 'Không tải được tài khoản. Bấm Tải lại để thử lại.';
    } finally {
        profile.busy = false;
        if (seq === ghReposSeq && profile === ghProfile) {
            $('gh-repos-refresh').disabled = !ghAuthenticated;
            $('gh-profile-more').disabled = false;
        }
    }
}

/**
 * Làm gì: Mở mục gợi ý mà người dùng vừa chọn (mở hồ sơ nếu là tài khoản/tổ chức, hoặc mở thẳng màn hình chi tiết nếu là kho).
 * Cách làm:
 * 1. Đóng popup gợi ý, xóa trắng ô tìm kiếm và vẽ lại danh sách hiện tại.
 * 2. Nếu kind === 'user' thì mở hồ sơ tài khoản đó; ngược lại tách owner/repo.
 * Dùng đến:
 * - frontend/public/github/repositories/list-repositories.js: hiển thị các kho GitHub của tài khoản hoặc trang cá nhân đang xem.
 * - frontend/public/github/repository/open-repository.js: đọc và hiển thị kho GitHub cùng thư mục, nhánh và quyền thao tác đang có.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function openGitHubSuggestion(option) {
    closeGitHubSuggestions();
    $('gh-repos-filter').value = '';
    renderGitHubRepos();
    if (option.kind === 'user') return loadGitHubProfile(option.login);
    const [owner, repo] = option.fullName.split('/');
    return openGitHubRepo(owner, repo, option.defaultBranch || null, '');
}

/**
 * Làm gì: Đánh dấu một gợi ý để người dùng chọn bằng bàn phím.
 * Cách làm:
 * 1. Giới hạn vị trí trong danh sách gợi ý hiện tại.
 * 2. Cập nhật hàng nổi bật và thông tin lựa chọn của ô tìm kiếm.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function highlightGitHubSuggestion(index) {
    ghSearchSelected = index;
    const options = $('gh-discovery-options').children;
    for (let i = 0; i < options.length; i++) options[i].setAttribute('aria-selected', String(i === index));
    if (index >= 0) {
        $('gh-repos-filter').setAttribute('aria-activedescendant', options[index].id);
        options[index].scrollIntoView({ block: 'nearest' });
    } else $('gh-repos-filter').removeAttribute('aria-activedescendant');
}

/**
 * Làm gì: Tìm kho hoặc tài khoản GitHub theo nội dung người dùng nhập.
 * Cách làm:
 * 1. Đọc nội dung tìm kiếm và chuẩn bị yêu cầu tương ứng.
 * 2. Gửi yêu cầu, bỏ phản hồi cũ rồi hiện kết quả hoặc lỗi.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Discovery/DiscoveryController.php: nhận yêu cầu tìm kho, tìm tài khoản và xem trang cá nhân GitHub.
 */
async function searchGitHub(submit = false) {
    clearTimeout(ghSearchTimer);
    const query = $('gh-repos-filter').value.trim();
    if (!ghAuthenticated || !query || (!submit && query.length < 2)) { closeGitHubSuggestions(); return; }
    const seq = ++ghSearchSeq;
    ghSearchOptions = [];
    ghSearchSelected = -1;
    $('gh-discovery-options').replaceChildren();
    $('gh-discovery-status').textContent = 'Đang tìm trên GitHub…';
    $('gh-discovery-popup').hidden = false;
    $('gh-repos-filter').setAttribute('aria-expanded', 'true');
    $('gh-repos-filter').removeAttribute('aria-activedescendant');
    try {
        let data = ghSearchCache.get(query);
        if (!data) {
            data = await api('/api/github/discover?' + new URLSearchParams({ q: query }));
            if (seq !== ghSearchSeq || !ghAuthenticated) return;
            // Giới hạn bộ nhớ đệm tối đa 10 từ khóa gần nhất, xóa mục cũ nhất trước.
            if (ghSearchCache.size >= 10) ghSearchCache.delete(ghSearchCache.keys().next().value);
            ghSearchCache.set(query, data);
        }
        if (seq !== ghSearchSeq || query !== $('gh-repos-filter').value.trim() || !ghAuthenticated) return;
        const users = data.users.map(user => ({ ...user, kind: 'user' }));
        const repos = data.repos.map(repo => ({ ...repo, kind: 'repo' }));
        const exactUsers = users.filter(user => user.login.toLowerCase() === query.toLowerCase());
        ghSearchOptions = [...exactUsers, ...repos, ...users.filter(user => !exactUsers.includes(user))];
        // Khi người dùng nhấn Enter/Tìm: mở ngay nếu tìm ra đúng một đích rõ ràng không gây nhầm lẫn.
        if (submit && ghSearchOptions.length) {
            if (data.target) return openGitHubSuggestion(ghSearchOptions[0]);
            const exactRepos = repos.filter(repo => repo.name.toLowerCase() === query.toLowerCase());
            if (exactUsers.length && !exactRepos.length) return openGitHubSuggestion(exactUsers[0]);
            if (!exactUsers.length && exactRepos.length === 1) return openGitHubSuggestion(exactRepos[0]);
            if (ghSearchOptions.length === 1) return openGitHubSuggestion(ghSearchOptions[0]);
        }
        $('gh-discovery-status').textContent = ghSearchOptions.length
            ? (data.incomplete ? 'Kết quả chưa đầy đủ. Chọn gợi ý hoặc nhập owner/repo.' : 'Chọn repository hoặc tài khoản để mở')
            : 'Không tìm thấy. Thử username hoặc owner/repo chính xác.';
        ghSearchOptions.forEach((option, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.id = 'gh-discovery-option-' + index;
            button.className = 'gh-discovery-option';
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', 'false');
            button.tabIndex = -1;
            const kind = document.createElement('span');
            kind.className = 'gh-repo-badge';
            kind.textContent = option.kind === 'repo' ? 'Repo' : (option.type === 'Organization' ? 'Tổ chức' : 'Tài khoản');
            const text = document.createElement('span');
            text.textContent = option.kind === 'repo' ? option.fullName : '@' + option.login;
            button.append(kind, text);
            if (option.kind === 'repo' && option.description) {
                const description = document.createElement('small');
                description.textContent = option.description;
                button.appendChild(description);
            }
            button.addEventListener('click', () => openGitHubSuggestion(option));
            $('gh-discovery-options').appendChild(button);
        });
    } catch (error) {
        if (seq !== ghSearchSeq) return;
        $('gh-discovery-status').textContent = error.message;
    }
}

/**
 * Chức năng: Lọc danh sách repository hiện có ngay khi gõ và hẹn tìm kiếm mở rộng trên GitHub sau 600ms ngừng gõ.
 * Đầu vào / Đầu ra: Lắng nghe sự kiện `input` trên `#gh-repos-filter`.
 * Gọi đến đâu: Gọi `closeGitHubSuggestions()`, `renderGitHubRepos()` và `searchGitHub()`.
 * Cách hoạt động:
 *   - Bước 1: Đóng popup cũ và lọc danh sách repo tại chỗ ngay lập tức.
 *   - Bước 2: Hẹn 600ms sau mới gọi `searchGitHub()` để tránh spam API GitHub.
 */
$('gh-repos-filter').addEventListener('input', () => {
    closeGitHubSuggestions();
    renderGitHubRepos();
    ghSearchTimer = setTimeout(() => searchGitHub(), 600);
});

/**
 * Chức năng: Điều khiển popup gợi ý tìm kiếm bằng bàn phím (Escape/Tab để đóng, Lên/Xuống để di chuyển vòng tròn, Enter để mở mục đang chọn).
 * Đầu vào / Đầu ra: Lắng nghe sự kiện `keydown` trên `#gh-repos-filter`.
 * Gọi đến đâu: Gọi `closeGitHubSuggestions()`, `openGitHubSuggestion()`, `highlightGitHubSuggestion()`.
 * Cách hoạt động:
 *   - Bước 1: Escape hoặc Tab -> đóng popup gợi ý.
 *   - Bước 2: Enter khi đã chọn 1 mục gợi ý -> mở ngay mục đó.
 *   - Bước 3: ArrowDown / ArrowUp -> tính chỉ số kế tiếp theo vòng tròn và tô sáng mục tương ứng.
 */
$('gh-repos-filter').addEventListener('keydown', event => {
    if (event.key === 'Escape') { closeGitHubSuggestions(); return; }
    if (event.key === 'Tab') { closeGitHubSuggestions(); return; }
    if (event.key === 'Enter' && ghSearchSelected >= 0 && ghSearchOptions[ghSearchSelected]) {
        event.preventDefault();
        openGitHubSuggestion(ghSearchOptions[ghSearchSelected]);
    } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && ghSearchOptions.length) {
        event.preventDefault();
        const direction = event.key === 'ArrowDown' ? 1 : -1;
        highlightGitHubSuggestion((ghSearchSelected + direction + ghSearchOptions.length) % ghSearchOptions.length);
    }
});
// Gửi form tìm kiếm (nhấn Enter hoặc nút Tìm): gọi searchGitHub(true) để tìm và mở ngay nếu khớp duy nhất.
$('gh-discovery-form').addEventListener('submit', event => { event.preventDefault(); searchGitHub(true); });
// Bấm chuột ra ngoài khung tìm kiếm: đóng popup gợi ý.
document.addEventListener('click', event => { if (!$('gh-discovery-form').contains(event.target)) closeGitHubSuggestions(); });
// Nút "Xem thêm" ở cuối danh sách repo của hồ sơ người khác: tải nối tiếp trang kế.
$('gh-profile-more').addEventListener('click', () => { if (ghProfile) loadGitHubProfile(ghProfile.login, true); });

/**
 * Chức năng: Thoát chế độ xem hồ sơ người dùng khác và tải lại danh sách repository của chính mình.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-profile-back`.
 * Gọi đến đâu: Gọi `resetGitHubDiscovery()`, `showGitHubReposList()` và `loadGitHubRepos(true)`.
 * Cách hoạt động:
 *   - Bước 1: Dọn sạch trạng thái hồ sơ đang xem và xóa danh sách `ghRepos`.
 *   - Bước 2: Hiển thị lại màn hình danh sách repo và ép tải lại repository của tài khoản đang đăng nhập.
 */
$('gh-profile-back').addEventListener('click', () => {
    resetGitHubDiscovery();
    ghRepos = [];
    ghReposLoaded = false;
    showGitHubReposList();
    loadGitHubRepos(true);
});
// Đồng bộ trạng thái bật/tắt ban đầu của thanh tìm kiếm ngay khi nạp script.
syncGitHubDiscovery();
