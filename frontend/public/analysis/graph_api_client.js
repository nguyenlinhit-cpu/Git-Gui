// Thin HTTP client communicating with Git-Gui PHP /api/analysis/* endpoints.

function getFetcher() {
  try {
    if (
      window.parent &&
      window.parent !== window &&
      window.parent.location.origin === window.location.origin &&
      typeof window.parent.fetch === 'function'
    ) {
      return window.parent.fetch.bind(window.parent);
    }
  } catch {
    // Cross-origin fallback
  }
  return window.fetch.bind(window);
}

async function requestJson(url, options = {}) {
  const fetcher = getFetcher();
  const targetUrl = new URL(url, window.location.origin).href;
  const res = await fetcher(targetUrl, options);
  const raw = await res.text();
  if (!raw.trim()) {
    throw new Error(`HTTP ${res.status}: Ph\u1ea3n h\u1ed3i r\u1ed7ng t\u1eeb m\u00e1y ch\u1ee7`);
  }
  let data;
  try {
    data = JSON.parse(raw);
  } catch {
    throw new Error(`HTTP ${res.status}: Ph\u1ea3n h\u1ed3i kh\u00f4ng ph\u1ea3i JSON h\u1ee3p l\u1ec7`);
  }
  if (!res.ok || !data || data.ok === false) {
    throw new Error((data && data.error) || `HTTP ${res.status}`);
  }
  return data;
}

export function fetchDefaultDirectory() {
  return Promise.resolve({ dir: null });
}

export async function fetchDemoGraph() {
  const data = await requestJson('/api/analysis/demo');
  if (!data.graph) throw new Error('Thi\u1ebfu d\u1eef li\u1ec7u graph t\u1eeb /api/analysis/demo');
  return data.graph;
}

export async function scanLocalDirectory(dir) {
  const data = await requestJson(`/api/analysis/scan?dir=${encodeURIComponent(dir)}`);
  if (!data.graph) throw new Error('Thi\u1ebfu d\u1eef li\u1ec7u graph t\u1eeb /api/analysis/scan');
  return data;
}

export async function analyzeWorkspace({ projectName, files, extraFolders = [] }) {
  const data = await requestJson('/api/analysis/analyze', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
  if (!data.graph) throw new Error('Thi\u1ebfu d\u1eef li\u1ec7u graph t\u1eeb /api/analysis/analyze');
  return data.graph;
}

export function requestWebExport({ projectName, files, extraFolders = [] }) {
  return requestJson('/api/analysis/export', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ projectName, files, extraFolders }),
  });
}
