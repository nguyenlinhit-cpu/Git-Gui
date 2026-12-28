'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (manage-github.js)
 * ============================================================================
 * - Là "bộ não trung tâm" điều phối toàn bộ khu vực làm việc với GitHub trong
 *   ứng dụng Git GUI: đăng nhập/đăng xuất tài khoản GitHub (qua Device Flow
 *   bằng mã trình duyệt hoặc bằng Personal Access Token), hiển thị và lọc danh
 *   sách repository, duyệt cây thư mục/xem nội dung mã nguồn từng tệp trên
 *   GitHub, clone nhánh về máy và tải gói mã nguồn `.zip`.
 * - Hình dung đơn giản: File này giống như "sảnh chính" của khu vực GitHub —
 *   nó lo việc kiểm tra vé vào cửa (đăng nhập), mở danh sách các dự án, cho
 *   xem chi tiết từng dự án và làm cầu nối để mở các phòng chức năng khác
 *   (nhánh, cộng tác viên, lịch sử commit, issues, push, fork, tìm kiếm).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ ứng dụng chính khi mở tab GitHub (`loadGitHubStatus()`) và được
 *   mọi module GitHub con gọi lại (`openGitHubRepo`, `showGitHubReposList`,
 *   `loadGitHubRepos`, `renderGitHubRepos`, biến toàn cục `ghAuthenticated`,
 *   `ghActiveRepo`, `ghRepos`, `ghProfile`, `ghReposSeq`).
 * - Gọi tới các module GitHub con (nếu đã nạp): `syncGitHubBranchPickers()`,
 *   `renderGitHubDocuments()`, `syncGitHubRepoActions()`, `resetGitHubFork()`,
 *   `closeGitHubSuggestions()`, `syncGitHubDiscovery()`, `resetGitHubDiscovery()`,
 *   `loadGitHubProfile()`, `resetGitHubCollaborators()`, `resetGitHubHistory()`,
 *   `resetGitHubIssues()`, `resetGitHubBranches()`, `resetGitHubPush()`,
 *   `refreshGitHubPushStatus()`.
 * - Gọi tới các hàm dùng chung của ứng dụng: `api()`, `$()`, `showMsg()`,
 *   `hideMsg()`, `setStatus()`, `loadIdentity()`, `loadCommitState()`,
 *   `switchSideTab()`, `loadCheck()`, `fileIconCode()`, `highlightCodeLines()`.
 * - Gọi các API backend: `/api/github/status`, `/api/github/device/start`,
 *   `/api/github/device/poll`, `/api/github/device/cancel`, `/api/github/login`,
 *   `/api/github/logout`, `/api/github/repos`, `/api/github/repo`,
 *   `/api/github/file`, `/api/github/clone`, `/api/github/zip`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khởi tạo kiểm tra trạng thái đăng nhập qua `/api/github/status` -> cập nhật
 *    giao diện đã đăng nhập hay chưa (`renderGitHubState`).
 * 2. Nếu đăng nhập bằng trình duyệt (Device Flow): lấy mã xác nhận, chạy bộ đếm
 *    ngược mỗi giây và định kỳ hỏi lại server (`runDevicePoll`) cho tới khi người
 *    dùng xác nhận xong trên GitHub.
 * 3. Sau khi đăng nhập: tải danh sách repository (`loadGitHubRepos`), bấm vào
 *    một repo để mở chi tiết (`openGitHubRepo`) gồm cây tệp, commit mới nhất,
 *    README, ngôn ngữ lập trình, cộng tác viên và menu Code (Clone / Tải ZIP).
 * ============================================================================
 */

// Bộ hẹn giờ gọi lại /api/github/device/poll trong lúc chờ người dùng xác nhận đăng nhập trên trình duyệt.
let ghPollTimer = null;
// Bộ đếm mỗi 1 giây để cập nhật đồng hồ đếm ngược thời hạn mã Device Flow.
let ghCountdownTimer = null;
// Mốc thời gian (mili-giây) mà mã đăng nhập Device Flow sẽ hết hạn.
let ghPendingExpiresAt = 0;
// Khoảng nghỉ (giây) tối thiểu giữa hai lần hỏi server khi chờ đăng nhập Device Flow.
let ghPollIntervalSec = 5;
// Cờ báo người dùng đang mở ô chỉnh sửa OAuth Client ID thủ công.
let ghEditingClientId = false;
// Trạng thái toàn cục cho biết hiện đã đăng nhập tài khoản GitHub hay chưa.
let ghAuthenticated = false;
// Danh sách các repository đã tải về (của tài khoản hiện tại hoặc của hồ sơ đang xem).
let ghRepos = [];
// Cờ đánh dấu đã tải xong danh sách repository của chính tài khoản để tránh tải lặp không cần thiết.
let ghReposLoaded = false;
// Số thứ tự phiên tải danh sách repo, dùng để bỏ qua phản hồi mạng đến muộn (chống race condition).
let ghReposSeq = 0;
// Thông tin hồ sơ người dùng GitHub khác đang xem (nếu khác null, đang duyệt repo công khai của người đó).
let ghProfile = null;
// Thông tin chi tiết của repository đang mở trong màn hình chi tiết.
let ghActiveRepo = null; // { owner, repo, branch, path, cloneUrl, htmlUrl, entries }
// Số thứ tự phiên tải màn hình chi tiết repo/tệp để loại bỏ kết quả cũ khi bấm chuyển nhanh.
let ghDetailSeq = 0;

// Bảng màu mặc định của các ngôn ngữ lập trình phổ biến (dùng làm màu dự phòng cho thanh tỷ lệ ngôn ngữ).
const GH_LANG_COLORS = {
    PHP: '#4F5D95',
    JavaScript: '#f1e05a',
    TypeScript: '#3178c6',
    HTML: '#e34c26',
    CSS: '#563d7c',
    SCSS: '#c6538c',
    Nix: '#7e7eff',
    Dockerfile: '#384d54',
    Shell: '#89e051',
    Python: '#3572A5',
    Rust: '#dea584',
    Go: '#00ADD8',
    Java: '#b07219',
    'C#': '#178600',
    'C++': '#f34b7d',
    C: '#555555',
    Ruby: '#701516',
    Vue: '#41b883',
    Svelte: '#ff3e00',
    SQL: '#e38c00',
    PowerShell: '#012456',
};

/**
 * Chức năng: Dừng ngay toàn bộ bộ hẹn giờ kiểm tra đăng nhập (polling) và đồng hồ đếm ngược của Device Flow.
 * Đầu vào / Đầu ra: Không nhận tham số; hủy `ghPollTimer` và `ghCountdownTimer` rồi đặt cả hai về `null`.
 * Gọi đến đâu: Dùng `clearTimeout()` và `clearInterval()` của trình duyệt.
 * Cách hoạt động:
 *   - Bước 1: Nếu đang có hẹn giờ hỏi server (`ghPollTimer`), hủy nó và đặt về `null`.
 *   - Bước 2: Nếu đang có đồng hồ đếm ngược (`ghCountdownTimer`), dừng nó và đặt về `null`.
 */
function stopGitHubPolling() {
    if (ghPollTimer !== null) {
        clearTimeout(ghPollTimer);
        ghPollTimer = null;
    }
    if (ghCountdownTimer !== null) {
        clearInterval(ghCountdownTimer);
        ghCountdownTimer = null;
    }
}

/**
 * Chức năng: Tính số giây còn lại của mã xác nhận Device Flow và cập nhật dòng chữ đếm ngược trên màn hình.
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật nội dung văn bản của `#github-device-status`.
 * Gọi đến đâu: Đọc biến `ghPendingExpiresAt` và phần tử DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra phần tử trạng thái tồn tại và đã có mốc hết hạn chưa.
 *   - Bước 2: Tính số giây còn lại (`Math.max(0, ...)`), tách thành phút và giây định dạng 2 chữ số (`MM:SS`).
 *   - Bước 3: Nếu còn thời gian thì hiện "Đang chờ bạn xác nhận…", ngược lại báo mã đã hết hạn.
 */
function updateDeviceCountdown() {
    const statusEl = $('github-device-status');
    if (!statusEl || !ghPendingExpiresAt) return;
    const left = Math.max(0, Math.ceil((ghPendingExpiresAt - Date.now()) / 1000));
    const min = String(Math.floor(left / 60)).padStart(2, '0');
    const sec = String(left % 60).padStart(2, '0');
    statusEl.textContent = left > 0
        ? `Đang chờ bạn xác nhận trên trình duyệt… (còn ${min}:${sec})`
        : 'Mã xác nhận đã hết hạn.';
}

