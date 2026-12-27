// Handles browser downloads and File System Access directory saving for backend-built export bundles.

function triggerDownload(filename, content, mimeType) {
  const blob = new Blob([content], { type: mimeType });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 4000);
}

export function downloadSingleHtml(projectName, singleHtml) {
  const slug = (projectName || 'codebase').replace(/[^a-zA-Z0-9_-]+/g, '-');
  triggerDownload(`${slug}-constellation.html`, singleHtml, 'text/html;charset=utf-8');
}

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
      if (err && err.name === 'AbortError') return { mode: 'cancelled' };
    }
  }

  const entries = [
    ['index.html', filesMap['index.html'], 'text/html;charset=utf-8'],
    ['styles.css', filesMap['styles.css'], 'text/css;charset=utf-8'],
    ['diagram.js', filesMap['diagram.js'], 'application/javascript;charset=utf-8'],
  ];
  entries.forEach(([name, content, mime], idx) => {
    setTimeout(() => triggerDownload(name, content, mime), idx * 180);
  });
  return { mode: 'downloads' };
}
