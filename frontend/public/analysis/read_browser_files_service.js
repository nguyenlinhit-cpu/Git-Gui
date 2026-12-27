// Reads local folders picked via <input webkitdirectory> or dropped onto the browser window.

const IGNORED_DIRS = new Set([
  'node_modules', '.git', '.svn', '.hg', 'vendor', 'dist', 'build',
  '.next', '.nuxt', '.cache', '__pycache__', 'coverage',
]);

const BINARY_EXTS = new Set([
  'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'bmp', 'avif', 'tif', 'tiff', 'psd',
  'woff', 'woff2', 'ttf', 'otf', 'eot',
  'pdf', 'zip', 'tar', 'gz', 'tgz', 'bz2', '7z', 'rar',
  'mp3', 'mp4', 'wav', 'ogg', 'webm', 'mov', 'avi', 'mkv',
  'exe', 'dll', 'so', 'dylib', 'bin', 'wasm', 'sqlite', 'db', 'pyc', 'class', 'jar',
]);

const MAX_FILES = 2000;
const MAX_BYTES = 512 * 1024;

export function isBinaryPath(filePath) {
  const base = filePath.split('/').pop() || '';
  const dot = base.lastIndexOf('.');
  return dot > 0 && BINARY_EXTS.has(base.slice(dot + 1).toLowerCase());
}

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

export async function readDroppedFolderItems(items) {
  const entries = [];
  for (const item of items) {
    const entry = item.webkitGetAsEntry?.();
    if (entry) entries.push(entry);
  }
  const files = [];
  const extraFolders = [];
  const rootName = entries.length === 1 && entries[0].isDirectory ? entries[0].name : null;

  async function walk(entry, prefix = '') {
    if (files.length >= MAX_FILES) return;
    if (entry.isDirectory) {
      if (IGNORED_DIRS.has(entry.name)) return;
      const next = prefix ? `${prefix}/${entry.name}` : entry.name;
      if (rootName && next !== rootName) extraFolders.push(next.slice(rootName.length + 1));
      else if (!rootName && next) extraFolders.push(next);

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