/**
 * Chức năng: Hiển thị hộp mã xác nhận đăng nhập qua trình duyệt (GitHub Device Flow) và bắt đầu đếm ngược + hỏi server định kỳ.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `device` (đối tượng do backend trả về gồm `userCode`, `verificationUri`, `interval`, `expiresAt`).
 *   - Đầu ra: Ẩn form khởi tạo, hiện hộp mã xác nhận, chạy đồng hồ đếm ngược và lên lịch gọi `runDevicePoll()`.
 * Gọi đến đâu: Gọi `updateDeviceCountdown()`, `scheduleDevicePoll()`, `setInterval()` và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Ẩn form bắt đầu, hiện hộp mã và điền mã `userCode`.
 *   - Bước 2: Kiểm tra an toàn URL xác nhận phải bắt đầu bằng `https://` (chống chèn đường dẫn độc hại), nếu không hợp lệ thì dùng link mặc định của GitHub.
 *   - Bước 3: Thiết lập chu kỳ hỏi tối thiểu 5 giây và mốc hết hạn (mặc định 15 phút nếu server không trả `expiresAt`).
 *   - Bước 4: Cập nhật đồng hồ ngay lập tức, chạy bộ đếm mỗi 1 giây và hẹn lịch gọi `runDevicePoll()`.
 */
function showPendingDevice(device) {
    $('github-device-form').hidden = true;
    $('github-device-box').hidden = false;
    $('github-device-code').textContent = device.userCode;
    const link = $('github-device-link');
    // Chỉ cho phép đường dẫn HTTPS để đảm bảo an toàn khi người dùng bấm mở trình duyệt.
    const safeUrl = /^https:\/\//i.test(device.verificationUri || '')
        ? device.verificationUri
        : 'https://github.com/login/device';
    link.href = safeUrl;

    ghPollIntervalSec = Math.max(5, Number(device.interval) || 5);
    ghPendingExpiresAt = device.expiresAt ? Date.parse(device.expiresAt) : (Date.now() + 900_000);
    updateDeviceCountdown();
    if (ghCountdownTimer !== null) clearInterval(ghCountdownTimer);
    ghCountdownTimer = setInterval(updateDeviceCountdown, 1000);
    scheduleDevicePoll(ghPollIntervalSec);
}

/**
 * Chức năng: Ẩn hộp mã xác nhận Device Flow, dừng mọi bộ hẹn giờ chờ đăng nhập và hiện lại form bắt đầu.
 * Đầu vào / Đầu ra: Không có tham số; dừng polling, đặt `ghPendingExpiresAt = 0` và chuyển lại giao diện form.
 * Gọi đến đâu: Gọi `stopGitHubPolling()` và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Dừng toàn bộ bộ đếm và polling đang chạy.
 *   - Bước 2: Xóa mốc hết hạn, ẩn `#github-device-box` và hiện `#github-device-form`.
 */
function hidePendingDevice() {
    stopGitHubPolling();
    ghPendingExpiresAt = 0;
    $('github-device-box').hidden = true;
    $('github-device-form').hidden = false;
}

/**
 * Chức năng: Lên lịch gọi kiểm tra trạng thái xác nhận Device Flow sau một khoảng trễ (tối thiểu 5 giây theo quy định của GitHub).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `delaySec` (số giây cần chờ trước lần hỏi tiếp theo).
 *   - Đầu ra: Thiết lập hẹn giờ mới vào `ghPollTimer`.
 * Gọi đến đâu: Hẹn giờ gọi `runDevicePoll()` bằng `setTimeout()`.
 * Cách hoạt động:
 *   - Bước 1: Hủy hẹn giờ cũ nếu còn tồn tại để tránh chạy song song nhiều vòng poll.
 *   - Bước 2: Đặt hẹn giờ mới tối thiểu `5 * 1000` mili-giây gọi `runDevicePoll`.
 */
function scheduleDevicePoll(delaySec) {
    if (ghPollTimer !== null) clearTimeout(ghPollTimer);
    ghPollTimer = setTimeout(runDevicePoll, Math.max(5, delaySec) * 1000);
}

/**
 * Chức năng: Gửi một lượt hỏi lên server xem người dùng đã hoàn tất xác nhận mã Device Flow trên trình duyệt hay chưa.
 * Đầu vào / Đầu ra: Không nhận tham số; nếu đã xác nhận thì hoàn tất đăng nhập trên giao diện, nếu chưa thì hẹn lần hỏi kế tiếp.
 * Gọi đến đâu: Gọi API `POST /api/github/device/poll` qua `api()`, gọi `hidePendingDevice()`, `renderGitHubState()`, `finishGitHubLoginUi()`, `scheduleDevicePoll()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Đặt `ghPollTimer = null`; nếu hộp mã đã bị đóng/hủy thì dừng ngay.
 *   - Bước 2: Gọi `/api/github/device/poll`.
 *   - Bước 3: Nếu `data.status === 'authorized'`, đóng hộp mã, cập nhật giao diện đã đăng nhập và chạy `finishGitHubLoginUi()`.
 *   - Bước 4: Nếu vẫn đang chờ, cập nhật khoảng nghỉ `interval` / mốc `expiresAt` (nếu GitHub yêu cầu chạy chậm lại) và lên lịch hỏi tiếp.
 *   - Bước 5: Nếu lỗi (hết hạn, từ chối, lỗi mạng), ẩn hộp mã và báo lỗi cho người dùng.
 */
async function runDevicePoll() {
    ghPollTimer = null;
    if ($('github-device-box').hidden) return;
    try {
        const data = await api('/api/github/device/poll', {});
        if (data.status === 'authorized' && data.github) {
            hidePendingDevice();
            renderGitHubState(data.github);
            await finishGitHubLoginUi(data.github);
            return;
        }
        ghPollIntervalSec = Math.max(5, Number(data.interval) || ghPollIntervalSec);
        if (data.expiresAt) ghPendingExpiresAt = Date.parse(data.expiresAt);
        scheduleDevicePoll(ghPollIntervalSec);
    } catch (err) {
        hidePendingDevice();
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    }
}

/**
 * Chức năng: Hoàn tất các việc sau khi đăng nhập GitHub thành công: hiển thị thông báo, đồng bộ danh tính Git cục bộ (nếu có) và tải danh sách repository.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `github` (dữ liệu phiên đăng nhập gồm `user`, `identitySynced`, `identityHint`).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật thông báo, làm mới thông tin Git cục bộ và tải danh sách repo GitHub.
 * Gọi đến đâu: Gọi `loadIdentity()`, `loadCommitState()`, `showMsg()`, `setStatus()` và `loadGitHubRepos(true)`.
 * Cách hoạt động:
 *   - Bước 1: Ghép câu thông báo chào mừng tài khoản `@login`.
 *   - Bước 2: Nếu backend đã tự động đồng bộ tên/email vào Git config, tải lại cấu hình danh tính và trạng thái commit (nếu đang mở repo trên máy); nếu có gợi ý thì nối thêm vào thông báo.
 *   - Bước 3: Hiện thông báo kết quả, cập nhật thanh trạng thái và ép tải lại danh sách repository từ GitHub.
 */
async function finishGitHubLoginUi(github) {
    let message = `Đã đăng nhập GitHub với tài khoản @${github.user.login}.`;
    if (github.identitySynced) {
        message += ' Đã đồng bộ tên và email vào Git config.';
        await loadIdentity().catch(() => {});
        if (repoCwd !== null) await loadCommitState().catch(() => {});
    } else if (github.identityHint) {
        message += '\n' + github.identityHint;
    }
    showMsg($('github-result'), message, false);
    setStatus('ok', `Đã đăng nhập GitHub (@${github.user.login}).`);
    await loadGitHubRepos(true);
}

