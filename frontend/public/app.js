'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/app.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đây là "bộ não trung tâm" dùng chung cho toàn bộ giao diện người dùng (frontend).
 *   Hãy hình dung file này giống như phòng điều khiển trung tâm của một tòa nhà:
 *   nó giữ các biến trạng thái chung (đang mở kho nào, đang chọn file nào...),
 *   cung cấp hàm gọi API về máy chủ, cập nhật thanh trạng thái dưới cùng, chuyển
 *   đổi chế độ Sáng/Tối, điều khiển chuyển qua lại giữa các tab và khung phân
 *   tích dự án (Analysis iframe).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nạp đầu tiên bởi `frontend/public/index.php` để mọi file JS khác đều
 *     dùng được các biến toàn cục và hàm tiện ích như `$`, `api`, `setStatus`,
 *     `showMsg`, `hideMsg`, `switchSideTab`, `switchMainTab`.
 *   - Gọi sang các hàm thuộc module khác: `loadCheck`, `loadIdentity`
 *     (`open-repository.js`), `loadCommitState` (`manage-changes.js`),
 *     `loadLog` (`read-history.js`), `loadExplorerList` (`browse-files.js`),
 *     `clearDiffView`, `openDiff`, `syncDiffInputs` (`compare-changes.js`),
 *     và `loadGitHubStatus` (`github/manage-github.js`).
 *   - Giao tiếp với iframe `analysis/index.html` thông qua `postMessage`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: Khởi tạo các biến trạng thái chung và bộ đếm tuần tự (`*Seq`) để
 *           tránh dữ liệu cũ ghi đè dữ liệu mới khi nhiều yêu cầu chạy song song.
 *   Bước 2: Định nghĩa các hàm tiện ích (`$`, `api`, `setStatus`, `showMsg`,
 *           `hideMsg`, `bindBackdropClose`) và nút đổi giao diện Sáng/Tối.
 *   Bước 3: Quản lý việc chuyển tab bên trái (`switchSideTab`), tab chính ở giữa
 *           (`switchMainTab`) và nhúng khung phân tích (`openAnalysisView`, phím
 *           tắt phóng to/thu nhỏ).
 *   Bước 4: Khi trang HTML tải xong (`DOMContentLoaded`), tự động kiểm tra kho
 *           Git hiện tại, tải danh tính Git và trạng thái đăng nhập GitHub.
 * ============================================================================
 */

/*
 * Chức năng: Viết tắt gọn cho `document.getElementById(id)` để tìm nhanh một phần tử HTML theo ID.
 * Đầu vào / Đầu ra: Nhận `id` (chuỗi tên ID); trả về phần tử HTML tìm thấy hoặc `null`.
 * Gọi đến đâu: Gọi trực tiếp `document.getElementById`.
 * Cách hoạt động:
 *   Bước 1: Truyền thẳng `id` vào `document.getElementById(id)` và trả về kết quả.
 */
const $ = (id) => document.getElementById(id);

/* --- Các biến lưu trạng thái dùng chung cho toàn bộ ứng dụng --- */
let repoCwd = null;          // Đường dẫn tuyệt đối của kho Git đang mở (null nếu chưa mở kho hợp lệ)
let stagedCount = 0;         // Số lượng tệp đã được đưa vào khu vực chờ commit (staged)
let identityReady = false;   // Đánh dấu người dùng đã cấu hình tên & email Git hay chưa
let changesScope = 'all';    // Bộ lọc đang chọn ở tab Thay đổi: 'all' | 'unstaged' | 'staged'
let dirtyMap = new Map();    // Bản đồ lưu trạng thái thay đổi của từng tệp (key: đường dẫn tệp)
let historyCommits = [];     // Danh sách các commit đã tải trong tab Lịch sử
let logLoaded = 0;           // Tổng số commit đã nạp từ server (dùng để tải thêm theo trang)
let logLoadedOnce = false;   // Đánh dấu đã từng tải lịch sử cho repo hiện tại hay chưa
let explorerFiles = [];      // Danh sách tất cả tệp trong cây thư mục Explorer
let explorerLoadedOnce = false; // Đánh dấu đã tải danh sách Explorer cho repo hiện tại hay chưa
const expandedDirs = new Set(); // Tập hợp các đường dẫn thư mục đang được mở rộng trong cây Explorer
let selectedFile = null;     // Đường dẫn tệp đang được chọn để xem mã nguồn / so sánh
let activeCommit = null;     // Mã hash của commit đang được chọn trong danh sách lịch sử
let pendingRestore = null;   // Thông tin đợt khôi phục đang chờ người dùng bấm xác nhận trong hộp thoại
let lastStatusDetail = '';   // Nội dung chi tiết đầy đủ của thông báo trạng thái gần nhất (dùng khi xem lỗi dài)

