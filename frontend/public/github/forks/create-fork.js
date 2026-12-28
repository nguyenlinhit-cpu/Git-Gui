'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (forks/create-fork.js)
 * ============================================================================
 * - Điều khiển tính năng "Fork repository" (tạo bản sao độc lập của một dự án
 *   người khác về tài khoản hoặc tổ chức của bạn) và đồng bộ trạng thái hiển
 *   thị của các nút thao tác cấp repository (Push, Nhánh, Quản lý, Issues, Fork)
 *   dựa theo quyền sở hữu/quyền ghi của tài khoản hiện tại.
 * - Hình dung đơn giản: Khi xem dự án của người khác, nút "Fork" sẽ hiện ra;
 *   bấm vào sẽ chọn nơi lưu bản sao, đặt tên, chọn chỉ sao chép nhánh mặc định
 *   rồi gửi yêu cầu. Vì GitHub tạo fork bất đồng bộ (mất vài giây), file này
 *   tự động kiểm tra tiến độ mỗi 2 giây cho đến khi fork sẵn sàng và tự mở ra.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `manage-github.js`: `syncGitHubRepoActions(repo)` và
 *   `resetGitHubFork()`.
 * - Gọi API backend:
 *   + `GET /api/github/fork-options?owner=...&repo=...` để lấy danh sách chủ sở hữu đích và thông tin repo nguồn.
 *   + `POST /api/github/forks/create` để gửi yêu cầu tạo fork.
 *   + `GET /api/github/forks/status?...` để kiểm tra xem GitHub đã khởi tạo xong fork hay chưa.
 * - Gọi hàm từ các module khác: `openGitHubRepo()`, `closeGitHubManageMenu()`,
 *   `closeGitHubSuggestions()`, `resetGitHubHistory()`, `resetGitHubIssues()`,
 *   `resetGitHubBranches()`, `resetGitHubPush()`, `resetGitHubCollaborators()`,
 *   `api()`, `$()`, `showMsg()`, `hideMsg()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `syncGitHubRepoActions(repo)` ẩn/hiện đúng các nút thao tác phù hợp với repo
 *    (chủ repo thấy Quản lý/Nhánh; người ngoài thấy nút Fork).
 * 2. Người dùng bấm Fork -> mở `#gh-fork-panel`, gọi `loadForkOptions()` để điền
 *    sẵn chủ sở hữu đích, tên và mô tả repo.
 * 3. Khi gửi form -> gọi `/api/github/forks/create`, sau đó lặp `checkGitHubFork()`
 *    tối đa 20 lần (mỗi 2 giây) để kiểm tra tiến độ; xong sẽ tự mở repo fork mới.
 * ============================================================================
 */

// Ngữ cảnh của phiên tạo fork hiện tại ({ owner, repo, loading, busy, options, accepted, checking, attempts, timer, ready }).
let ghForkContext = null;

/**
 * Chức năng: Ẩn/hiện và khóa/mở các nút hành động của repository (Push, Quản lý nhánh, Quản lý Collaborators, Issues, Fork) tùy theo quyền của người dùng đối với repo đang mở.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `repo` (đối tượng `ghActiveRepo` hoặc `null` nếu đã rời màn hình chi tiết).
 *   - Đầu ra: Cập nhật trạng thái `hidden`, `disabled`, `title` cho các nút trong `#github-repo-actions`.
 * Gọi đến đâu: Đọc `ghAuthenticated`, gọi `closeGitHubManageMenu()` (nếu có) và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Xác định 3 quyền chính: `ready` (đã đăng nhập và có repo), `owned` (là chủ repo) và `canPush` (có quyền ghi).
 *   - Bước 2: Nút Push chỉ hiện khi `canPush`; nút Nhánh và menu Quản lý chỉ hiện khi `owned`; nút Issues bật khi `ready`.
 *   - Bước 3: Nút Fork chỉ hiện khi đang xem repo của người khác (`ready && !owned`), và tự khóa kèm tooltip nếu repo cấm fork (`canFork === false`).
 *   - Bước 4: Nếu không phải chủ repo thì đóng menu Quản lý (nếu đang mở).
 */