/**
 * Chức năng: Vẽ danh sách các thẻ repository GitHub hiện có (có áp dụng bộ lọc từ khóa tìm kiếm và bộ lọc Public/Private).
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật `#gh-repos-list`, trạng thái rỗng `#gh-repos-empty` và dòng tóm tắt `#gh-repos-summary`.
 * Gọi đến đâu: Đọc `ghAuthenticated`, `ghRepos`, `ghProfile`; gắn sự kiện gọi `openGitHubRepo()` cho từng thẻ repo.
 * Cách hoạt động:
 *   - Bước 1: Đồng bộ trạng thái khóa/mở của nút làm mới, ô lọc và dropdown Public/Private theo trạng thái đăng nhập.
 *   - Bước 2: Nếu chưa đăng nhập, xóa danh sách và hiện hướng dẫn đăng nhập ở khung rỗng.
 *   - Bước 3: Lọc mảng `ghRepos` theo chế độ Public/Private và từ khóa (bỏ qua lọc nội bộ nếu người dùng đang gõ cú pháp tìm toàn GitHub có `/` hoặc `@`).
 *   - Bước 4: Cập nhật dòng tóm tắt số lượng; nếu danh sách sau lọc rỗng thì hiện thông báo phù hợp.
 *   - Bước 5: Tạo từng thẻ `<li>` gồm tên repo, huy hiệu Public/Private/Fork, mô tả và thông tin phụ (ngôn ngữ, nhánh mặc định, số sao, ngày cập nhật), bấm vào sẽ mở chi tiết repo.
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
 * Chức năng: Chuyển dung lượng tệp tính bằng byte sang chuỗi dễ đọc (B, KB, MB).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `size` (số byte của tệp).
 *   - Đầu ra: Chuỗi định dạng như `"512 B"`, `"12.4 KB"`, `"2.1 MB"`, hoặc chuỗi rỗng nếu `size` không hợp lệ / ≤ 0.
 * Gọi đến đâu: Chỉ dùng các hàm số học chuẩn của JavaScript (`Number.isFinite`, `toFixed`).
 * Cách hoạt động:
 *   - Bước 1: Trả về `''` nếu không phải số hữu hạn dương.
 *   - Bước 2: Dưới 1024 byte thì giữ đơn vị `B`, dưới 1 MB thì chia 1024 lấy 1 chữ số thập phân (`KB`), lớn hơn thì đổi sang `MB`.
 */