/* --- Các bộ đếm số thứ tự (sequence) chống xung đột khi nhiều yêu cầu mạng trả về không đúng thứ tự --- */
let repoSeq = 0;
let statusSeq = 0;
let logSeq = 0;
let diffSeq = 0;
let codeSeq = 0;
let explorerSeq = 0;

/*
 * Chức năng: Gửi yêu cầu HTTP (GET hoặc POST JSON) lên máy chủ backend và tự kiểm tra lỗi.
 * Đầu vào / Đầu ra: Nhận `url` (đường dẫn `/api/...`) và `body` (tùy chọn; nếu có sẽ gửi POST dạng JSON);
 *                   trả về đối tượng JSON từ server khi thành công, hoặc ném ra `Error` có thông báo dễ hiểu khi thất bại.
 * Gọi đến đâu: Gọi API trình duyệt `fetch`, `JSON.stringify`, `res.json`.
 * Cách hoạt động:
 *   Bước 1: Nếu không truyền `body`, tạo yêu cầu GET mặc định; nếu có `body`, cấu hình POST kèm header JSON.
 *   Bước 2: Gọi `fetch(url, options)` và thử đọc phản hồi JSON; nếu server trả về không phải JSON thì báo lỗi HTTP.
 *   Bước 3: Kiểm tra cờ `data.ok`; nếu thất bại thì ghép `data.error` và `data.stderr` (nếu có) rồi ném lỗi.
 *   Bước 4: Nếu hợp lệ, trả về toàn bộ đối tượng `data`.
 */
async function api(url, body) {
    const options = body === undefined ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    };
    const res = await fetch(url, options);
    let data;
    try {
        data = await res.json();
    } catch {
        throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
    }
    if (!data.ok) {
        // Ưu tiên ghép thêm stderr từ lệnh git để người dùng biết rõ nguyên nhân gốc
        const detail = data.stderr ? `${data.error}\n${data.stderr.trim()}` : (data.error || `HTTP ${res.status}`);
        throw new Error(detail);
    }
    return data;
}

/*
 * Chức năng: Cập nhật dòng trạng thái và chấm màu báo hiệu ở thanh dưới cùng (status bar).
 * Đầu vào / Đầu ra: Nhận `kind` ('ok' | 'busy' | 'warn' | 'error'), `message` (nội dung thông báo) và `detail` (chi tiết mở rộng, tùy chọn);
 *                   cập nhật trực tiếp giao diện thanh trạng thái, không trả về giá trị.
 * Gọi đến đâu: Gọi `$` để lấy `#status-dot`, `#status-text`, `#status-detail-btn`.
 * Cách hoạt động:
 *   Bước 1: Đổi màu chấm tròn `#status-dot` theo trạng thái `kind`.
 *   Bước 2: Chỉ hiển thị dòng đầu tiên của `message` lên `#status-text` để thanh dưới không bị vỡ bố cục.
 *   Bước 3: Lưu phần chi tiết đầy đủ vào `lastStatusDetail`; nếu có chi tiết thì hiện nút "Chi tiết" để người dùng bấm xem.
 */
function setStatus(kind, message, detail = '') {
    const dot = $('status-dot');
    dot.className = 'status-dot' + (kind === 'ok' ? '' : ' ' + kind);
    const text = String(message || '');
    $('status-text').textContent = text.split('\n')[0];
    lastStatusDetail = detail || (text.includes('\n') ? text : '');
    $('status-detail-btn').hidden = !lastStatusDetail;
}

