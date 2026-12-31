/**
 * Làm gì: Đọc và gửi dữ liệu giữa màn hình sơ đồ với phần phân tích mã nguồn trên máy.
 * Dùng đến:
 * - backend/src/Http/CodeAnalysis/AnalysisController.php: nhận yêu cầu quét mã nguồn, tạo sơ đồ và tải bản sơ đồ xem ngoại tuyến.
 */

// Thin HTTP client communicating with Git GUI's Codebase Analysis REST APIs.

/**
 * Làm gì: Chọn hàm fetch thích hợp để gửi yêu cầu HTTP (ưu tiên dùng fetch của cửa sổ cha cùng nguồn).
 * Cách làm:
 * 1. Kiểm tra xem trang có đang nằm trong <iframe> cùng tên miền không; nếu có thì mượn window.parent.fetch (nhờ vậy header xác thực phiên của ứng dụng Tauri desktop được gắn tự động).
 * 2. Nếu khác tên miền (bị trình duyệt chặn bằng exception) hoặc mở trực tiếp, dùng window.fetch.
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
 * Làm gì: Gửi yêu cầu HTTP và kiểm tra phản hồi JSON (văn bản dữ liệu theo tên và giá trị) từ phần máy chủ; ném lỗi nếu thất bại.
 * Cách làm:
 * 1. Gọi fetch tới url và cố gắng đọc thân phản hồi thành JSON (nếu hỏng thì dùng {}).
 * 2. Nếu mã trạng thái HTTP không OK hoặc data.ok === sai, ném Error kèm thông điệp từ server.
 * 3. Đưa ra kết quả dữ liệu.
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
 * Làm gì: Lấy đồ thị kiến trúc của dự án mẫu dựng sẵn trên phần máy chủ.
 */
export async function fetchDemoGraph() {
  const data = await requestJson('/api/analysis/demo');
  return data.graph;
}

/**
 * Làm gì: Yêu cầu phần máy chủ quét một thư mục dự án trên máy tính cục bộ.
 */
export function scanLocalDirectory(dir) {
  return requestJson(`/api/analysis/scan?dir=${encodeURIComponent(dir)}`);
}

/**
 * Làm gì: Gửi toàn bộ danh sách tệp và thư mục từ trình duyệt lên phần máy chủ để phân tích lại liên kết mã nguồn.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Gửi toàn bộ danh sách tệp và thư mục từ trình duyệt lên phần máy chủ để phân tích lại liên kết mã nguồn.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 * Dùng đến:
 * - backend/src/Http/CodeAnalysis/AnalysisController.php: nhận yêu cầu quét mã nguồn, tạo sơ đồ và tải bản sơ đồ xem ngoại tuyến.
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
 * Làm gì: Yêu cầu phần máy chủ đóng gói sơ đồ hiện tại thành gói web chạy offline (gồm 1 tệp HTML duy nhất và bộ 3 tệp index.html, styles.css, diagram.js).
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Yêu cầu phần máy chủ đóng gói sơ đồ hiện tại thành gói web chạy offline (gồm 1 tệp HTML duy nhất và bộ 3 tệp index.html, styles.css, diagram.js).
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 * Dùng đến:
 * - backend/src/Http/CodeAnalysis/AnalysisController.php: nhận yêu cầu quét mã nguồn, tạo sơ đồ và tải bản sơ đồ xem ngoại tuyến.
 */
export function requestWebExport({ projectName, files, extraFolders = [] }) {
  return requestJson('/api/analysis/export', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
}