function formatBytes(size) {
    if (!Number.isFinite(size) || size <= 0) return '';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

/**
 * Chức năng: Đóng màn hình chi tiết repository cùng toàn bộ các bảng chức năng con và quay trở về màn hình danh sách repository.
 * Đầu vào / Đầu ra: Không có tham số; reset trạng thái của các module con, xóa `ghActiveRepo`, tăng `ghDetailSeq` và hiện `#gh-repos-panel`.
 * Gọi đến đâu: Gọi các hàm dọn dẹp của các module GitHub khác (nếu tồn tại): `resetGitHubFork`, `syncGitHubRepoActions`, `closeGitHubSuggestions`, `resetGitHubCollaborators`, `resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`, `resetGitHubPush`.
 * Cách hoạt động:
 *   - Bước 1: Lần lượt reset toàn bộ màn hình con (fork, gợi ý tìm kiếm, cộng tác viên, lịch sử, issues, nhánh, push) và khóa các nút thao tác cấp repo.
 *   - Bước 2: Chuyển thanh thao tác bên trái từ nhóm nút repo về nhóm nút tài khoản.
 *   - Bước 3: Xóa `ghActiveRepo`, tăng `ghDetailSeq` (để hủy request chi tiết đang chạy), ẩn màn hình chi tiết/tạo repo và hiện lại danh sách repo.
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
 * Chức năng: Vẽ thanh đường dẫn điều hướng (breadcrumb, ví dụ `ten-repo / src / components`) giúp người dùng bấm quay nhanh về thư mục cha.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `owner` (chủ repo), `repo` (tên repo), `branch` (nhánh đang xem), `currentPath` (đường dẫn thư mục hoặc tệp hiện tại).
 *   - Đầu ra: Cập nhật nội dung `#gh-detail-breadcrumb` (hoặc ẩn đi nếu đang ở thư mục gốc).
 * Gọi đến đâu: Gắn sự kiện click gọi `openGitHubRepo()` cho từng chặng đường dẫn.
 * Cách hoạt động:
 *   - Bước 1: Nếu `currentPath` rỗng (đang ở thư mục gốc), ẩn thanh breadcrumb và dừng.
 *   - Bước 2: Tạo nút tên repository dẫn về gốc (`path = ''`).
 *   - Bước 3: Tách `currentPath` theo dấu `/`; chặng cuối in đậm (vị trí hiện tại), các chặng trước đó tạo thành nút bấm mở lại đúng thư mục tương ứng.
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
 * Chức năng: Vẽ danh sách các thư mục và tệp tin trong thư mục hiện tại của repository đang mở (có hỗ trợ lọc theo tên tệp).
 * Đầu vào / Đầu ra: Không nhận tham số; dựng lại các dòng `<li>` trong `#gh-detail-entries`.
 * Gọi đến đâu: Gọi `fileIconCode()` (chọn biểu tượng theo phần mở rộng tệp), `formatBytes()`, `openGitHubRepo()` (khi bấm vào thư mục) và `openGitHubFile()` (khi bấm vào tệp).
 * Cách hoạt động:
 *   - Bước 1: Xóa danh sách cũ; dừng nếu chưa có `ghActiveRepo`.
 *   - Bước 2: Lọc danh sách `entries` theo từ khóa ở `#gh-detail-file-filter`.
 *   - Bước 3: Nếu đang ở trong thư mục con và không lọc, chèn dòng `..` ở đầu để bấm lùi lên một cấp thư mục.
 *   - Bước 4: Nếu không có mục nào thì hiển thị thông báo rỗng.
 *   - Bước 5: Với mỗi mục, tạo dòng gồm biểu tượng (thư mục hoặc loại tệp), tên và kích thước (hoặc chữ "Thư mục"), rồi gắn sự kiện click tương ứng.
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
        ico.src = 'files/icons/' + (entry.type === 'dir'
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
 * Chức năng: Tạo tên tệp an toàn (loại bỏ ký tự cấm của hệ điều hành) theo dạng `<ten-repo>-<ten-nhanh>` để đặt tên mặc định cho tệp `.zip`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `repo` (tên repository), `branch` (tên nhánh có thể chứa dấu `/` như `feature/login`).
 *   - Đầu ra: Chuỗi nhãn hợp lệ dùng làm tên tệp tải về (ví dụ `my-app-feature-login`).
 * Gọi đến đâu: Chỉ dùng các hàm xử lý chuỗi và biểu thức chính quy chuẩn.
 * Cách hoạt động:
 *   - Bước 1: Thay mọi ký tự không hợp lệ trong tên tệp (`/`, `\`, `:`, `*`, `?`, `"`, `<`, `>`, `|`, ký tự điều khiển) thành dấu `-`.
 *   - Bước 2: Gộp nhiều dấu `-` liền nhau thành một dấu `-` và cắt bỏ dấu chấm/khoảng trắng/gạch ngang thừa ở hai đầu.
 *   - Bước 3: Nối tên repo với tên nhánh đã làm sạch (hoặc `'branch'` nếu rỗng).
 */
function buildGitHubBranchLabel(repo, branch) {
    const clean = String(branch || '')
        .trim()
        .replace(/[\/\\:*?"<>|\x00-\x1f]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^[ .\t\r\n-]+|[ .\t\r\n-]+$/g, '');
    return `${repo}-${clean || 'branch'}`;
}

/**
 * Chức năng: Đóng hoặc mở menu thả xuống của nút "Code" (chứa tùy chọn Clone và Tải tệp ZIP).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `open` (boolean — `true` để mở menu, `false` để đóng).
 *   - Đầu ra: Cập nhật thuộc tính `hidden` của `#gh-code-menu` và `aria-expanded` của `#gh-detail-code-btn`.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Tìm hai phần tử menu và nút kích hoạt; dừng nếu không có.
 *   - Bước 2: Ẩn/hiện menu theo `open` và đồng bộ trạng thái `aria-expanded`.
 */
function setGitHubCodeMenuOpen(open) {
    const menu = $('gh-code-menu');
    const btn = $('gh-detail-code-btn');
    if (!menu || !btn) return;
    menu.hidden = !open;
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}

/**
 * Chức năng: Trích xuất tên tệp tải về từ header HTTP `Content-Disposition` (hỗ trợ cả chuẩn mã hóa UTF-8 `filename*=` lẫn dạng `filename="..."`).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `header` (giá trị header `Content-Disposition` server trả về), `fallback` (tên tệp dự phòng nếu header trống hoặc không đọc được).
 *   - Đầu ra: Tên tệp dùng để lưu khi trình duyệt tải ZIP.
 * Gọi đến đâu: Dùng `String.prototype.match()` và `decodeURIComponent()`.
 * Cách hoạt động:
 *   - Bước 1: Ưu tiên tìm mẫu chuẩn RFC 5987 `filename*=UTF-8''...` và giải mã URI bằng `decodeURIComponent`.
 *   - Bước 2: Nếu không có, tìm mẫu thông thường `filename="..."`.
 *   - Bước 3: Nếu cả hai đều không khớp thì trả về tên dự phòng `fallback`.
 */
function parseFilenameFromDisposition(header, fallback) {
    if (typeof header === 'string' && header !== '') {
        // Ưu tiên tên tệp mã hóa UTF-8 (hỗ trợ ký tự tiếng Việt / Unicode).
        const utf8Match = header.match(/filename\*\s*=\s*UTF-8''([^;\r\n]+)/i);
        if (utf8Match && utf8Match[1]) {
            try { return decodeURIComponent(utf8Match[1].trim()); } catch {}
        }
        const plainMatch = header.match(/filename\s*=\s*"([^"]+)"/i);
        if (plainMatch && plainMatch[1]) return plainMatch[1].trim();
    }
    return fallback;
}

/**
 * Chức năng: Hiển thị thông báo clone thành công kèm nút "Mở repo này" để chuyển thẳng sang tab Explorer và mở thư mục vừa clone về máy.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `clone` (đối tượng `{ branch, path }` do `/api/github/clone` trả về).
 *   - Đầu ra: Cập nhật nội dung và hiển thị hộp `#gh-detail-result`.
 * Gọi đến đâu: Gắn sự kiện click gọi `switchSideTab('explorer')`, `loadCheck()` và `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Tạo dòng thông báo kèm nút "Mở repo này".
 *   - Bước 2: Khi bấm nút, điền đường dẫn vừa clone vào ô `#cwd`, chuyển tab sang `explorer` và gọi `loadCheck()` để mở kho cục bộ.
 *   - Bước 3: Hiện hộp `#gh-detail-result` với màu bình thường (không phải màu lỗi).
 */
function showGitHubCloneSuccess(clone) {
    const box = $('gh-detail-result');
    box.replaceChildren();
    const row = document.createElement('div');
    row.className = 'gh-result-row';

    const text = document.createElement('span');
    text.textContent = `Đã clone nhánh "${clone.branch}" vào: ${clone.path}`;

    const openBtn = document.createElement('button');
    openBtn.type = 'button';
    openBtn.className = 'btn btn-primary';
    openBtn.textContent = 'Mở repo này';
    openBtn.addEventListener('click', () => {
        $('cwd').value = clone.path;
        switchSideTab('explorer');
        loadCheck().catch((e) => setStatus('error', e.message));
    });

    row.append(text, openBtn);
    box.appendChild(row);
    box.style.color = '';
    box.hidden = false;
}

/**
 * Chức năng: Mở màn hình chi tiết của một repository GitHub (tại một nhánh và đường dẫn thư mục bất kỳ), nạp đầy đủ thông tin: tiêu đề, nhánh, commit mới nhất, cây tệp, tài liệu README/License, phần About, danh sách cộng tác viên và biểu đồ ngôn ngữ lập trình.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `owner` (chủ sở hữu), `repo` (tên repo), `ref` (tên nhánh tùy chọn, mặc định lấy nhánh chính), `path` (đường dẫn thư mục con, mặc định gốc `''`).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật `ghActiveRepo` và dựng toàn bộ giao diện `#gh-repo-detail`.
 * Gọi đến đâu:
 *   - Gọi API `GET /api/github/repo?owner=...&repo=...&ref=...&path=...` qua `api()`.
 *   - Reset các màn hình con: `resetGitHubFork`, `syncGitHubRepoActions`, `closeGitHubSuggestions`, `resetGitHubCollaborators`, `resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`, `resetGitHubPush`.
 *   - Cập nhật giao diện: `setGitHubCodeMenuOpen`, `syncGitHubBranchPickers`, `buildGitHubBranchLabel`, `renderGitHubBreadcrumb`, `renderGitHubEntries`, `renderGitHubDocuments`, `refreshGitHubPushStatus`, `showMsg`, `hideMsg`.
 * Cách hoạt động:
 *   - Bước 1: Dọn sạch trạng thái của mọi màn hình con, vô hiệu hóa tạm thời các nút thao tác repo, tăng `ghDetailSeq` để đánh dấu phiên mở hiện tại.
 *   - Bước 2: Ẩn danh sách repo, hiện khung chi tiết cùng chỉ báo đang tải (`#gh-detail-loading`).
 *   - Bước 3: Gọi `/api/github/repo`; nếu có yêu cầu mở mới hơn đã chạy sau đó (`seq !== ghDetailSeq`) thì dừng ngay để tránh ghi đè dữ liệu cũ.
 *   - Bước 4: Lưu thông tin vào `ghActiveRepo`, bật lại các nút chức năng (Lịch sử, Quản lý, Nhánh, Issues, Push, Fork).
 *   - Bước 5: Lần lượt dựng phần Header (ảnh đại diện, tên, huy hiệu Public/Private, Watch/Fork/Star), hộp chọn nhánh + nhãn ZIP, thanh commit mới nhất, breadcrumb + danh sách tệp, thẻ tài liệu README/License, cột About, danh sách Contributors và thanh tỷ lệ ngôn ngữ lập trình.
 *   - Bước 6: Nếu API báo lỗi, tắt trạng thái đang tải và hiện thông báo lỗi.
 */
async function openGitHubRepo(owner, repo, ref = null, path = '') {
    if (typeof resetGitHubFork === 'function') resetGitHubFork();
    if (typeof syncGitHubRepoActions === 'function') syncGitHubRepoActions(null);
    if (typeof closeGitHubSuggestions === 'function') closeGitHubSuggestions();
    ghReposSeq++;
    if(typeof resetGitHubCollaborators==='function')resetGitHubCollaborators();
    $('github-manage-btn').disabled=true;
    if(typeof resetGitHubHistory==='function')resetGitHubHistory();
    if (typeof resetGitHubIssues === 'function') resetGitHubIssues();
    $('github-issue-btn').disabled = true;
    if (typeof resetGitHubBranches === 'function') resetGitHubBranches();
    $('github-branch-btn').disabled = true;
    $('gh-push-panel').hidden = true;
    if (typeof resetGitHubPush === 'function') resetGitHubPush();
    ghActiveRepo = null;
    $('gh-commit-history').disabled=true;
    $('github-account-actions').hidden = true;
    $('github-repo-actions').hidden = false;
    $('gh-create-panel').hidden = true;
    const seq = ++ghDetailSeq;
    setGitHubCodeMenuOpen(false);
    $('gh-repos-panel').hidden = true;
    $('gh-repo-detail').hidden = false;
    $('gh-detail-files-box').hidden = false;
    $('gh-detail-file-viewer').hidden = true;
    $('gh-detail-readme-card').hidden = true;
    $('gh-detail-loading').hidden = false;
    $('gh-detail-entries').replaceChildren();
    $('gh-detail-file-filter').value = '';
    hideMsg($('gh-detail-error'));
    hideMsg($('gh-detail-result'));
    $('gh-detail-name').textContent = repo;

    const params = new URLSearchParams({ owner, repo });
    if (ref) params.set('ref', ref);
    if (path) params.set('path', path);

    try {
        const data = await api('/api/github/repo?' + params);
        // Chống race condition: bỏ qua nếu người dùng đã bấm mở repo/thư mục khác trước khi request này về.
        if (seq !== ghDetailSeq) return;

        $('gh-commit-history').disabled=false;
        const info = data.repository;
        ghActiveRepo = {
            owner: info.owner,
            repo: info.name,
            branch: data.branch,
            path: data.path || '',
            cloneUrl: info.cloneUrl,
            htmlUrl: info.htmlUrl,
            entries: Array.isArray(data.entries) ? data.entries : [],
            isOwner: info.isOwner === true,
            canPush: info.canPush === true,
            canFork: info.canFork !== false,
        };
        $('github-manage-btn').disabled = false;
        $('github-branch-btn').disabled = false;
        $('github-issue-btn').disabled = false;
        if (typeof syncGitHubRepoActions === 'function') syncGitHubRepoActions(ghActiveRepo);
        if (typeof refreshGitHubPushStatus === 'function') refreshGitHubPushStatus();

        // Header
        const avatar = $('gh-detail-avatar');
        if (info.ownerAvatar && /^https:\/\//i.test(info.ownerAvatar)) {
            avatar.src = info.ownerAvatar;
            avatar.hidden = false;
        } else {
            avatar.hidden = true;
        }
        $('gh-detail-name').textContent = info.name;
        const vis = $('gh-detail-vis');
        vis.textContent = info.private ? 'Private' : 'Public';
        vis.className = 'gh-repo-badge' + (info.private ? ' is-private' : '');
        $('gh-pill-watch').textContent = String(info.watchers ?? 0);
        $('gh-pill-fork').textContent = String(info.forks ?? 0);
        $('gh-pill-star').textContent = String(info.stars ?? 0);
        // Branch select & counts
        const branchSel = $('gh-detail-branch');
        branchSel.replaceChildren();
        const branches = Array.isArray(data.branches) && data.branches.length > 0 ? data.branches : [data.branch];
        for (const b of branches) branchSel.appendChild(new Option(b, b));
        branchSel.value = data.branch;
        syncGitHubBranchPickers();
        $('gh-detail-branches-count').textContent = `${branches.length} Branches`;
        $('gh-detail-tags-count').textContent = `${data.tagsCount ?? 0} Tags`;
        $('gh-code-branch').textContent = data.branch;
        $('gh-code-zip-name').textContent = `${buildGitHubBranchLabel(info.name, data.branch)}.zip`;

        // Latest commit bar
        const commit = data.latestCommit;
        const commitBar = $('gh-detail-commit');
        if (commit) {
            commitBar.hidden = false;
            const cAvatar = $('gh-commit-avatar');
            if (commit.authorAvatar && /^https:\/\//i.test(commit.authorAvatar)) {
                cAvatar.src = commit.authorAvatar;
                cAvatar.hidden = false;
            } else {
                cAvatar.hidden = true;
            }
            $('gh-commit-author').textContent = commit.author || info.owner;
            $('gh-commit-msg').textContent = commit.message || '';
            $('gh-commit-sha').textContent = commit.shortSha || '';
            $('gh-commit-date').textContent = commit.date ? new Date(commit.date).toLocaleDateString('vi-VN') : '';
        } else {
            commitBar.hidden = true;
        }

        // Breadcrumb & entries
        renderGitHubBreadcrumb(info.owner, info.name, data.branch, data.path || '');
        $('gh-detail-loading').hidden = true;
        renderGitHubEntries();

        renderGitHubDocuments(data);

        // Right sidebar: About
        $('gh-about-desc').textContent = info.description || 'Chưa có mô tả cho repository này.';
        $('gh-about-readme-row').hidden = !data.readme;
        $('gh-about-license-row').hidden = !info.license;
        $('gh-about-license').textContent = info.license || '';
        $('gh-about-stars').textContent = String(info.stars ?? 0);
        $('gh-about-watching').textContent = String(info.watchers ?? 0);
        $('gh-about-forks').textContent = String(info.forks ?? 0);

        // Contributors
        const contribList = $('gh-about-contributors');
        contribList.replaceChildren();
        const contribs = Array.isArray(data.contributors) ? data.contributors : [];
        $('gh-contrib-count').textContent = String(contribs.length);
        if (contribs.length === 0) {
            const li = document.createElement('li');
            li.className = 'muted';
            li.textContent = 'Chưa có dữ liệu đóng góp.';
            contribList.appendChild(li);
        } else {
            for (const c of contribs) {
                const li = document.createElement('li');
                li.className = 'gh-contrib-item';
                if (c.avatarUrl && /^https:\/\//i.test(c.avatarUrl)) {
                    const img = document.createElement('img');
                    img.className = 'gh-mini-avatar';
                    img.src = c.avatarUrl;
                    img.alt = '';
                    li.appendChild(img);
                }
                const name = document.createElement('span');
                name.textContent = c.login;
                li.appendChild(name);
                contribList.appendChild(li);
            }
        }

        // Languages stacked bar & legend
        const langs = Array.isArray(data.languages) ? data.languages : [];
        const langBlock = $('gh-lang-block');
        const langBar = $('gh-lang-bar');
        const langList = $('gh-lang-list');
        langBar.replaceChildren();
        langList.replaceChildren();
        if (langs.length === 0) {
            langBlock.hidden = true;
        } else {
            langBlock.hidden = false;
            for (const lang of langs) {
                // Kiểm tra mã màu hex hợp lệ trước khi gán CSS; nếu không thì tra bảng màu GH_LANG_COLORS.
                const color = (lang.color && /^#[0-9a-f]{3,8}$/i.test(lang.color))
                    ? lang.color
                    : (GH_LANG_COLORS[lang.name] || '#8b949e');
                const seg = document.createElement('span');
                seg.className = 'gh-lang-seg';
                seg.style.width = `${lang.percent}%`;
                seg.style.background = color;
                seg.title = `${lang.name} ${lang.percent}%`;
                langBar.appendChild(seg);

                const item = document.createElement('li');
                item.className = 'gh-lang-item';
                const dot = document.createElement('span');
                dot.className = 'gh-lang-dot';
                dot.style.background = color;
                const label = document.createElement('strong');
                label.textContent = lang.name;
                const pct = document.createElement('span');
                pct.className = 'muted';
                pct.textContent = `${lang.percent}%`;
                item.append(dot, label, pct);
                langList.appendChild(item);
            }
        }
    } catch (err) {
        if (seq !== ghDetailSeq) return;
        $('gh-detail-loading').hidden = true;
        showMsg($('gh-detail-error'), err.message, true);
    }
}

/**
 * Chức năng: Tải và hiển thị nội dung chi tiết một tệp tin trên GitHub (kèm đánh số dòng và tô màu cú pháp nếu là tệp văn bản, hoặc hiện thông báo nếu là tệp nhị phân).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `owner`, `repo`, `branch`, `filePath` (đường dẫn tệp bên trong repository).
 *   - Đầu ra: Promise hoàn tất sau khi dựng bảng mã nguồn trong `#gh-file-content-wrap`.
 * Gọi đến đâu: Gọi API `GET /api/github/file` qua `api()`, gọi `renderGitHubBreadcrumb()`, `formatBytes()`, `highlightCodeLines()` (nếu có), `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Tăng `ghDetailSeq`, ẩn khung danh sách tệp/README, hiện trình xem tệp và cập nhật thanh đường dẫn breadcrumb.
 *   - Bước 2: Gọi `/api/github/file`; bỏ qua nếu người dùng đã mở mục khác (`seq !== ghDetailSeq`).
 *   - Bước 3: Nếu là tệp nhị phân (`file.isBinary`), hiện kích thước và thông báo không hỗ trợ xem mã nguồn.
 *   - Bước 4: Nếu là tệp văn bản, tách từng dòng bằng regex, tô màu cú pháp bằng `highlightCodeLines()` (nếu có), rồi dựng bảng HTML `code-table` có cột số dòng và cột mã nguồn.
 *   - Bước 5: Nếu lỗi mạng/API, xóa dòng meta và hiện thông báo lỗi.
 */
async function openGitHubFile(owner, repo, branch, filePath) {
    const seq = ++ghDetailSeq;
    hideMsg($('gh-detail-error'));
    $('gh-detail-files-box').hidden = true;
    $('gh-detail-readme-card').hidden = true;
    $('gh-detail-file-viewer').hidden = false;
    $('gh-file-title').textContent = filePath;
    $('gh-file-meta').textContent = 'Đang tải…';
    $('gh-file-content-wrap').replaceChildren();
    renderGitHubBreadcrumb(owner, repo, branch, filePath);

    try {
        const params = new URLSearchParams({ owner, repo, path: filePath, ref: branch });
        const { file } = await api('/api/github/file?' + params);
        if (seq !== ghDetailSeq) return;

        $('gh-file-title').textContent = file.name;
        const wrap = $('gh-file-content-wrap');
        if (file.isBinary) {
            $('gh-file-meta').textContent = `${formatBytes(file.size)} · Tệp nhị phân`;
            const note = document.createElement('div');
            note.className = 'gh-entries-empty muted';
            note.textContent = 'Tệp nhị phân không hỗ trợ hiển thị mã nguồn trực tiếp.';
            wrap.replaceChildren(note);
            return;
        }

        const text = String(file.content ?? '');
        // Tách chuỗi theo từng dòng (giữ nguyên ký tự xuống dòng cuối mỗi dòng, bao gồm dòng cuối không có \n).
        const lines = text === '' ? [] : (text.match(/[^\n]*\n|[^\n]+$/g) ?? []);
        $('gh-file-meta').textContent = `${lines.length} dòng · ${formatBytes(file.size)}`;
        const highlighted = typeof highlightCodeLines === 'function' ? highlightCodeLines(text, file.path) : null;

        const table = document.createElement('table');
        table.className = 'code-table';
        const tbody = document.createElement('tbody');
        lines.forEach((line, idx) => {
            const tr = tbody.insertRow();
            const ln = tr.insertCell();
            ln.className = 'ln';
            ln.textContent = String(idx + 1);
            const codeCell = tr.insertCell();
            if (highlighted) codeCell.innerHTML = highlighted[idx];
            else codeCell.textContent = line;
        });
        table.appendChild(tbody);
        wrap.replaceChildren(table);
    } catch (err) {
        if (seq !== ghDetailSeq) return;
        $('gh-file-meta').textContent = '';
        showMsg($('gh-detail-error'), err.message, true);
    }
}

/**
 * Chức năng: Tải danh sách repository của tài khoản GitHub đang đăng nhập (hoặc tải lại hồ sơ người dùng khác nếu đang ở chế độ xem profile).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `force` (boolean, mặc định `false`; nếu `true` thì bắt buộc gọi API mới kể cả khi đã tải trước đó).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật mảng `ghRepos`, cờ `ghReposLoaded` và vẽ lại danh sách qua `renderGitHubRepos()`.
 * Gọi đến đâu: Gọi `loadGitHubProfile()` (từ `discovery/find-github.js` khi đang xem hồ sơ người khác), API `GET /api/github/repos` qua `api()`, `renderGitHubRepos()`, `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu đang xem hồ sơ người dùng khác (`ghProfile`), chuyển hướng sang `loadGitHubProfile()`.
 *   - Bước 2: Nếu chưa đăng nhập thì dọn danh sách về rỗng; nếu đã tải rồi và không ép tải lại (`!force`) thì chỉ vẽ lại.
 *   - Bước 3: Tăng `ghReposSeq`, hiện trạng thái đang tải, tạm khóa nút làm mới rồi gọi `/api/github/repos`.
 *   - Bước 4: Kiểm tra phiên `seq` còn mới nhất không, lưu danh sách `ghRepos`, bật `ghReposLoaded = true` và vẽ lại; nếu lỗi thì hiện thông báo lỗi.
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

/**
 * Chức năng: Cập nhật toàn bộ giao diện trạng thái đăng nhập / đăng xuất GitHub (hồ sơ cột bên trái, huy hiệu trên tab, khung Device Flow, danh sách repo).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `github` (đối tượng trạng thái từ backend gồm `authenticated`, `user`, `cliAvailable`, `deviceFlowReady`, `hasEnvClientId`, `pendingDevice`, `loggedInAt`).
 *   - Đầu ra: Cập nhật biến `ghAuthenticated` và toàn bộ các phần tử giao diện tương ứng.
 * Gọi đến đâu: Gọi `syncGitHubDiscovery()`, `resetGitHubDiscovery()`, `showGitHubReposList()`, `renderGitHubRepos()`, `showPendingDevice()`, `hidePendingDevice()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Xác định cờ `loggedIn`, cập nhật `ghAuthenticated`, ẩn/hiện khối đã đăng nhập và chưa đăng nhập.
 *   - Bước 2: Ẩn/hiện ô nhập OAuth Client ID và nút chỉnh sửa Client ID tùy theo cấu hình CLI / biến môi trường.
 *   - Bước 3: Nếu chưa đăng nhập: dọn sạch mọi dữ liệu tìm kiếm, form tạo repo, danh sách repo, thông tin hồ sơ; nếu đang có phiên chờ Device Flow thì hiện hộp mã, ngược lại ẩn đi.
 *   - Bước 4: Nếu đã đăng nhập: ẩn hộp Device Flow, điền tên, `@login`, email, ảnh đại diện (chỉ nhận link `https://`), thời gian đăng nhập và vẽ danh sách repo.
 */
function renderGitHubState(github) {
    const loggedIn = Boolean(github && github.authenticated && github.user);
    ghAuthenticated = loggedIn;
    if (typeof syncGitHubDiscovery === 'function') syncGitHubDiscovery();
    $('badge-github').hidden = !loggedIn;
    $('github-logged-out').hidden = loggedIn;
    $('github-logged-in').hidden = !loggedIn;

    const cliAvailable = Boolean(github && github.cliAvailable);
    const deviceReady = Boolean(github && github.deviceFlowReady);
    const hasEnvClient = Boolean(github && github.hasEnvClientId);
    $('github-client-id-wrap').hidden = deviceReady && !ghEditingClientId;
    $('github-edit-client-btn').hidden = cliAvailable || !deviceReady || hasEnvClient || ghEditingClientId;

    if (!loggedIn) {
        if (typeof resetGitHubDiscovery === 'function') resetGitHubDiscovery();
        showGitHubReposList();
        $('gh-create-form').reset();
        $('gh-create-description-count').textContent = '0 / 350 characters';
        hideMsg($('gh-create-error'));
        ghRepos = [];
        ghReposLoaded = false;
        hideMsg($('gh-repos-error'));
        renderGitHubRepos();
        $('github-avatar').hidden = true;
        $('github-avatar').removeAttribute('src');
        $('github-name').textContent = '';
        $('github-login').textContent = '';
        $('github-email').textContent = '';
        $('github-logged-at').textContent = '';

        if (github && github.pendingDevice) {
            showPendingDevice(github.pendingDevice);
        } else {
            hidePendingDevice();
        }
        return;
    }

    hidePendingDevice();
    const user = github.user;
    $('github-name').textContent = user.name || user.login;
    $('github-login').textContent = '@' + user.login;
    $('github-email').textContent = user.email ? user.email : 'Email đang ở chế độ riêng tư';

    const avatar = $('github-avatar');
    if (user.avatarUrl && /^https:\/\//i.test(user.avatarUrl)) {
        avatar.src = user.avatarUrl;
        avatar.hidden = false;
    } else {
        avatar.removeAttribute('src');
        avatar.hidden = true;
    }

    $('github-logged-at').textContent = github.loggedInAt
        ? 'Đăng nhập lúc: ' + new Date(github.loggedInAt).toLocaleString('vi-VN')
        : '';
    renderGitHubRepos();
}

/**
 * Chức năng: Hỏi server trạng thái đăng nhập GitHub hiện tại, vẽ lại giao diện và tùy chọn tải kèm danh sách repository.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `fetchRepos` (boolean, mặc định `false`; nếu `true` và đã đăng nhập thì tự động gọi `loadGitHubRepos(false)`).
 *   - Đầu ra: Trả về Promise chứa đối tượng `github` nhận từ server.
 * Gọi đến đâu: Gọi API `GET /api/github/status` qua `api()`, gọi `hideMsg()`, `renderGitHubState()`, `loadGitHubRepos()`.
 * Cách hoạt động:
 *   - Bước 1: Ẩn thông báo lỗi cũ ở khung tài khoản GitHub.
 *   - Bước 2: Gọi `/api/github/status` và cập nhật giao diện bằng `renderGitHubState(github)`.
 *   - Bước 3: Nếu `fetchRepos` bật và đã đăng nhập thì tải danh sách repo, cuối cùng trả về `github`.
 */
async function loadGitHubStatus(fetchRepos = false) {
    hideMsg($('github-error'));
    const { github } = await api('/api/github/status');
    renderGitHubState(github);
    if (fetchRepos && ghAuthenticated) {
        await loadGitHubRepos(false);
    }
    return github;
}

/**
 * Chức năng: Mở ô nhập OAuth Client ID thủ công khi người dùng muốn đổi Client ID dùng cho Device Flow.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-edit-client-btn`; bật cờ `ghEditingClientId`, hiện ô nhập và đặt focus vào đó.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Đặt `ghEditingClientId = true`, hiện `#github-client-id-wrap`, ẩn nút chỉnh sửa và focus vào `#github-client-id`.
 */
$('github-edit-client-btn').addEventListener('click', () => {
    ghEditingClientId = true;
    $('github-client-id-wrap').hidden = false;
    $('github-edit-client-btn').hidden = true;
    $('github-client-id').focus();
});

/**
 * Chức năng: Khởi tạo phiên đăng nhập GitHub qua trình duyệt (OAuth Device Flow) để lấy mã xác nhận 8 ký tự.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#github-device-form`; gọi API bắt đầu phiên và hiển thị hộp mã xác nhận + đồng hồ đếm ngược.
 * Gọi đến đâu: Gọi API `POST /api/github/device/start` qua `api()`, gọi `showPendingDevice()`, `hideMsg()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn tải lại trang, ẩn thông báo cũ, khóa nút bấm và báo trạng thái đang lấy mã.
 *   - Bước 2: Gửi `syncIdentity` (và `clientId` nếu người dùng có nhập) tới `/api/github/device/start`.
 *   - Bước 3: Tắt cờ sửa Client ID, gọi `showPendingDevice(device)` để hiện mã và bắt đầu polling.
 *   - Bước 4: Nếu lỗi thì hiện thông báo lỗi; khối `finally` luôn khôi phục lại nút bấm.
 */
$('github-device-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    hideMsg($('github-error'));
    hideMsg($('github-result'));

    const btn = $('github-device-start-btn');
    const origText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Đang lấy mã xác nhận…';
    setStatus('busy', 'Đang khởi tạo đăng nhập GitHub qua trình duyệt…');

    try {
        const clientIdInput = $('github-client-id');
        const payload = {
            syncIdentity: $('github-sync-identity').checked,
        };
        if (clientIdInput && clientIdInput.value.trim() !== '') {
            payload.clientId = clientIdInput.value.trim();
        }
        const { device } = await api('/api/github/device/start', payload);
        ghEditingClientId = false;
        showPendingDevice(device);
        setStatus('busy', `Nhập mã ${device.userCode} tại ${device.verificationUri} để xác nhận.`);
    } catch (err) {
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = origText;
    }
});

/**
 * Chức năng: Sao chép mã xác nhận Device Flow vào bộ nhớ tạm (clipboard) để người dùng dán nhanh vào trang GitHub.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-copy-code`; ghi mã vào clipboard và đổi nhãn nút tạm 1,5 giây.
 * Gọi đến đâu: Dùng `navigator.clipboard.writeText()` và `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Đọc mã từ `#github-device-code`; bỏ qua nếu rỗng.
 *   - Bước 2: Chép vào clipboard và đổi chữ nút thành "Đã chép" trong 1,5 giây; nếu trình duyệt từ chối quyền clipboard thì nhắc chép thủ công.
 */
$('github-copy-code').addEventListener('click', async () => {
    const code = $('github-device-code').textContent.trim();
    if (!code) return;
    try {
        await navigator.clipboard.writeText(code);
        const btn = $('github-copy-code');
        btn.textContent = 'Đã chép';
        setTimeout(() => { btn.textContent = 'Chép mã'; }, 1500);
    } catch {
        setStatus('warn', `Hãy chép thủ công mã: ${code}`);
    }
});

/**
 * Chức năng: Hủy phiên đăng nhập Device Flow đang chờ xác nhận cả ở giao diện lẫn phía backend.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-device-cancel`; ẩn hộp mã, dừng polling và gọi API hủy.
 * Gọi đến đâu: Gọi `hidePendingDevice()`, API `POST /api/github/device/cancel`, `hideMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Ẩn lỗi cũ, đóng hộp mã và dừng polling ngay lập tức.
 *   - Bước 2: Gửi yêu cầu hủy phiên lên `/api/github/device/cancel` (bỏ qua lỗi nếu phiên đã tự hết hạn) và thông báo đã hủy.
 */
$('github-device-cancel').addEventListener('click', async () => {
    hideMsg($('github-error'));
    hidePendingDevice();
    await api('/api/github/device/cancel', {}).catch(() => {});
    setStatus('ok', 'Đã hủy phiên đăng nhập GitHub.');
});

/**
 * Chức năng: Chuyển đổi giữa ẩn (dấu chấm mật khẩu) và hiện chữ rõ cho ô nhập GitHub Personal Access Token.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-toggle-token`; đổi `input.type` giữa `'password'` và `'text'`.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra ô đang hiện chữ rõ hay đang ẩn, đảo thuộc tính `type` và đổi nhãn nút giữa "Hiện" và "Ẩn".
 */
$('github-toggle-token').addEventListener('click', () => {
    const input = $('github-token');
    const showing = input.type === 'text';
    input.type = showing ? 'password' : 'text';
    $('github-toggle-token').textContent = showing ? 'Hiện' : 'Ẩn';
});

/**
 * Chức năng: Làm mới toàn bộ trạng thái đăng nhập GitHub và tải lại danh sách repository khi người dùng bấm nút "Làm mới" ở cột tài khoản.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-refresh`.
 * Gọi đến đâu: Gọi `loadGitHubStatus(false)`, `loadGitHubRepos(true)`, `hideMsg()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra lại trạng thái đăng nhập từ server.
 *   - Bước 2: Nếu vẫn đang đăng nhập thì ép tải lại danh sách repo rồi báo hoàn tất; nếu lỗi thì hiện thông báo lỗi.
 */
$('github-refresh').addEventListener('click', () => {
    hideMsg($('github-result'));
    loadGitHubStatus(false)
        .then(() => ghAuthenticated ? loadGitHubRepos(true) : undefined)
        .then(() => setStatus('ok', 'Đã làm mới trạng thái GitHub.'))
        .catch((e) => {
            showMsg($('github-error'), e.message, true);
            setStatus('error', e.message);
        });
});

// Nút "Tìm repository" ở cột tài khoản: quay về danh sách repo và đưa con trỏ vào ô tìm kiếm.
$('github-find-repo').addEventListener('click', () => {
    showGitHubReposList();
    $('gh-repos-filter').focus();
});

// Khi đổi bộ lọc Public/Private thì lọc và vẽ lại danh sách repo ngay lập tức.
$('gh-repos-visibility').addEventListener('change', renderGitHubRepos);

// Nút tải lại danh sách repository và báo kết quả tương ứng lên thanh trạng thái.
$('gh-repos-refresh').addEventListener('click', async () => {
    await loadGitHubRepos(true);
    const error = $('gh-repos-error');
    setStatus(error.hidden ? 'ok' : 'error', error.hidden ? 'Đã tải lại danh sách repository GitHub.' : error.textContent);
});

// Nút "Quay lại" trong màn hình chi tiết repo: trở về danh sách repo (tự tải lại nếu danh sách đang rỗng).
$('gh-detail-back').addEventListener('click', () => {
    showGitHubReposList();
    if (ghProfile && !ghRepos.length) loadGitHubProfile(ghProfile.login);
    else if (!ghProfile && !ghReposLoaded) loadGitHubRepos();
});

// Khi đổi nhánh trong màn hình chi tiết repo: mở lại thư mục gốc ở nhánh mới chọn.
$('gh-detail-branch').addEventListener('change', () => {
    if (!ghActiveRepo) return;
    openGitHubRepo(ghActiveRepo.owner, ghActiveRepo.repo, $('gh-detail-branch').value, '');
});

// Khi gõ vào ô lọc tệp trong thư mục hiện tại: vẽ lại danh sách tệp/thư mục khớp từ khóa.
$('gh-detail-file-filter').addEventListener('input', renderGitHubEntries);

// Nút "Quay lại" trong trình xem nội dung tệp: trở lại đúng thư mục chứa tệp đó.
$('gh-file-back').addEventListener('click', () => {
    if (!ghActiveRepo) return;
    openGitHubRepo(ghActiveRepo.owner, ghActiveRepo.repo, ghActiveRepo.branch, ghActiveRepo.path);
});

// Nút "Code": bật/tắt menu chứa hai lựa chọn Clone nhánh và Tải tệp ZIP.
$('gh-detail-code-btn').addEventListener('click', (event) => {
    event.stopPropagation();
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen($('gh-code-menu').hidden);
});

// Bấm chuột ra ngoài menu Code sẽ tự đóng menu.
document.addEventListener('click', (event) => {
    const wrap = $('gh-code-menu-wrap');
    if (wrap && !wrap.contains(event.target)) {
        setGitHubCodeMenuOpen(false);
    }
});

// Nhấn phím Escape ở bất kỳ đâu sẽ đóng menu Code nếu đang mở.
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setGitHubCodeMenuOpen(false);
    }
});