/*
 * Chức năng: Hiện một thông báo (thành công hoặc lỗi) trong một ô thông báo trên giao diện.
 * Đầu vào / Đầu ra: Nhận `el` (phần tử DOM hiển thị), `text` (nội dung), `isError` (true nếu là lỗi); thay đổi trực tiếp `el`.
 * Gọi đến đâu: Thao tác trực tiếp thuộc tính DOM (`textContent`, `style.color`, `hidden`).
 * Cách hoạt động:
 *   Bước 1: Ghi nội dung `text` vào phần tử `el`.
 *   Bước 2: Nếu là lỗi (`isError = true`), tô chữ đỏ nhạt; ngược lại trả về màu mặc định.
 *   Bước 3: Bỏ thuộc tính `hidden` để thông báo xuất hiện trên màn hình.
 */
function showMsg(el, text, isError = false) {
    el.textContent = text;
    if (isError) el.style.color = '#fca5a5';
    else el.style.color = '';
    el.hidden = false;
}

/*
 * Chức năng: Ẩn và xóa sạch nội dung của một ô thông báo trên giao diện.
 * Đầu vào / Đầu ra: Nhận `el` (phần tử DOM cần ẩn); không trả về giá trị.
 * Gọi đến đâu: Thao tác trực tiếp thuộc tính DOM (`hidden`, `textContent`).
 * Cách hoạt động:
 *   Bước 1: Đặt `el.hidden = true` để ẩn ô thông báo và xóa trắng `el.textContent`.
 */
function hideMsg(el) { el.hidden = true; el.textContent = ''; }

/*
 * Chức năng: Cho phép đóng hộp thoại `<dialog>` khi người dùng bấm ra vùng nền tối xung quanh.
 * Đầu vào / Đầu ra: Nhận `dialog` (phần tử HTMLDialogElement); gắn sự kiện click, không trả về giá trị.
 * Gọi đến đâu: Gọi `dialog.addEventListener` và `dialog.close`.
 * Cách hoạt động:
 *   Bước 1: Lắng nghe sự kiện `click` trên `dialog`.
 *   Bước 2: Khi `event.target === dialog` (nghĩa là bấm đúng vùng nền ngoài khung nội dung), gọi `dialog.close()`.
 */
function bindBackdropClose(dialog) {
    dialog.addEventListener("click", (event) => { if (event.target === dialog) dialog.close(); });
}

const themeBtn = $('toggle-theme');

/*
 * Chức năng: Cập nhật nhãn hiển thị trên nút chuyển chế độ Sáng/Tối cho khớp với giao diện hiện tại.
 * Đầu vào / Đầu ra: Không nhận tham số; thay đổi chữ trên nút `#toggle-theme`.
 * Gọi đến đâu: Đọc thuộc tính `data-theme` trên `document.documentElement`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra xem `<html>` có đang mang `data-theme="light"` hay không.
 *   Bước 2: Nếu đang Sáng thì hiển thị "🌙 Dark" (mời chuyển sang Tối), ngược lại hiển thị "☀️ Light".
 */
function syncThemeButton() {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    themeBtn.textContent = isLight ? '🌙 Dark' : '☀️ Light';
}

/*
 * Chức năng: Xử lý khi người dùng bấm nút chuyển giao diện Sáng / Tối.
 * Đầu vào / Đầu ra: Sự kiện click trên `#toggle-theme`; đổi thuộc tính `data-theme` và lưu vào `localStorage`.
 * Gọi đến đâu: `document.documentElement.removeAttribute` / `setAttribute`, `localStorage.setItem`, `syncThemeButton`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra trạng thái hiện tại là Sáng hay Tối.
 *   Bước 2: Đảo ngược trạng thái trên thẻ `<html>` và lưu lại vào `localStorage` (bọc `try/catch` để tránh lỗi khi bị chặn).
 *   Bước 3: Gọi `syncThemeButton()` để cập nhật biểu tượng và chữ trên nút.
 */
