/**
 * Làm gì: Đọc những tệp hoặc thư mục người dùng chọn và kéo thả vào màn hình sơ đồ.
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
 * Làm gì: Kiểm tra một đường dẫn tệp có phải là tệp nhị phân (không đọc được dạng chữ) hay không.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Kiểm tra một đường dẫn tệp có phải là tệp nhị phân (không đọc được dạng chữ) hay không.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
export function isBinaryPath(filePath) {
  const base = filePath.split('/').pop() || '';
  const dot = base.lastIndexOf('.');
  return dot > 0 && BINARY_EXTS.has(base.slice(dot + 1).toLowerCase());
}

/**
 * Làm gì: Đọc các tệp người dùng chọn thành dữ liệu dự án.
 * Cách làm:
 * 1. Lấy đường dẫn tương đối và bỏ qua các mục không phù hợp.
 * 2. Đọc nội dung các tệp văn bản rồi gom kết quả theo dự án.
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
 * Làm gì: Đọc thư mục người dùng kéo thả vào trang.
 * Cách làm:
 * 1. Duyệt các mục được thả và đọc hết các đợt kết quả của thư mục con.
 * 2. Bỏ qua tệp không phù hợp, đọc văn bản và gom dữ liệu dự án.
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

  /**
   * Làm gì: Đọc lần lượt các phần bên trong thư mục được kéo thả.
   * Cách làm:
   * 1. Nếu là tệp thì đọc thông tin và nội dung trong giới hạn cho phép.
   * 2. Nếu là thư mục thì đọc các nhóm mục bên trong và đi tiếp vào từng phần.
   */
  async function walk(entry, prefix = '') {
    if (files.length >= MAX_FILES) return;
    if (entry.isDirectory) {
      if (IGNORED_DIRS.has(entry.name)) return;
      const next = prefix ? `${prefix}/${entry.name}` : entry.name;
      if (rootName && next !== rootName) extraFolders.push(next.slice(rootName.length + 1));
      else if (!rootName && next) extraFolders.push(next);

      // FileSystemDirectoryReader.readEntries có thể trả về từng đợt nhỏ, cần lặp cho đến khi rỗng
      const reader = entry.createReader();
      /**
       * Làm gì: Đọc nhóm mục tiếp theo trong thư mục người dùng kéo thả.
       */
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
