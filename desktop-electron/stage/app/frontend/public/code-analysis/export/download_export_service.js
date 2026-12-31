/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Dịch vụ lưu và tải xuống các gói sơ đồ đã được backend đóng gói sẵn:
 *   + Xuất 1 file HTML duy nhất chạy ngoại tuyến (offline).
 *   + Hoặc lưu bộ 3 file web tách rời (`index.html`, `styles.css`, `diagram.js`)
 *     vào một thư mục trên máy (hoặc tự động tải từng file nếu trình duyệt không
 *     hỗ trợ chọn thư mục).
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./main.js` khi người dùng bấm "Xuất 1 file HTML" hoặc
 *   "Xuất bộ HTML + CSS + JS" trong menu Xuất.
 * - Dùng các API chuẩn của trình duyệt: `Blob`, `URL.createObjectURL`,
 *   `window.showDirectoryPicker` (File System Access API).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `downloadSingleHtml`: làm sạch tên dự án làm tên file rồi kích hoạt tải xuống 1 file `.html`.
 * 2. `saveSeparateWebFiles`: ưu tiên mở hộp thoại chọn thư mục để ghi thẳng 3 file vào cùng chỗ;
 *    nếu trình duyệt không hỗ trợ hoặc gặp lỗi không phải do người dùng bấm Hủy thì chuyển sang
 *    tải xuống lần lượt 3 file cách nhau 180ms.
 * ==============================================================================
 */
// Handles browser downloads and File System Access directory saving for backend-built export bundles.

/**
 * Chức năng: Kích hoạt trình duyệt tải một chuỗi văn bản xuống máy dưới dạng file.
 * Đầu vào / Đầu ra:
 * - Nhận: `filename` (tên file lưu), `content` (nội dung văn bản), `mimeType` (kiểu MIME, vd `text/html`).
 * - Trả về: không trả về giá trị; mở lượt tải file của trình duyệt.
 * Gọi đến đâu: dùng `Blob`, `URL.createObjectURL`, `document.createElement('a')`, `URL.revokeObjectURL`.
 * Cách hoạt động:
 * - Bước 1: Đóng gói chuỗi nội dung thành `Blob` và tạo đường dẫn tạm trong bộ nhớ trình duyệt.
 * - Bước 2: Gắn thẻ `<a>` ẩn có thuộc tính `download`, giả lập cú click để tải rồi gỡ thẻ ngay.
 * - Bước 3: Hẹn sau 4 giây giải phóng đường dẫn tạm khỏi RAM (`revokeObjectURL`).
 */
function triggerDownload(filename, content, mimeType) {
  const blob = new Blob([content], { type: mimeType });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  // Chờ 4 giây để trình duyệt kịp bắt đầu tải xong rồi mới giải phóng bộ nhớ tạm
  setTimeout(() => URL.revokeObjectURL(url), 4000);
}

/**
 * Chức năng: Tải xuống gói sơ đồ dạng 1 file HTML duy nhất chạy độc lập không cần mạng.
 * Đầu vào / Đầu ra:
 * - Nhận: `projectName` (tên dự án), `singleHtml` (toàn bộ mã HTML do backend dựng sẵn).
 * - Trả về: không trả về giá trị; tải file `<ten-du-an>-constellation.html`.
 * Gọi đến đâu: gọi `triggerDownload`.
 * Cách hoạt động: đổi các ký tự đặc biệt trong tên dự án thành dấu gạch ngang `-` cho an toàn tên file, rồi gọi `triggerDownload`.
 */
export function downloadSingleHtml(projectName, singleHtml) {
  const slug = (projectName || 'codebase').replace(/[^a-zA-Z0-9_-]+/g, '-');
  triggerDownload(`${slug}-constellation.html`, singleHtml, 'text/html;charset=utf-8');
}

/**
 * Chức năng: Lưu bộ 3 file web tách rời (`index.html`, `styles.css`, `diagram.js`) xuống máy người dùng.
 * Đầu vào / Đầu ra:
 * - Nhận: `filesMap` (đối tượng ánh xạ tên file -> nội dung chuỗi).
 * - Trả về: Promise trả về `{ mode: 'directory' | 'cancelled' | 'downloads' }` để `main.js` hiện thông báo phù hợp.
 * Gọi đến đâu: gọi `window.showDirectoryPicker` (nếu trình duyệt hỗ trợ) hoặc dự phòng bằng `triggerDownload`.
 * Cách hoạt động:
 * - Bước 1: Nếu trình duyệt hỗ trợ `showDirectoryPicker` (Chrome/Edge mới), mở cửa sổ chọn thư mục đích
 *   và ghi trực tiếp từng file vào đó; nếu người dùng bấm Hủy (`AbortError`) thì dừng và trả `{ mode: 'cancelled' }`.
 * - Bước 2: Nếu trình duyệt không hỗ trợ (Firefox/Safari) hoặc lỗi quyền ghi, rơi về chế độ tải từng file
 *   cách nhau 180ms để tránh bị trình duyệt chặn tải nhiều file cùng lúc.
 */
export async function saveSeparateWebFiles(filesMap) {
  if (typeof window.showDirectoryPicker === 'function') {
    try {
      const dirHandle = await window.showDirectoryPicker({ mode: 'readwrite' });
      for (const [name, content] of Object.entries(filesMap)) {
        const fh = await dirHandle.getFileHandle(name, { create: true });
        const writable = await fh.createWritable();
        await writable.write(content);
        await writable.close();
      }
      return { mode: 'directory' };
    } catch (err) {
      // Người dùng chủ động đóng hộp thoại chọn thư mục -> không tải dự phòng
      if (err && err.name === 'AbortError') return { mode: 'cancelled' };
    }
  }

  // Dự phòng: tải lần lượt 3 file cách nhau 180ms để trình duyệt không chặn pop-up tải hàng loạt
  const entries = [
    ['../index.html', filesMap['../index.html'], 'text/html;charset=utf-8'],
    ['styles.css', filesMap['styles.css'], 'text/css;charset=utf-8'],
    ['diagram.js', filesMap['diagram.js'], 'application/javascript;charset=utf-8'],
  ];
  entries.forEach(([name, content, mime], idx) => {
    setTimeout(() => triggerDownload(name, content, mime), idx * 180);
  });
  return { mode: 'downloads' };
}