themeBtn.addEventListener('click', () => {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    if (isLight) {
        document.documentElement.removeAttribute('data-theme');
        try { localStorage.setItem('git-gui-theme', 'dark'); } catch {}
    } else {
        document.documentElement.setAttribute('data-theme', 'light');
        try { localStorage.setItem('git-gui-theme', 'light'); } catch {}
    }
    syncThemeButton();
});
syncThemeButton();

/* --- Tham chiếu các nút chuyển tab và biến quản lý khung Phân tích (Analysis) --- */
const sideTabBtns = document.querySelectorAll('[data-side-tab]');
const mainTabBtns = document.querySelectorAll('[data-main-tab]');
const sidebarEl = document.querySelector('.sidebar');
const mainTabsBar = document.querySelector('.main-tabs');
let lastMainTab = 'code';
let analysisFrameLoaded = false;
let analysisFrameReady = false;
let lastAnalysisDir = null;

/*
 * Chức năng: Đồng bộ giao diện tab Phân tích (Analysis) khi chưa có kho Git nào được mở.
 * Đầu vào / Đầu ra: Không nhận tham số; ẩn iframe phân tích và hiện màn hình trống nhắc người dùng chọn thư mục nếu `repoCwd === null`.
 * Gọi đến đâu: Gọi `$` để lấy `#analysis-empty` và `#analysis-frame`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra xem `repoCwd` có đang là `null` hay không.
 *   Bước 2: Nếu chưa mở kho, hiện thông báo trống `#analysis-empty` và ẩn `#analysis-frame`.
 */
function syncAnalysisState() {
    const emptyEl = $('analysis-empty');
    const frame = $('analysis-frame');
    if (repoCwd === null) {
        if (emptyEl) emptyEl.hidden = false;
        if (frame) frame.hidden = true;
    }
}

/*
 * Chức năng: Mở và đồng bộ khung phân tích kiến trúc dự án (iframe `analysis/index.html`) với kho Git hiện tại.
 * Đầu vào / Đầu ra: Nhận `forceScan` (true nếu muốn ép quét lại ngay cả khi vẫn cùng thư mục); cập nhật iframe và gửi thông điệp điều khiển.
 * Gọi đến đâu: Gọi `syncAnalysisState`, `$`, `encodeURIComponent`, và `frame.contentWindow.postMessage`.
 * Cách hoạt động:
 *   Bước 1: Nếu chưa mở kho (`repoCwd === null`), gọi `syncAnalysisState()` và dừng lại.
 *   Bước 2: Ẩn màn hình trống và hiển thị thẻ iframe `#analysis-frame`.
 *   Bước 3: Nếu iframe chưa từng nạp (`!analysisFrameLoaded`), gắn sự kiện `load` một lần rồi gán `frame.src` kèm tham số `?dir=...`.
 *   Bước 4: Nếu iframe đã nạp nhưng đổi kho hoặc `forceScan = true`, gửi tin nhắn `analysis:scan` (hoặc nạp lại `src` nếu iframe chưa sẵn sàng).
 *   Bước 5: Nếu iframe đã sẵn sàng, gửi thêm tin nhắn `analysis:activate` để iframe tự cân chỉnh lại khung vẽ.
 */
function openAnalysisView(forceScan = false) {
    const emptyEl = $('analysis-empty');
    const frame = $('analysis-frame');
    if (repoCwd === null) {
        syncAnalysisState();
        return;
    }
    if (emptyEl) emptyEl.hidden = true;
    if (!frame) return;
    frame.hidden = false;
    if (!analysisFrameLoaded) {
        analysisFrameLoaded = true;
        lastAnalysisDir = repoCwd;
        frame.addEventListener('load', () => {
            analysisFrameReady = true;
            // Phòng trường hợp người dùng đổi sang kho khác trong lúc iframe lần đầu còn đang tải
            if (repoCwd !== null && lastAnalysisDir !== repoCwd) openAnalysisView(true);
        }, { once: true });
        frame.src = `analysis/index.html?dir=${encodeURIComponent(repoCwd)}`;
        return;
    }
    if (forceScan || lastAnalysisDir !== repoCwd) {
        lastAnalysisDir = repoCwd;
        if (!analysisFrameReady) {
            frame.src = `analysis/index.html?dir=${encodeURIComponent(repoCwd)}`;
            return;
        }
        frame.contentWindow?.postMessage({ type: 'analysis:scan', dir: repoCwd }, window.location.origin);
    }
    if (analysisFrameReady) frame.contentWindow?.postMessage({ type: 'analysis:activate' }, window.location.origin);
}

