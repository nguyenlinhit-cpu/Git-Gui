'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (repository-documents.js)
 * ============================================================================
 * - Quản lý thẻ tài liệu ở phần dưới màn hình chi tiết repository GitHub, cho
 *   phép chuyển đổi giữa hai tab "README" và "Giấy phép (License)" (kèm hỗ trợ
 *   điều hướng bằng phím mũi tên trái/phải, Home, End theo chuẩn tiếp cận).
 * - Hình dung đơn giản: Giống phần đọc giới thiệu (README.md) và bản quyền
 *   (LICENSE) ở trang chủ mỗi dự án trên GitHub; tệp giấy phép chỉ được tải
 *   xuống khi người dùng bấm sang tab Giấy phép để tiết kiệm băng thông.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi hàm `renderGitHubDocuments(data)` từ `manage-github.js` bên trong
 *   `openGitHubRepo()` sau khi tải xong dữ liệu repository.
 * - Gọi API backend `GET /api/github/file` (qua `api()`) khi người dùng mở tab
 *   Giấy phép lần đầu.
 * - Đọc biến phiên toàn cục `ghDetailSeq` (từ `manage-github.js`) để tránh ghi
 *   đè nội dung khi người dùng đã chuyển sang repo/thư mục khác.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `renderGitHubDocuments(data)` tìm xem ở thư mục gốc có README hoặc tệp
 *    giấy phép (LICENSE / COPYING / UNLICENSE) không, bật/tắt hai tab tương ứng
 *    và tự động chọn tab khả dụng đầu tiên.
 * 2. Khi bấm tab "Giấy phép", `selectGitHubDocument('license')` chuyển trạng thái
 *    tab và chỉ gọi `/api/github/file` một lần duy nhất (nhờ cờ `context.loaded`).
 * 3. Hỗ trợ bàn phím đầy đủ trên hai nút tab theo chuẩn WAI-ARIA Tabs.
 * ============================================================================
 */

// Ngữ cảnh tài liệu của repository hiện tại ({ seq, owner, repo, branch, licensePath, loaded, loading }).
let ghDocumentContext = null;

/**
 * Chức năng: Khởi tạo và hiển thị khung tài liệu README / Giấy phép cho repository đang mở ở thư mục gốc.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `data` (dữ liệu trả về từ `/api/github/repo` gồm `repository`, `branch`, `path`, `entries`, `readme`).
 *   - Đầu ra: Ẩn hoặc hiện `#gh-detail-readme-card`, điền nội dung README và kích hoạt tab mặc định.
 * Gọi đến đâu: Gọi `selectGitHubDocument()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu giao diện không có hai nút tab (chế độ rút gọn/cũ), chỉ hiển thị mỗi nội dung README rồi dừng.
 *   - Bước 2: Quét danh sách tệp ở thư mục hiện tại để tìm tệp giấy phép khớp tên `LICENSE`, `LICENCE`, `COPYING` hoặc `UNLICENSE`.
 *   - Bước 3: Lưu ngữ cảnh vào `ghDocumentContext`, ẩn khung tài liệu nếu đang ở thư mục con (`data.path`) hoặc không có cả README lẫn License.
 *   - Bước 4: Bật/tắt nút tab README và License, điền sẵn nội dung README và gọi `selectGitHubDocument()` chọn tab đầu tiên có dữ liệu.
 */
function renderGitHubDocuments(data) {
    if (!$('gh-doc-readme-tab') || !$('gh-doc-license-tab')) {
        ghDocumentContext = null;
        $('gh-detail-readme-card').hidden = Boolean(data.path) || !data.readme?.content;
        $('gh-detail-readme-body').textContent = data.readme?.content || '';
        const title = $('gh-detail-readme-title');
        if (title) title.textContent = data.readme?.name || 'README.md';
        return;
    }
    // Nhận diện các tên tệp giấy phép phổ biến (LICENSE, LICENSE.md, COPYING, UNLICENSE...) không phân biệt hoa thường.
    const license = (data.entries || []).find(entry => entry.type === 'file'
        && /^(licen[cs]e|copying|unlicense)([._-].+)?$/i.test(entry.name));
    const hasReadme = Boolean(data.readme?.content);
    ghDocumentContext = { seq: ghDetailSeq, owner: data.repository.owner, repo: data.repository.name,
        branch: data.branch, licensePath: license?.path, loaded: false, loading: false };
    $('gh-detail-readme-card').hidden = Boolean(data.path) || (!hasReadme && !license);
    $('gh-doc-readme-tab').disabled = !hasReadme;
    $('gh-doc-license-tab').disabled = !license;
    $('gh-detail-readme-body').textContent = data.readme?.content || '';
    $('gh-detail-license-body').textContent = '';
    if (!$('gh-detail-readme-card').hidden) selectGitHubDocument(hasReadme ? 'readme' : 'license');
}

