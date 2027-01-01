/**
 * Làm gì: Lưu sơ đồ thành tệp HTML hoặc bộ tệp xem được khi không có mạng.
 */

// Handles browser downloads and File System Access directory saving for backend-built export bundles.

/**
 * Làm gì: Cho trình duyệt tải dữ liệu thành tệp có tên đã chọn.
 * Cách làm:
 * 1. Tạo địa chỉ tạm cho dữ liệu và bấm liên kết tải.
 * 2. Sau một khoảng chờ, thu hồi địa chỉ tạm để giải phóng bộ nhớ.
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
 * Làm gì: Tải xuống gói sơ đồ dạng 1 tệp HTML duy nhất chạy độc lập không cần mạng.
 */
export function downloadSingleHtml(projectName, singleHtml) {
  const slug = (projectName || 'codebase').replace(/[^a-zA-Z0-9_-]+/g, '-');
  triggerDownload(`${slug}-constellation.html`, singleHtml, 'text/html;charset=utf-8');
}

/**
 * Làm gì: Lưu bản xem sơ đồ thành các tệp web riêng.
 * Cách làm:
 * 1. Nếu trình duyệt cho phép chọn thư mục, ghi từng tệp vào thư mục đó.
 * 2. Nếu không hỗ trợ, tải từng tệp qua liên kết; người dùng hủy thì dừng lưu.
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