function syncGitHubRepoActions(repo) {
    const ready = Boolean(ghAuthenticated && repo);
    const owned = ready && repo.isOwner === true;
    const canPush = ready && repo.canPush === true;
    $('github-push-btn').hidden = !canPush;
    if (!canPush) $('github-push-btn').disabled = true;
    for (const id of ['github-branch-btn', 'github-manage-wrap']) $(id).hidden = !owned;
    $('github-branch-btn').disabled = !owned;
    $('github-manage-btn').disabled = !owned;
    $('github-issue-btn').disabled = !ready;
    $('github-fork-btn').hidden = !ready || owned;
    $('github-fork-btn').disabled = !ready || owned || repo.canFork === false;
    $('github-fork-btn').title = ready && repo.canFork === false ? 'Repository này không cho phép fork.' : 'Tạo fork của repository này';
    if (!owned) {
        if (typeof closeGitHubManageMenu === 'function') closeGitHubManageMenu();
    }
}

/**
 * Chức năng: Hủy bỏ phiên tạo fork đang mở, dừng hẹn giờ kiểm tra tiến độ và ẩn màn hình Fork.
 * Đầu vào / Đầu ra: Không nhận tham số; hủy `ghForkContext.timer`, đặt `ghForkContext = null` và ẩn `#gh-fork-panel`.
 * Gọi đến đâu: Dùng `clearTimeout()` và `$()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu còn bộ hẹn giờ kiểm tra trạng thái fork, hủy ngay để tránh gọi API thừa sau khi rời màn hình.
 *   - Bước 2: Xóa ngữ cảnh và ẩn `#gh-fork-panel`.
 */
function resetGitHubFork() {
    if (ghForkContext) clearTimeout(ghForkContext.timer);
    ghForkContext = null;
    $('gh-fork-panel').hidden = true;
}

/**
 * Chức năng: Đồng bộ trạng thái khóa/mở và nhãn của tất cả các điều khiển trong màn hình Fork theo trạng thái hiện tại của `context`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (ngữ cảnh fork cần đồng bộ).
 *   - Đầu ra: Cập nhật `disabled`, `hidden`, `textContent` cho fieldset, nút Create fork, Quay lại, Thử lại và Kiểm tra lại.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu `context` không còn là ngữ cảnh hiện hành (`ghForkContext`).
 *   - Bước 2: Khóa các ô nhập và ẩn nút gửi khi đang tải, đang gửi, chưa có tùy chọn hoặc yêu cầu fork đã được GitHub tiếp nhận (`accepted`).
 */
function syncForkControls(context) {
    if (context !== ghForkContext) return;
    $('gh-fork-fields').disabled = context.loading || context.busy || !context.options || Boolean(context.accepted);
    $('gh-fork-submit').disabled = context.loading || context.busy || !context.options || Boolean(context.accepted);
    $('gh-fork-submit').hidden = Boolean(context.accepted);
    $('gh-fork-submit').textContent = context.busy ? 'Đang gửi yêu cầu fork…' : 'Create fork';
    $('gh-fork-back').disabled = context.busy;
    $('gh-fork-options-retry').disabled = context.loading || context.busy;
    $('gh-fork-check').disabled = context.checking;
}

