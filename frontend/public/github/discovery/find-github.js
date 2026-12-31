'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (discovery/find-github.js)
 * ============================================================================
 * - Biến ô lọc repository (`#gh-repos-filter`) thành thanh tìm kiếm thông minh
 *   trên toàn bộ GitHub: vừa lọc danh sách repo hiện tại, vừa gợi ý tài khoản
 *   (`@username`), tổ chức và kho lưu trữ công khai (`owner/repo`) từ khắp
 *   GitHub, đồng thời cho phép mở xem hồ sơ (profile) và phân trang danh sách
 *   repo công khai của bất kỳ tài khoản/tổ chức nào.
 * - Hình dung đơn giản: Giống thanh tìm kiếm trên đỉnh trang GitHub có bảng
 *   gợi ý thả xuống khi gõ, có bộ nhớ đệm (cache) 10 từ khóa gần nhất để tìm
 *   lại tức thì, và có nút "Xem thêm" để tải tiếp các trang repo của người khác.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `manage-github.js`: `closeGitHubSuggestions()`,
 *   `syncGitHubDiscovery()`, `resetGitHubDiscovery()`, `loadGitHubProfile()`.
 * - Gọi lại các hàm và biến toàn cục trong `manage-github.js`:
 *   `showGitHubReposList()`, `renderGitHubRepos()`, `openGitHubRepo()`,
 *   `loadGitHubRepos()`, `ghAuthenticated`, `ghProfile`, `ghRepos`,
 *   `ghReposLoaded`, `ghReposSeq`.
 * - Gọi API backend:
 *   + `GET /api/github/discover?q=...` để tìm tài khoản và repository trên GitHub.
 *   + `GET /api/github/profile?login=...&page=...` để tải hồ sơ và từng trang repo công khai của một tài khoản.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khi người dùng gõ vào `#gh-repos-filter`, lọc danh sách hiện có ngay lập
 *    tức và chờ 600ms (debounce) rồi gọi `searchGitHub()` để hiển thị popup gợi ý.
 * 2. Người dùng có thể dùng phím mũi tên Lên/Xuống + Enter hoặc bấm chuột chọn
 *    một gợi ý -> nếu là repo thì mở thẳng chi tiết repo, nếu là tài khoản thì
 *    gọi `loadGitHubProfile()` để xem thông tin hồ sơ và các repo công khai.
 * 3. Khi bấm "Quay lại repo của tôi" (`#gh-profile-back`), xóa chế độ xem hồ sơ
 *    và tải lại danh sách repository của chính người dùng.
 * ============================================================================
 */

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
 * Chức năng: Đóng popup gợi ý tìm kiếm GitHub, hủy hẹn giờ đang chờ và xóa trạng thái lựa chọn bàn phím.
 * Đầu vào / Đầu ra: Không nhận tham số; ẩn `#gh-discovery-popup` và cập nhật thuộc tính ARIA trên `#gh-repos-filter`.
 * Gọi đến đâu: Dùng `clearTimeout()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Hủy hẹn giờ tìm kiếm, tăng `ghSearchSeq` để hủy phản hồi mạng đang bay.
 *   - Bước 2: Xóa mảng `ghSearchOptions`, đặt `ghSearchSelected = -1`, ẩn popup và xóa `aria-activedescendant`.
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
 * Chức năng: Bật hoặc khóa ô tìm kiếm và nút tìm kiếm GitHub tùy theo trạng thái đã đăng nhập hay chưa.
 * Đầu vào / Đầu ra: Không có tham số; cập nhật thuộc tính `disabled` của `#gh-repos-filter` và `#gh-discovery-submit`.
 * Gọi đến đâu: Đọc biến toàn cục `ghAuthenticated` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Khóa cả ô nhập lẫn nút tìm khi `!ghAuthenticated`, mở lại khi đã đăng nhập.
 */
function syncGitHubDiscovery() {
    $('gh-repos-filter').disabled = !ghAuthenticated;
    $('gh-discovery-submit').disabled = !ghAuthenticated;
}

