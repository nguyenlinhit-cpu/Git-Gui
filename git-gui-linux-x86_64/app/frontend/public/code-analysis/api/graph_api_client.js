/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Lớp giao tiếp HTTP mỏng (API Client) giúp giao diện Phân tích Mã nguồn nói
 *   chuyện với các endpoint REST API `/api/analysis/*` của máy chủ backend PHP.
 * - Đóng vai trò như "người đưa thư": gửi yêu cầu quét thư mục, tải dự án mẫu,
 *   phân tích lại danh sách file hoặc xuất gói HTML, rồi kiểm tra lỗi và trả JSON sạch.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./main.js`.
 * - Gọi tới 4 API phía backend:
 *   + `GET /api/analysis/demo`
 *   + `GET /api/analysis/scan?dir=...`
 *   + `POST /api/analysis/analyze`
 *   + `POST /api/analysis/export`
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `getFetch()` ưu tiên mượn hàm `fetch` của cửa sổ cha (`window.parent`) khi chạy
 *    trong iframe của ứng dụng desktop Tauri để tự động đính kèm token phiên làm việc.
 * 2. `requestJson()` gửi yêu cầu, giải mã JSON và ném `Error` rõ ràng nếu HTTP lỗi
 *    hoặc backend báo `ok: false`.
 * 3. 4 hàm export bọc gọn từng endpoint để `main.js` gọi dễ đọc.
 * ==============================================================================
 */
// Thin HTTP client communicating with Git GUI's Codebase Analysis REST APIs.

/**
 * Chức năng: Chọn hàm `fetch` thích hợp để gửi yêu cầu HTTP (ưu tiên dùng `fetch` của cửa sổ cha cùng nguồn).
 * Đầu vào / Đầu ra: không có tham số -> trả về hàm `fetch` đã bind đúng ngữ cảnh `window`.
 * Gọi đến đâu: truy cập `window.parent.fetch` hoặc `window.fetch`.
 * Cách hoạt động:
 * - Bước 1: Kiểm tra xem trang có đang nằm trong `<iframe>` cùng tên miền không; nếu có thì mượn
 *   `window.parent.fetch` (nhờ vậy header xác thực phiên của ứng dụng Tauri desktop được gắn tự động).
 * - Bước 2: Nếu khác tên miền (bị trình duyệt chặn bằng exception) hoặc mở trực tiếp, dùng `window.fetch`.
 */
function getFetch() {
  // Reuse same-origin parent fetch so Tauri desktop session header is attached automatically.
  try {
    if (window.parent && window.parent !== window && typeof window.parent.fetch === 'function') {
      return window.parent.fetch.bind(window.parent);
    }
  } catch {
    // Fallback to local fetch when cross-origin.
  }
  return window.fetch.bind(window);
}

/**
 * Chức năng: Gửi yêu cầu HTTP và kiểm tra phản hồi JSON từ backend; ném lỗi nếu thất bại.
 * Đầu vào / Đầu ra:
 * - Nhận: `url` (đường dẫn API), `options` (tùy chọn `fetch` như `method`, `headers`, `body`).
 * - Trả về: Promise chứa đối tượng JSON thành công từ backend.
 * Gọi đến đâu: gọi `getFetch()`.
 * Cách hoạt động:
 * - Bước 1: Gọi `fetch` tới `url` và cố gắng đọc thân phản hồi thành JSON (nếu hỏng thì dùng `{}`).
 * - Bước 2: Nếu mã trạng thái HTTP không OK hoặc `data.ok === false`, ném `Error` kèm thông điệp từ server.
 * - Bước 3: Trả về `data`.
 */
async function requestJson(url, options = {}) {
  const res = await getFetch()(url, options);
  const data = await res.json().catch(() => ({}));
  if (!res.ok || data.ok === false) {
    throw new Error(data.error || `HTTP ${res.status}`);
  }
  return data;
}

/**
 * Chức năng: Lấy đồ thị kiến trúc của dự án mẫu dựng sẵn trên backend.
 * Đầu vào / Đầu ra: không có tham số -> Promise trả về đối tượng `graph`.
 * Gọi đến đâu: gọi `requestJson('/api/analysis/demo')`.
 * Cách hoạt động: gửi GET `/api/analysis/demo` và trích trả phần `data.graph`.
 */
export async function fetchDemoGraph() {
  const data = await requestJson('/api/analysis/demo');
  return data.graph;
}

/**
 * Chức năng: Yêu cầu backend quét một thư mục dự án trên máy tính cục bộ.
 * Đầu vào / Đầu ra: nhận `dir` (đường dẫn tuyệt đối thư mục) -> Promise trả về `{ graph, extraFolders, ... }`.
 * Gọi đến đâu: gọi `requestJson('/api/analysis/scan?dir=...')`.
 * Cách hoạt động: mã hóa an toàn tham số đường dẫn bằng `encodeURIComponent` rồi gửi GET tới API quét.
 */
export function scanLocalDirectory(dir) {
  return requestJson(`/api/analysis/scan?dir=${encodeURIComponent(dir)}`);
}

/**
 * Chức năng: Gửi toàn bộ danh sách file và thư mục từ trình duyệt lên backend để phân tích lại liên kết mã nguồn.
 * Đầu vào / Đầu ra:
 * - Nhận: đối tượng `{ projectName, files, extraFolders }`.
 * - Trả về: Promise chứa đối tượng `graph` mới sau khi phân tích.
 * Gọi đến đâu: gọi `requestJson('/api/analysis/analyze', { method: 'POST', ... })`.
 * Cách hoạt động: đóng gói dữ liệu thành JSON gửi bằng POST tới `/api/analysis/analyze` và trả về `data.graph`.
 */
export async function analyzeWorkspace({ projectName, files, extraFolders = [] }) {
  const data = await requestJson('/api/analysis/analyze', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
  return data.graph;
}

/**
 * Chức năng: Yêu cầu backend đóng gói sơ đồ hiện tại thành gói web chạy offline
 *   (gồm 1 file HTML duy nhất và bộ 3 file `index.html`, `styles.css`, `diagram.js`).
 * Đầu vào / Đầu ra:
 * - Nhận: đối tượng `{ projectName, files, extraFolders }`.
 * - Trả về: Promise chứa `{ singleHtml, files: { '../index.html', 'styles.css', 'diagram.js' } }`.
 * Gọi đến đâu: gọi `requestJson('/api/analysis/export', { method: 'POST', ... })`.
 * Cách hoạt động: gửi POST JSON lên `/api/analysis/export` và trả thẳng kết quả gói xuất cho `download_export_service.js`.
 */
export function requestWebExport({ projectName, files, extraFolders = [] }) {
  return requestJson('/api/analysis/export', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
}