/**
 * Chức năng: Tải thông tin cấu hình fork từ GitHub (danh sách tài khoản/tổ chức đích có thể lưu fork, tên mặc định, mô tả, nhánh mặc định và quyền hiển thị).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (ngữ cảnh fork của repo nguồn).
 *   - Đầu ra: Promise hoàn tất sau khi điền sẵn dữ liệu vào biểu mẫu `#gh-fork-form` (hoặc hiện lỗi kèm nút thử lại).
 * Gọi đến đâu: Gọi API `GET /api/github/fork-options` qua `api()`, gọi `syncForkControls()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra đúng ngữ cảnh, chưa đang tải và chưa gửi yêu cầu fork.
 *   - Bước 2: Bật `context.loading`, hiện thông báo đang tải và khóa tạm form.
 *   - Bước 3: Gọi `/api/github/fork-options`; điền danh sách `owners`, tên repo, mô tả, nhãn nhánh mặc định, ghi chú Public/Private và cảnh báo (nếu có).
 *   - Bước 4: Nếu lỗi thì hiện thông báo lỗi và nút "Thử lại"; cuối cùng tắt `loading` và đồng bộ nút.
 */
async function loadForkOptions(context) {
    if (context !== ghForkContext || context.loading || context.accepted) return;
    context.loading = true;
    hideMsg($('gh-fork-error'));
    $('gh-fork-loading').textContent = 'Đang tải thông tin fork…';
    $('gh-fork-options-retry').hidden = true;
    syncForkControls(context);
    try {
        const data = await api('/api/github/fork-options?' + new URLSearchParams({ owner: context.owner, repo: context.repo }));
        if (context !== ghForkContext) return;
        context.options = data;
        $('gh-fork-owner').replaceChildren(...data.owners.map(owner => new Option(owner.login + (owner.type === 'Organization' ? ' (Tổ chức)' : ''), owner.login)));
        $('gh-fork-name').value = data.source.name;
        $('gh-fork-description').value = data.source.description;
        $('gh-fork-default-label').textContent = 'Copy the ' + data.source.defaultBranch + ' branch only';
        $('gh-fork-visibility').textContent = data.source.private ? 'Fork giữ chế độ Private và tuân theo chính sách của repo nguồn.' : 'Fork của repository Public sẽ là Public.';
        if (data.warning) showMsg($('gh-fork-warning'), data.warning);
        $('gh-fork-loading').textContent = '';
        $('gh-fork-name').focus();
    } catch (error) {
        if (context !== ghForkContext) return;
        showMsg($('gh-fork-error'), error.message, true);
        $('gh-fork-loading').textContent = '';
        $('gh-fork-options-retry').hidden = false;
    } finally {
        context.loading = false;
        syncForkControls(context);
    }
}

/**
 * Chức năng: Định kỳ hỏi server xem bản fork vừa tạo đã sẵn sàng trên GitHub hay chưa (tối đa 20 lần, cách nhau 2 giây), khi sẵn sàng sẽ mở thẳng repo fork đó.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (ngữ cảnh fork đã có `context.accepted`).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật tiến trình, tự mở repo (nếu không có cảnh báo) hoặc hiện nút mở/kiểm tra lại.
 * Gọi đến đâu: Gọi API `GET /api/github/forks/status` qua `api()`, gọi `syncForkControls()`, `openGitHubRepo()`, `showMsg()`, `hideMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu sai ngữ cảnh, chưa gửi yêu cầu, đang kiểm tra hoặc đã đăng xuất.
 *   - Bước 2: Gọi `/api/github/forks/status` kèm `owner`, `repo`, `destination`, `name`, `id`.
 *   - Bước 3: Nếu `data.ready === true`, đánh dấu sẵn sàng; nếu không có cảnh báo thì tự mở ngay bằng `openGitHubRepo()`, ngược lại hiện nút "Mở fork" để người dùng đọc xong cảnh báo rồi bấm.
 *   - Bước 4: Nếu chưa sẵn sàng và số lần thử dưới 20 (`++context.attempts < 20`), hẹn 2 giây sau kiểm tra tiếp; quá 20 lần thì hiện nút "Kiểm tra lại" để người dùng chủ động kiểm tra sau.
 */