/**
 * Chức năng: Chuyển đổi giữa tab "README" và tab "Giấy phép", đồng thời tải lười (lazy-load) nội dung tệp giấy phép từ GitHub khi mở lần đầu.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `kind` (`'readme'` hoặc `'license'`).
 *   - Đầu ra: Promise hoàn tất sau khi cập nhật trạng thái tab, ẩn/hiện nội dung tương ứng và (nếu là `'license'`) nạp nội dung tệp giấy phép.
 * Gọi đến đâu: Gọi API `GET /api/github/file` qua `api()` và thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra ngữ cảnh tài liệu còn khớp với phiên chi tiết hiện tại (`ghDetailSeq`) hay không.
 *   - Bước 2: Cập nhật `aria-selected`, `tabIndex` và thuộc tính `hidden` cho cả hai tab và hai khung nội dung.
 *   - Bước 3: Nếu chọn tab README, hoặc không có tệp giấy phép, hoặc đã tải / đang tải rồi thì dừng.
 *   - Bước 4: Đánh dấu `context.loading = true`, hiện "Đang tải giấy phép…", gọi `/api/github/file`.
 *   - Bước 5: Kiểm tra lại ngữ cảnh chưa thay đổi, chặn hiển thị nếu là tệp nhị phân, điền văn bản giấy phép và đặt `context.loaded = true`.
 *   - Bước 6: Nếu lỗi thì hiện thông báo hướng dẫn bấm lại tab để thử lại; cuối cùng tắt cờ `context.loading`.
 */
async function selectGitHubDocument(kind) {
    const context = ghDocumentContext;
    if (!context || context.seq !== ghDetailSeq) return;
    const readme = kind === 'readme';
    for (const name of ['readme', 'license']) {
        const selected = name === kind;
        const tab = $('gh-doc-' + name + '-tab');
        tab.setAttribute('aria-selected', String(selected));
        tab.tabIndex = selected ? 0 : -1;
        $('gh-detail-' + name + '-body').hidden = !selected;
    }
    if (readme || !context.licensePath || context.loaded || context.loading) return;
    context.loading = true;
    const body = $('gh-detail-license-body');
    body.textContent = 'Đang tải giấy phép…';
    try {
        const params = new URLSearchParams({owner: context.owner, repo: context.repo, ref: context.branch, path: context.licensePath});
        const {file} = await api('/api/github/file?' + params);
        // Chống race condition nếu người dùng đã chuyển repo trong khi đang tải tệp giấy phép.
        if (context !== ghDocumentContext || context.seq !== ghDetailSeq) return;
        if (file.isBinary) throw new Error('Tệp giấy phép là tệp nhị phân, không thể hiển thị văn bản.');
        body.textContent = file.content || 'Tệp giấy phép trống.';
        context.loaded = true;
    } catch (error) {
        if (context === ghDocumentContext && context.seq === ghDetailSeq) {
            body.textContent = 'Không tải được giấy phép: ' + error.message + ' Bấm lại tab Giấy phép để thử lại.';
        }
    } finally {
        context.loading = false;
    }
}

/**
 * Chức năng: Gắn sự kiện click chuột và phím điều hướng bàn phím (ArrowLeft, ArrowRight, Home, End) cho hai tab README và Giấy phép.
 * Đầu vào / Đầu ra: Gắn listener trên `#gh-doc-readme-tab` và `#gh-doc-license-tab`; gọi `selectGitHubDocument()` khi chuyển tab.
 * Gọi đến đâu: Gọi `selectGitHubDocument()`.
 * Cách hoạt động:
 *   - Bước 1: Duyệt qua hai tên tab `'readme'` và `'license'`.
 *   - Bước 2: Gắn sự kiện `click` để mở đúng tab vừa bấm.
 *   - Bước 3: Gắn sự kiện `keydown`: nếu nhấn phím mũi tên/Home/End thì xác định tab đích, nếu tab đó không bị vô hiệu hóa thì chuyển focus và mở tab đó.
 */
for (const name of ['readme', 'license']) {
    const tab = $('gh-doc-' + name + '-tab');
    if (!tab) continue;
    tab.addEventListener('click', () => selectGitHubDocument(name));
    tab.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 'readme' : event.key === 'End' ? 'license' : name === 'readme' ? 'license' : 'readme';
        const target = $('gh-doc-' + next + '-tab');
        if (!target.disabled) {
            target.focus();
            selectGitHubDocument(next);
        }
    });
}
