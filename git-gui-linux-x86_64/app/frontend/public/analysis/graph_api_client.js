// Thin HTTP client communicating with Git GUI's Codebase Analysis REST APIs.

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

async function requestJson(url, options = {}) {
  const res = await getFetch()(url, options);
  const data = await res.json().catch(() => ({}));
  if (!res.ok || data.ok === false) {
    throw new Error(data.error || `HTTP ${res.status}`);
  }
  return data;
}

export async function fetchDemoGraph() {
  const data = await requestJson('/api/analysis/demo');
  return data.graph;
}

export function scanLocalDirectory(dir) {
  return requestJson(`/api/analysis/scan?dir=${encodeURIComponent(dir)}`);
}

export async function analyzeWorkspace({ projectName, files, extraFolders = [] }) {
  const data = await requestJson('/api/analysis/analyze', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
  return data.graph;
}

export function requestWebExport({ projectName, files, extraFolders = [] }) {
  return requestJson('/api/analysis/export', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
}