async function checkGitHubFork(context) {
    if (context !== ghForkContext || !context.accepted || context.checking || !ghAuthenticated) return;
    clearTimeout(context.timer);
    context.checking = true;
    $('gh-fork-check').hidden = true;
    hideMsg($('gh-fork-error'));
    syncForkControls(context);
    const target = context.accepted.repository;
    try {
        const data = await api('/api/github/forks/status?' + new URLSearchParams({owner: context.owner, repo: context.repo, destination: target.owner, name: target.name, id: target.id}));
        if (context !== ghForkContext || !ghAuthenticated) return;
        if (data.ready) {
            context.ready = true;
            $('gh-fork-progress').textContent = 'Fork đã sẵn sàng: ' + target.owner + '/' + target.name;
            // Nếu không có cảnh báo cần đọc thì tự động chuyển thẳng vào repository fork vừa tạo.
            if (!context.accepted.warning) return openGitHubRepo(target.owner, target.name);
            $('gh-fork-open').hidden = false;
        } else if (++context.attempts < 20) {
            $('gh-fork-progress').textContent = 'GitHub đang chuẩn bị fork ' + target.owner + '/' + target.name + '…';
            context.timer = setTimeout(() => checkGitHubFork(context), 2000);
        } else {
            $('gh-fork-progress').textContent = 'GitHub đã nhận yêu cầu và vẫn đang chuẩn bị fork. Có thể kiểm tra lại sau; không cần tạo lại.';
            $('gh-fork-check').hidden = false;
        }
    } catch (error) {
        if (context !== ghForkContext) return;
        showMsg($('gh-fork-error'), 'Yêu cầu fork đã được nhận. Chưa kiểm tra được trạng thái: ' + error.message, true);
        $('gh-fork-check').hidden = false;
    } finally {
        context.checking = false;
        syncForkControls(context);
    }
}

/**
 * Chức năng: Mở màn hình cấu hình tạo Fork khi người dùng bấm nút "Fork" ở cột thao tác repository.
 * Đầu vào / Đầu ra: Lắng nghe `click` trên `#github-fork-btn`; ẩn các màn hình khác, khởi tạo `ghForkContext` và tải tùy chọn fork.
 * Gọi đến đâu: Gọi các hàm reset của module khác (`resetGitHubHistory`, `resetGitHubIssues`, `resetGitHubBranches`, `resetGitHubPush`, `resetGitHubCollaborators`, `closeGitHubSuggestions`) và `loadForkOptions()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra đã đăng nhập, đang xem repo không phải của mình, repo cho phép fork và chưa mở phiên fork nào.
 *   - Bước 2: Reset và ẩn toàn bộ màn hình con khác, hiển thị `#gh-fork-panel` với trạng thái ban đầu sạch sẽ.
 *   - Bước 3: Tạo `ghForkContext` mới và gọi `loadForkOptions(context)`.
 */
$('github-fork-btn').addEventListener('click', () => {
    if (!ghAuthenticated || !ghActiveRepo || ghActiveRepo.isOwner === true || ghActiveRepo.canFork === false || ghForkContext) return;
    const active = ghActiveRepo;
    for (const reset of [typeof resetGitHubHistory === 'function' ? resetGitHubHistory : null, typeof resetGitHubIssues === 'function' ? resetGitHubIssues : null, typeof resetGitHubBranches === 'function' ? resetGitHubBranches : null, typeof resetGitHubPush === 'function' ? resetGitHubPush : null, typeof resetGitHubCollaborators === 'function' ? resetGitHubCollaborators : null]) if (reset) reset();
    for (const id of ['gh-repo-detail', 'gh-repos-panel', 'gh-create-panel', 'gh-push-panel']) $(id).hidden = true;
    if (typeof closeGitHubSuggestions === 'function') closeGitHubSuggestions();
    $('gh-fork-panel').hidden = false;
    $('gh-fork-source').textContent = 'Fork từ ' + active.owner + '/' + active.repo;
    $('gh-fork-default-only').checked = true;
    $('gh-fork-progress').textContent = '';
    $('gh-fork-check').hidden = true;
    $('gh-fork-open').hidden = true;
    hideMsg($('gh-fork-warning'));
    const context = { owner: active.owner, repo: active.repo, loading: false, busy: false, options: null, accepted: null, checking: false, attempts: 0, timer: null };
    ghForkContext = context;
    return loadForkOptions(context);
});
// Nút "Thử lại" tải lại danh sách tài khoản/tổ chức đích khi lần tải trước bị lỗi.
$('gh-fork-options-retry').addEventListener('click', () => { if (ghForkContext) return loadForkOptions(ghForkContext); });
// Nút "Quay lại": mở lại màn hình chi tiết repository nguồn (khi không đang gửi yêu cầu).
$('gh-fork-back').addEventListener('click', () => {
    const context = ghForkContext;
    if (!context || context.busy) return;
    return openGitHubRepo(context.owner, context.repo);
});