/*
 * Chức năng: Chặn tổ hợp phím phóng to/thu nhỏ trình duyệt (Ctrl/Cmd + `0`, `+`, `-`) khi đang xem tab Phân tích
 *            và chuyển lệnh đó vào bên trong khung vẽ sơ đồ (Analysis iframe).
 * Đầu vào / Đầu ra: Nhận sự kiện `keydown` toàn cửa sổ; gửi tin nhắn `analysis:zoom` tới `#analysis-frame`.
 * Gọi đến đâu: `document.querySelector`, `$`, `event.preventDefault`, `frame.contentWindow.postMessage`.
 * Cách hoạt động:
 *   Bước 1: Chỉ xử lý khi tab Phân tích đang mở và người dùng đang giữ Ctrl hoặc Cmd (Meta).
 *   Bước 2: Phím `0` -> vừa khít khung (`fit: true`); phím `+`/`=` -> phóng to 1.2 lần; phím `-`/`_` -> thu nhỏ 1/1.2 lần.
 */
window.addEventListener('keydown', (event) => {
    if (!document.querySelector('[data-side-tab="analysis"].active') || (!event.ctrlKey && !event.metaKey)) return;
    const key = event.key.toLowerCase();
    const frame = $('analysis-frame');
    if (key === '0' || event.code === 'Numpad0') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', fit: true }, window.location.origin);
    } else if (key === '+' || key === '=' || event.code === 'NumpadAdd') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', factor: 1.2 }, window.location.origin);
    } else if (key === '-' || key === '_' || event.code === 'NumpadSubtract') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', factor: 1 / 1.2 }, window.location.origin);
    }
}, { capture: true });

/*
 * Chức năng: Chặn thao tác Ctrl/Cmd + lăn chuột khi đang ở tab Phân tích để phóng to/thu nhỏ mượt đúng vị trí con trỏ trong sơ đồ.
 * Đầu vào / Đầu ra: Nhận sự kiện `wheel`; tính tọa độ tương đối trong iframe và gửi tin nhắn `analysis:zoom-at`.
 * Gọi đến đâu: `document.querySelector`, `$`, `frame.getBoundingClientRect`, `frame.contentWindow.postMessage`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra tab Phân tích có đang hoạt động và có giữ Ctrl/Cmd không; nếu có thì chặn cuộn mặc định của trình duyệt.
 *   Bước 2: Tính tọa độ `(x, y)` của chuột so với góc trên-trái của `#analysis-frame` và hệ số zoom mượt `Math.exp(-event.deltaY * 0.0014)`.
 *   Bước 3: Gửi tọa độ và hệ số zoom vào iframe để phóng to/thu nhỏ quanh điểm trỏ chuột.
 */
window.addEventListener('wheel', (event) => {
    if (!document.querySelector('[data-side-tab="analysis"].active') || (!event.ctrlKey && !event.metaKey)) return;
    event.preventDefault();
    const frame = $('analysis-frame');
    const rect = frame.getBoundingClientRect();
    frame.contentWindow?.postMessage({
        type: 'analysis:zoom-at',
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
        factor: Math.exp(-event.deltaY * 0.0014),
    }, window.location.origin);
}, { capture: true, passive: false });

