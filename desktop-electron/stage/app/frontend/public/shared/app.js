'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/shared/app.js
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
 *   - Giao tiếp với iframe `code-analysis/index.html` thông qua `postMessage`.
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
let lastStatusDetail = '';   // Nội dung chi tiết đầy đủ của thông báo trạng thái gần nhất (dùng khi xem lỗi dài)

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