/**
 * Chức năng: Gửi yêu cầu tạo Fork lên GitHub và bắt đầu vòng kiểm tra trạng thái cho đến khi bản fork sẵn sàng.
 * Đầu vào / Đầu ra: Lắng nghe `submit` trên `#gh-fork-form`; gọi `/api/github/forks/create` rồi gọi `checkGitHubFork()`.
 * Gọi đến đâu: Gọi API `POST /api/github/forks/create` qua `api()`, gọi `syncForkControls()`, `checkGitHubFork()`, `hideMsg()`, `showMsg()`.
 * Cách hoạt động:
 *   - Bước 1: Chặn gửi form mặc định; kiểm tra ngữ cảnh hợp lệ, đã tải tùy chọn và chưa gửi trước đó.
 *   - Bước 2: Bật `context.busy = true`, gửi chủ sở hữu đích, tên fork, mô tả và tùy chọn chỉ sao chép nhánh mặc định lên server.
 *   - Bước 3: Đánh dấu cần tải lại danh sách repo cá nhân (`ghReposLoaded = false`), lưu kết quả vào `context.accepted`, hiện cảnh báo nếu có và gọi `checkGitHubFork()`.
 *   - Bước 4: Nếu lỗi thì báo lỗi; khối `finally` tắt `busy` và đồng bộ lại nút.
 */
$('gh-fork-form').addEventListener('submit', async event => {
    event.preventDefault();
    const context = ghForkContext;
    if (!context || context.loading || context.busy || context.accepted || !context.options || !ghAuthenticated) return;
    context.busy = true;
    hideMsg($('gh-fork-error'));
    syncForkControls(context);
    try {
        const data = await api('/api/github/forks/create', {owner: context.owner, repo: context.repo,
            destination: $('gh-fork-owner').value, name: $('gh-fork-name').value.trim(), description: $('gh-fork-description').value, defaultBranchOnly: $('gh-fork-default-only').checked});
        ghReposLoaded = false;
        if (context !== ghForkContext || !ghAuthenticated) return;
        context.accepted = data;
        $('gh-fork-progress').textContent = data.existing ? 'Đã có fork này. Đang kiểm tra để mở…' : 'GitHub đã nhận yêu cầu. Đang chuẩn bị fork…';
        if (data.warning) showMsg($('gh-fork-warning'), data.warning);
        syncForkControls(context);
        await checkGitHubFork(context);
    } catch (error) {
        if (context === ghForkContext) showMsg($('gh-fork-error'), error.message, true);
    } finally {
        context.busy = false;
        syncForkControls(context);
    }
});
// Nút "Kiểm tra lại": đặt lại bộ đếm số lần thử về 0 và kiểm tra tiếp trạng thái fork.
$('gh-fork-check').addEventListener('click', () => {
    if (!ghForkContext) return;
    ghForkContext.attempts = 0;
    return checkGitHubFork(ghForkContext);
});
// Nút "Mở fork": mở chi tiết repository fork khi GitHub đã tạo xong (hiển thị khi có cảnh báo cần đọc trước).
$('gh-fork-open').addEventListener('click', () => {
    if (!ghForkContext?.ready) return;
    const target = ghForkContext.accepted.repository;
    return openGitHubRepo(target.owner, target.name);
});