/*
 * Chức năng: Chuyển đổi khu vực làm việc theo nút được bấm trên thanh biểu tượng ngoài cùng bên trái
 *            (Explorer, Thay đổi, Lịch sử, Phân tích, GitHub).
 * Đầu vào / Đầu ra: Nhận `name` ('explorer' | 'changes' | 'history' | 'analysis' | 'github'); cập nhật hiển thị sidebar, màn hình chính và tải dữ liệu cần thiết.
 * Gọi đến đâu: Gọi `clearDiffView`, `openAnalysisView`, `loadGitHubStatus`, `switchMainTab`, `loadCommitState`, `loadLog`, `loadExplorerList`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Nếu trước đó đang mở tab Diff, dọn giao diện diff và đặt lại tab chính về `'code'`.
 *   Bước 2: Đánh dấu nút đang chọn trên thanh bên trái, ẩn/hiện cột sidebar và đúng panel con (`side-explorer`, `side-changes`, `side-history`, `side-github`).
 *   Bước 3: Nếu chọn `'analysis'` hoặc `'github'`, ẩn thanh tab chính và 3 màn hình code/diff/restore, rồi mở chế độ Phân tích hoặc tải trạng thái GitHub.
 *   Bước 4: Nếu chọn các tab Git cục bộ, hiện lại tab chính trước đó (`lastMainTab`); khi đã mở kho (`repoCwd !== null`) thì tự động tải dữ liệu tương ứng nếu chưa tải.
 */
function switchSideTab(name) {
    if (lastMainTab === 'diff') {
        clearDiffView();
        lastMainTab = 'code';
    }
    sideTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.sideTab === name));
    const isAnalysis = name === 'analysis';
    const isGitHub = name === 'github';
    // Riêng tab Phân tích chiếm toàn bộ chiều ngang nên ẩn cột sidebar
    if (sidebarEl) sidebarEl.classList.toggle('is-hidden', isAnalysis);
    $('side-explorer').classList.toggle('is-hidden', name !== 'explorer');
    $('side-changes').classList.toggle('is-hidden', name !== 'changes');
    $('side-history').classList.toggle('is-hidden', name !== 'history');
    $('side-github').classList.toggle('is-hidden', !isGitHub);

    if (mainTabsBar) mainTabsBar.classList.toggle('is-hidden', isAnalysis || isGitHub);
    $('view-analysis').classList.toggle('is-hidden', !isAnalysis);
    $('view-github').classList.toggle('is-hidden', !isGitHub);
    if (isAnalysis || isGitHub) {
        $('view-code').classList.add('is-hidden');
        $('view-diff').classList.add('is-hidden');
        $('view-restore').classList.add('is-hidden');
        if (isAnalysis) {
            openAnalysisView(false);
        } else if (typeof loadGitHubStatus === 'function') {
            loadGitHubStatus(true).catch((e) => showMsg($('github-error'), e.message, true));
        }
        return;
    }

    switchMainTab(lastMainTab);
    if (repoCwd === null) return;
    if (name === 'changes') loadCommitState().catch((e) => showMsg($('commit-result'), e.message, true));
    if (name === 'history' && !logLoadedOnce) loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    if (name === 'explorer' && !explorerLoadedOnce) loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true));
}

/*
 * Chức năng: Chuyển đổi qua lại giữa 3 tab nội dung chính ở khung giữa: Xem mã nguồn (`code`), So sánh (`diff`), và Khôi phục (`restore`).
 * Đầu vào / Đầu ra: Nhận `name` ('code' | 'diff' | 'restore'); cập nhật hiển thị các khung nội dung và tải lịch sử nếu cần.
 * Gọi đến đâu: Gọi `clearDiffView`, `loadLog`, `showMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Nếu rời khỏi tab `'diff'`, gọi `clearDiffView()` để xóa dữ liệu so sánh cũ.
 *   Bước 2: Lưu `lastMainTab = name`, bảo đảm sidebar và thanh tab chính đang hiện, đồng thời ẩn màn hình Analysis/GitHub.
 *   Bước 3: Tô sáng đúng nút tab và chỉ hiện 1 trong 3 vùng `#view-code`, `#view-diff`, `#view-restore`.
 *   Bước 4: Nếu mở tab `'restore'` mà lịch sử commit chưa được nạp lần nào, tự động gọi `loadLog(true)` để đổ danh sách commit vào ô chọn.
 */
