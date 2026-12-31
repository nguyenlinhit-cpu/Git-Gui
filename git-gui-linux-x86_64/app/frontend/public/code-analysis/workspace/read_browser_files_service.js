/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Dịch vụ đọc toàn bộ cây thư mục và nội dung file ngay trong trình duyệt khi
 *   người dùng kéo-thả thư mục dự án vào cửa sổ (hoặc chọn qua ô chọn thư mục).
 * - Tự động lọc bỏ các thư mục rác/thư viện khổng lồ (`node_modules`, `.git`,
 *   `vendor`, `dist`...) và không đọc nội dung chữ đối với file nhị phân (ảnh,
 *   font, file nén, video...) hoặc file quá lớn (> 512 KB) để tránh treo trình duyệt.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `./main.js` (`readDroppedFolderItems` khi thả thư mục và `isBinaryPath`
 *   khi tạo/đổi tên file trên cây).
 * - Dùng các API Web chuẩn: `DataTransferItem.webkitGetAsEntry`, `FileSystemDirectoryReader`, `File.text()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `isBinaryPath`: kiểm tra phần mở rộng của file có nằm trong danh sách nhị phân không.
 * 2. `readBrowserFileList`: đọc danh sách từ `<input type="file" webkitdirectory>` song song bằng `Promise.all`.
 * 3. `readDroppedFolderItems`: duyệt đệ quy từng thư mục/file được kéo-thả (đọc từng lô của
 *    `reader.readEntries` cho đến hết) và đóng gói thành `{ projectName, files, extraFolders }`
 *    gửi thẳng lên API `/api/analysis/analyze`.
 * ==============================================================================
 */
// Reads local folders picked via <input webkitdirectory> or dropped onto the browser window.

// Danh sách thư mục hệ thống / thư viện phụ thuộc cần bỏ qua để không làm quá tải sơ đồ
const IGNORED_DIRS = new Set([
  'node_modules', '.git', '.svn', '.hg', 'vendor', 'dist', 'build',
  '.next', '.nuxt', '.cache', '__pycache__', 'coverage',
]);

// Danh sách đuôi file nhị phân (ảnh, font, nén, âm thanh/video, thực thi) — không đọc thành text
const BINARY_EXTS = new Set([
  'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'bmp', 'avif', 'tif', 'tiff', 'psd',
  'woff', 'woff2', 'ttf', 'otf', 'eot',
  'pdf', 'zip', 'tar', 'gz', 'tgz', 'bz2', '7z', 'rar',
  'mp3', 'mp4', 'wav', 'ogg', 'webm', 'mov', 'avi', 'mkv',
  'exe', 'dll', 'so', 'dylib', 'bin', 'wasm', 'sqlite', 'db', 'pyc', 'class', 'jar',
]);

// Giới hạn an toàn: tối đa 2000 file và chỉ đọc nội dung văn bản cho file <= 512 KB
const MAX_FILES = 2000;
const MAX_BYTES = 512 * 1024;

/**
 * Chức năng: Kiểm tra một đường dẫn file có phải là file nhị phân (không đọc được dạng chữ) hay không.
 * Đầu vào / Đầu ra: nhận `filePath` (chuỗi đường dẫn) -> trả về `true` nếu là file nhị phân, ngược lại `false`.
 * Gọi đến đâu: tra cứu tập hằng `BINARY_EXTS`.
 * Cách hoạt động: tách tên file cuối cùng sau dấu `/`, lấy phần đuôi sau dấu `.` cuối cùng (chữ thường) rồi đối chiếu với `BINARY_EXTS`.
 */
export function isBinaryPath(filePath) {
  const base = filePath.split('/').pop() || '';
  const dot = base.lastIndexOf('.');
  return dot > 0 && BINARY_EXTS.has(base.slice(dot + 1).toLowerCase());
}

/**
 * Chức năng: Đọc danh sách file thu được từ ô chọn thư mục của trình duyệt (`<input webkitdirectory>`).
 * Đầu vào / Đầu ra:
 * - Nhận: `fileList` (đối tượng `FileList`).
 * - Trả về: Promise chứa `{ projectName, files, extraFolders: [] }` sẵn sàng gửi lên backend phân tích.
 * Gọi đến đâu: gọi `isBinaryPath` và `File.prototype.text()`.
 * Cách hoạt động:
 * - Bước 1: Lọc bỏ mọi file nằm trong thư mục bị cấm (`IGNORED_DIRS`) và cắt tối đa `MAX_FILES` file.
 * - Bước 2: Đọc song song nội dung văn bản cho các file không phải nhị phân và kích thước <= `MAX_BYTES`.
 * - Bước 3: Lấy tên thư mục gốc từ phần đầu của `webkitRelativePath` làm `projectName`.
 */
export async function readBrowserFileList(fileList) {
  const valid = Array.from(fileList)
    .filter(f => !(f.webkitRelativePath || f.name).split('/').some(seg => IGNORED_DIRS.has(seg)))
    .slice(0, MAX_FILES);

  const files = await Promise.all(valid.map(async (f) => {
    const rel = f.webkitRelativePath || f.name;
    const binary = isBinaryPath(rel);
    return {
      path: rel,
      size: f.size,
      isBinary: binary,
      content: !binary && f.size <= MAX_BYTES ? await f.text() : '',
    };
  }));
  const projectName = valid[0]?.webkitRelativePath?.split('/')[0] || 'project';
  return { projectName, files, extraFolders: [] };
}

/**
 * Chức năng: Duyệt đệ quy toàn bộ file và thư mục (kể cả thư mục rỗng) mà người dùng vừa kéo-thả vào trình duyệt.
 * Đầu vào / Đầu ra:
 * - Nhận: `items` (`DataTransferItemList` từ sự kiện `drop`).
 * - Trả về: Promise chứa `{ projectName, files, extraFolders }` gửi cho `analyzeWorkspace`.
 * Gọi đến đâu: gọi `item.webkitGetAsEntry()`, `entry.createReader()`, `entry.file()`, `isBinaryPath`.
 * Cách hoạt động:
 * - Bước 1: Chuyển các `DataTransferItem` sang `FileSystemEntry`; nếu thả đúng 1 thư mục thì lấy tên nó làm `rootName`.
 * - Bước 2: Gọi hàm đệ quy `walk(entry, prefix)`:
 *   + Nếu là thư mục: bỏ qua nếu thuộc `IGNORED_DIRS`, ghi vào `extraFolders`, rồi lặp `reader.readEntries()`
 *     (vì trình duyệt chỉ trả từng lô ~100 mục một lần) cho tới khi lô rỗng.
 *   + Nếu là file: chuẩn hóa đường dẫn tương đối (bỏ tiền tố `rootName/`), đọc text nếu không phải nhị phân và <= 512 KB.
 * - Bước 3: Trả về gói dữ liệu đầy đủ cho backend phân tích.
 */
export async function readDroppedFolderItems(items) {
  const entries = [];
  for (const item of items) {
    const entry = item.webkitGetAsEntry?.();
    if (entry) entries.push(entry);
  }
  const files = [];
  const extraFolders = [];
  const rootName = entries.length === 1 && entries[0].isDirectory ? entries[0].name : null;

  // Hàm đệ quy đi sâu vào từng thư mục và thu thập từng file cho đến khi chạm ngưỡng MAX_FILES
  async function walk(entry, prefix = '') {
    if (files.length >= MAX_FILES) return;
    if (entry.isDirectory) {
      if (IGNORED_DIRS.has(entry.name)) return;
      const next = prefix ? `${prefix}/${entry.name}` : entry.name;
      if (rootName && next !== rootName) extraFolders.push(next.slice(rootName.length + 1));
      else if (!rootName && next) extraFolders.push(next);

      // FileSystemDirectoryReader.readEntries có thể trả về từng đợt nhỏ, cần lặp cho đến khi rỗng
      const reader = entry.createReader();
      const readBatch = () => new Promise(resolve => reader.readEntries(resolve));
      let batch = await readBatch();
      while (batch.length > 0) {
        for (const child of batch) await walk(child, next);
        batch = await readBatch();
      }
    } else if (entry.isFile) {
      const full = prefix ? `${prefix}/${entry.name}` : entry.name;
      const rel = rootName && full.startsWith(rootName + '/') ? full.slice(rootName.length + 1) : full;
      const binary = isBinaryPath(rel);
      const file = await new Promise(resolve => entry.file(resolve));
      const content = !binary && file.size <= MAX_BYTES ? await file.text() : '';
      files.push({ path: rel, content, size: file.size, isBinary: binary });
    }
  }

  for (const entry of entries) await walk(entry);
  return { projectName: rootName || entries[0]?.name || 'project', files, extraFolders };
}