/**
 * Chức năng: Đặt lại toàn bộ tính năng khám phá/tìm kiếm GitHub (đóng popup, xóa cache, thoát chế độ xem hồ sơ người khác và khôi phục tiêu đề mặc định).
 * Đầu vào / Đầu ra: Không nhận tham số; xóa `ghProfile`, xóa cache tìm kiếm và khôi phục giao diện danh sách repo của bản thân.
 * Gọi đến đâu: Gọi `closeGitHubSuggestions()`, `syncGitHubDiscovery()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Đóng popup gợi ý, xóa bộ nhớ đệm `ghSearchCache` và tăng `ghReposSeq` để hủy request hồ sơ cũ.
 *   - Bước 2: Đặt `ghProfile = null`, ẩn thẻ hồ sơ, nút quay lại, nút xem thêm và đặt lại tiêu đề + ô tìm kiếm.
 *   - Bước 3: Gọi `syncGitHubDiscovery()` để đồng bộ trạng thái khóa/mở.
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
 * Chức năng: Vẽ thẻ hồ sơ thông tin (ảnh đại diện, tên, `@login`, tiểu sử, công ty, vị trí, số repo công khai, người theo dõi) của tài khoản/tổ chức đang xem.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `user` (đối tượng thông tin người dùng/tổ chức từ API `/api/github/profile`).
 *   - Đầu ra: Dựng DOM bên trong `#gh-profile` và hiển thị thẻ này.
 * Gọi đến đâu: Thao tác DOM chuẩn qua `document.createElement()` và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Xóa nội dung cũ trong `#gh-profile`.
 *   - Bước 2: Nếu `avatarUrl` là đường dẫn `https://` hợp lệ thì thêm ảnh đại diện (tự ẩn nếu tải ảnh bị lỗi).
 *   - Bước 3: Lần lượt tạo tên hiển thị, `@login` (kèm nhãn Tổ chức nếu là Organization), tiểu sử (nếu có) và dòng thông số phụ rồi hiện `#gh-profile`.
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
 * Chức năng: Tải hồ sơ và danh sách repository công khai của một tài khoản/tổ chức GitHub (hỗ trợ tải trang đầu hoặc nối thêm các trang tiếp theo).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `login` (tên đăng nhập GitHub cần xem), `append` (boolean — `false` để mở mới từ trang 1, `true` để tải trang kế tiếp).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật `ghProfile`, `ghRepos`, vẽ thẻ hồ sơ và danh sách repository.
 * Gọi đến đâu: Gọi API `GET /api/github/profile` qua `api()`, gọi `closeGitHubSuggestions()`, `showGitHubReposList()`, `renderGitHubProfile()`, `renderGitHubRepos()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra đã đăng nhập; nếu là tải thêm (`append`) thì đảm bảo còn trang kế (`nextPage`) và không đang bận.
 *   - Bước 2: Nếu mở hồ sơ mới (`!append`), quay về màn hình danh sách repo, khởi tạo `ghProfile`, xóa sạch `ghRepos`, đổi tiêu đề và hiện nút "Quay lại".
 *   - Bước 3: Tăng `ghReposSeq`, khóa nút tải lại/xem thêm rồi gọi `/api/github/profile?login=...&page=...`.
 *   - Bước 4: Kiểm tra kết quả còn khớp phiên `seq` và `ghProfile`, gộp danh sách repo và loại bỏ trùng lặp theo `fullName` bằng `Map`.
 *   - Bước 5: Vẽ thẻ hồ sơ, vẽ danh sách repo, chỉ hiện nút "Xem thêm" nếu vẫn còn `nextPage`; nếu lỗi thì hiện thông báo lỗi.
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
 * Chức năng: Mở mục gợi ý mà người dùng vừa chọn (mở hồ sơ nếu là tài khoản/tổ chức, hoặc mở thẳng màn hình chi tiết nếu là repository).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `option` (mục gợi ý có `kind: 'user' | 'repo'`, `login` hoặc `fullName` + `defaultBranch`).
 *   - Đầu ra: Trả về Promise từ `loadGitHubProfile()` hoặc `openGitHubRepo()`.
 * Gọi đến đâu: Gọi `closeGitHubSuggestions()`, `renderGitHubRepos()`, `loadGitHubProfile()`, `openGitHubRepo()`.
 * Cách hoạt động:
 *   - Bước 1: Đóng popup gợi ý, xóa trắng ô tìm kiếm và vẽ lại danh sách hiện tại.
 *   - Bước 2: Nếu `kind === 'user'` thì mở hồ sơ tài khoản đó; ngược lại tách `owner/repo` và gọi `openGitHubRepo()`.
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
 * Chức năng: Tô sáng một mục gợi ý theo vị trí `index` khi người dùng di chuyển bằng phím mũi tên Lên/Xuống.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `index` (chỉ số của gợi ý cần chọn, hoặc `-1` để bỏ chọn).
 *   - Đầu ra: Cập nhật `ghSearchSelected`, `aria-selected`, `aria-activedescendant` và cuộn mục đó vào vùng nhìn thấy.
 * Gọi đến đâu: Thao tác DOM qua `$()` và `scrollIntoView()`.
 * Cách hoạt động:
 *   - Bước 1: Cập nhật `ghSearchSelected` và đặt `aria-selected="true"` cho đúng mục tại `index`.
 *   - Bước 2: Nếu `index >= 0`, gắn `aria-activedescendant` cho ô tìm kiếm và cuộn mượt tới mục đang chọn; ngược lại gỡ thuộc tính này.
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
 * Chức năng: Gửi truy vấn tìm tài khoản và repository trên toàn GitHub (có bộ nhớ đệm 10 từ khóa) rồi vẽ danh sách gợi ý hoặc mở thẳng kết quả khớp duy nhất khi bấm Submit.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `submit` (boolean — `false` khi đang gõ tự động gợi ý, `true` khi người dùng nhấn Enter/nút Tìm).
 *   - Đầu ra: Promise hoàn tất sau khi hiển thị danh sách gợi ý trong `#gh-discovery-popup` (hoặc điều hướng thẳng tới mục khớp chính xác).
 * Gọi đến đâu: Gọi API `GET /api/github/discover` qua `api()`, gọi `closeGitHubSuggestions()`, `openGitHubSuggestion()`.
 * Cách hoạt động:
 *   - Bước 1: Hủy bộ hẹn giờ cũ; đóng popup nếu chưa đăng nhập, từ khóa trống hoặc đang gõ tự động mà ngắn hơn 2 ký tự.
 *   - Bước 2: Tăng `ghSearchSeq`, hiện trạng thái "Đang tìm trên GitHub…".
 *   - Bước 3: Tra bộ nhớ đệm `ghSearchCache`; nếu chưa có thì gọi `/api/github/discover?q=...` và lưu vào cache (giới hạn 10 mục theo cơ chế FIFO).
 *   - Bước 4: Sắp xếp ưu tiên kết quả: tài khoản khớp tên chính xác -> các repository -> các tài khoản còn lại.
 *   - Bước 5: Nếu người dùng bấm Submit (`submit = true`) và có đúng 1 đích khớp rõ ràng (`data.target`, hoặc khớp duy nhất user/repo) thì mở thẳng luôn không cần chọn lại.
 *   - Bước 6: Dựng các nút gợi ý (kèm huy hiệu Repo / Tổ chức / Tài khoản và mô tả ngắn) trong `#gh-discovery-options`; nếu lỗi thì hiển thị thông báo lỗi.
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