function switchMainTab(name) {
    if (lastMainTab === 'diff' && name !== 'diff') clearDiffView();
    lastMainTab = name;
    if (sidebarEl) sidebarEl.classList.remove('is-hidden');
    if (mainTabsBar) mainTabsBar.classList.remove('is-hidden');
    $('view-analysis').classList.add('is-hidden');
    $('view-github').classList.add('is-hidden');
    mainTabBtns.forEach((btn) => btn.classList.toggle('active', btn.dataset.mainTab === name));
    $('view-code').classList.toggle('is-hidden', name !== 'code');
    $('view-diff').classList.toggle('is-hidden', name !== 'diff');
    $('view-restore').classList.toggle('is-hidden', name !== 'restore');
    if (name === 'restore' && repoCwd !== null && !logLoadedOnce) {
        loadLog(true).catch((e) => showMsg($('log-error'), e.message, true));
    }
}

/* --- Gắn sự kiện cho các nút chuyển tab và nút chọn thư mục ở màn hình Phân tích --- */
$('analysis-choose-repo').addEventListener('click', () => $('browse-open')?.click());

sideTabBtns.forEach((btn) => btn.addEventListener('click', () => switchSideTab(btn.dataset.sideTab)));
mainTabBtns.forEach((btn) => btn.addEventListener('click', () => {
    if (btn.dataset.mainTab === 'diff') openDiff('commits');
    else switchMainTab(btn.dataset.mainTab);
}));

/* --- Gắn sự kiện mở/đóng cho các hộp thoại dùng chung (Thông tin repo, Duyệt thư mục, Khôi phục, Chi tiết trạng thái) --- */
['repo-modal', 'browser', 'restore-dialog', 'status-detail-dialog'].forEach((id) => bindBackdropClose($(id)));
$('open-meta').addEventListener('click', () => $('repo-modal').showModal());
$('repo-modal-close').addEventListener('click', () => $('repo-modal').close());
$('status-detail-btn').addEventListener('click', () => {
    $('status-detail-text').textContent = lastStatusDetail;
    $('status-detail-dialog').showModal();
});
$('status-detail-close').addEventListener('click', () => $('status-detail-dialog').close());

/*
 * Chức năng: Khởi động ứng dụng ngay sau khi toàn bộ cấu trúc HTML của trang đã tải xong.
 * Đầu vào / Đầu ra: Sự kiện `DOMContentLoaded`; bố trí lại thẻ báo "Chưa phải repo Git" và nạp dữ liệu ban đầu.
 * Gọi đến đâu: Gọi `syncDiffInputs` (`compare-changes.js`), `loadCheck` & `loadIdentity` (`open-repository.js`),
 *              `loadGitHubStatus` (`github/manage-github.js`), `setStatus`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Nếu thẻ `#not-repo-card` đang nằm trong `#workspace`, đưa nó ra ngay sau `#workspace` để không bị ẩn theo workspace.
 *   Bước 2: Đồng bộ các ô nhập của chế độ so sánh (`syncDiffInputs`).
 *   Bước 3: Chạy song song 3 tác vụ khởi tạo: kiểm tra kho Git mặc định (`loadCheck`), tải danh tính Git (`loadIdentity`),
 *           và kiểm tra trạng thái đăng nhập GitHub (`loadGitHubStatus`).
 */
document.addEventListener('DOMContentLoaded', () => {
    const notRepoCard = $('not-repo-card');
    const workspace = $('workspace');
    if (notRepoCard && workspace && workspace.contains(notRepoCard)) { workspace.after(notRepoCard); }
    syncDiffInputs();
    loadCheck().catch((e) => {
        setStatus('error', e.message);
        if ($('check-error')) showMsg($('check-error'), e.message, true);
    });
    loadIdentity().catch((e) => showMsg($("identity-error"), e.message, true));
    if (typeof loadGitHubStatus === 'function') {
        loadGitHubStatus().catch(() => {});
    }
});