/**
 * Chức năng: Clone nhánh hiện tại của repository đang xem về thư mục Downloads trên máy tính thông qua backend.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-code-clone-btn`; hiển thị hộp thành công kèm nút mở repo ngay khi xong.
 * Gọi đến đâu: Gọi API `POST /api/github/clone` qua `api()`, gọi `setGitHubCodeMenuOpen()`, `showGitHubCloneSuccess()`, `hideMsg()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Đóng menu Code, ẩn thông báo cũ, khóa nút Code/Clone và hiển thị trạng thái "Đang clone…".
 *   - Bước 2: Gửi `owner`, `repo`, `ref` (nhánh đang xem) tới `/api/github/clone`.
 *   - Bước 3: Nếu thành công thì gọi `showGitHubCloneSuccess(clone)` để hiện đường dẫn và nút mở nhanh; nếu lỗi thì hiện thông báo lỗi.
 *   - Bước 4: Khối `finally` luôn khôi phục trạng thái nút bấm ban đầu.
 */
$('gh-code-clone-btn').addEventListener('click', async () => {
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen(false);
    hideMsg($('gh-detail-error'));
    hideMsg($('gh-detail-result'));

    const codeBtn = $('gh-detail-code-btn');
    const cloneBtn = $('gh-code-clone-btn');
    const origText = codeBtn.textContent;
    codeBtn.disabled = true;
    cloneBtn.disabled = true;
    codeBtn.textContent = 'Đang clone…';
    setStatus('busy', `Đang clone nhánh ${ghActiveRepo.branch} vào thư mục Downloads…`);

    try {
        const { clone } = await api('/api/github/clone', {
            owner: ghActiveRepo.owner,
            repo: ghActiveRepo.repo,
            ref: ghActiveRepo.branch,
        });
        showGitHubCloneSuccess(clone);
        setStatus('ok', `Đã clone nhánh ${clone.branch} vào ${clone.path}`);
    } catch (err) {
        showMsg($('gh-detail-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        codeBtn.disabled = false;
        cloneBtn.disabled = false;
        codeBtn.textContent = origText;
    }
});

/**
 * Chức năng: Tải mã nguồn nhánh đang xem dưới dạng tệp nén `.zip` về máy tính của người dùng.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#gh-code-zip-btn`; kích hoạt trình duyệt tải tệp `.zip` xuống.
 * Gọi đến đâu: Gọi `fetch('/api/github/zip?...')`, `buildGitHubBranchLabel()`, `parseFilenameFromDisposition()`, `URL.createObjectURL()`, `setGitHubCodeMenuOpen()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Đóng menu Code, tính tên tệp dự phòng `<repo>-<branch>.zip`, khóa nút và báo trạng thái đang tải.
 *   - Bước 2: Gọi `fetch('/api/github/zip?...')`; nếu HTTP không thành công thì cố đọc thông báo lỗi JSON từ server và ném lỗi.
 *   - Bước 3: Đọc dữ liệu nhị phân `blob`, xác định tên tệp thật từ header `Content-Disposition`, tạo đường dẫn tạm `ObjectURL` gắn vào thẻ `<a download>` rồi bấm tự động để tải về.
 *   - Bước 4: Giải phóng bộ nhớ `ObjectURL` sau 1 giây và mở khóa lại các nút ở khối `finally`.
 */
$('gh-code-zip-btn').addEventListener('click', async () => {
    if (!ghActiveRepo) return;
    setGitHubCodeMenuOpen(false);
    hideMsg($('gh-detail-error'));

    const codeBtn = $('gh-detail-code-btn');
    const zipBtn = $('gh-code-zip-btn');
    const fallbackName = `${buildGitHubBranchLabel(ghActiveRepo.repo, ghActiveRepo.branch)}.zip`;
    const origText = codeBtn.textContent;
    codeBtn.disabled = true;
    zipBtn.disabled = true;
    codeBtn.textContent = 'Đang tải ZIP…';
    setStatus('busy', `Đang tải ${fallbackName}…`);

    try {
        const params = new URLSearchParams({
            owner: ghActiveRepo.owner,
            repo: ghActiveRepo.repo,
            ref: ghActiveRepo.branch,
        });
        const res = await fetch('/api/github/zip?' + params);
        if (!res.ok) {
            let errMsg = `Không tải được tệp ZIP (HTTP ${res.status}).`;
            try {
                const errJson = await res.json();
                if (errJson && errJson.error) errMsg = errJson.error;
            } catch {}
            throw new Error(errMsg);
        }
        const blob = await res.blob();
        const filename = parseFilenameFromDisposition(res.headers.get('Content-Disposition'), fallbackName);
        // Tạo liên kết tạm trỏ tới Blob trong bộ nhớ để kích hoạt hộp thoại tải tệp của trình duyệt.
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        setStatus('ok', `Đã tải tệp ZIP: ${filename}`);
    } catch (err) {
        showMsg($('gh-detail-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        codeBtn.disabled = false;
        zipBtn.disabled = false;
        codeBtn.textContent = origText;
    }
});

/**
 * Chức năng: Xác thực và đăng nhập tài khoản GitHub bằng Personal Access Token (PAT) do người dùng dán vào.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#github-login-form`; xác thực token với backend, xóa trắng ô token vì bảo mật và chuyển sang giao diện đã đăng nhập.
 * Gọi đến đâu: Gọi API `POST /api/github/login` qua `api()`, gọi `renderGitHubState()`, `finishGitHubLoginUi()`, `hideMsg()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn submit mặc định, kiểm tra token không được để trống (nếu trống thì báo lỗi và focus lại ô nhập).
 *   - Bước 2: Khóa nút đăng nhập, gửi `{ token, syncIdentity }` tới `/api/github/login`.
 *   - Bước 3: Khi thành công, xóa ngay chuỗi token khỏi ô input và đưa về dạng `password` để tránh lộ mã, cập nhật giao diện và chạy `finishGitHubLoginUi()`.
 *   - Bước 4: Nếu token sai hoặc lỗi mạng thì báo lỗi; khối `finally` mở khóa lại nút đăng nhập.
 */
$('github-login-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    hideMsg($('github-error'));
    hideMsg($('github-result'));

    const tokenInput = $('github-token');
    const token = tokenInput.value.trim();
    if (!token) {
        showMsg($('github-error'), 'Vui lòng nhập GitHub Personal Access Token.', true);
        tokenInput.focus();
        return;
    }

    const btn = $('github-login-btn');
    const originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Đang xác thực…';
    setStatus('busy', 'Đang đăng nhập GitHub…');

    try {
        const syncIdentity = $('github-sync-identity').checked;
        const { github } = await api('/api/github/login', { token, syncIdentity });
        // Xóa ngay token vừa nhập khỏi DOM sau khi xác thực thành công để bảo mật.
        tokenInput.value = '';
        tokenInput.type = 'password';
        $('github-toggle-token').textContent = 'Hiện';
        renderGitHubState(github);
        await finishGitHubLoginUi(github);
    } catch (err) {
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
    }
});

/**
 * Chức năng: Đăng xuất khỏi tài khoản GitHub hiện tại, xóa phiên làm việc phía backend và đặt lại toàn bộ giao diện GitHub về trạng thái chưa đăng nhập.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-logout-btn`.
 * Gọi đến đâu: Gọi API `POST /api/github/logout` qua `api()`, gọi `renderGitHubState()`, `hideMsg()`, `showMsg()`, `setStatus()`.
 * Cách hoạt động:
 *   - Bước 1: Ẩn thông báo cũ, khóa nút đăng xuất và báo trạng thái đang đăng xuất.
 *   - Bước 2: Gọi `/api/github/logout`, cập nhật lại giao diện bằng `renderGitHubState(github)` và thông báo đã đăng xuất.
 *   - Bước 3: Nếu lỗi thì báo lỗi; khối `finally` mở khóa lại nút đăng xuất.
 */
$('github-logout-btn').addEventListener('click', async () => {
    hideMsg($('github-error'));
    hideMsg($('github-result'));
    const btn = $('github-logout-btn');
    btn.disabled = true;
    setStatus('busy', 'Đang đăng xuất GitHub…');
    try {
        const { github } = await api('/api/github/logout', {});
        renderGitHubState(github);
        showMsg($('github-result'), 'Đã đăng xuất khỏi GitHub.', false);
        setStatus('ok', 'Đã đăng xuất GitHub.');
    } catch (err) {
        showMsg($('github-error'), err.message, true);
        setStatus('error', err.message);
    } finally {
        btn.disabled = false;
    }
});
