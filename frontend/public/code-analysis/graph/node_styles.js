/**
 * Làm gì: Giữ màu và tên hiển thị cho từng loại tệp cùng các kiểu đường nối.
 */

// Visual palette, node shapes, and edge badge labels for the constellation canvas.

// Bảng định nghĩa màu sắc, quầng sáng, tên hiển thị và hình khối cho từng loại ngôn ngữ / nút
export const LANG_STYLE = {
  php:    { color: '#38bdf8', glow: 'rgba(56, 189, 248, 0.55)', label: 'PHP',      shape: 'square' },
  js:     { color: '#fbbf24', glow: 'rgba(251, 191, 36, 0.55)', label: 'JS',       shape: 'triangle' },
  html:   { color: '#fb7185', glow: 'rgba(251, 113, 133, 0.55)', label: 'HTML',    shape: 'diamond-ring' },
  css:    { color: '#a78bfa', glow: 'rgba(167, 139, 250, 0.55)', label: 'CSS',     shape: 'ring' },
  sql:    { color: '#2dd4bf', glow: 'rgba(45, 212, 191, 0.55)', label: 'SQL',      shape: 'square' },
  db:     { color: '#14b8a6', glow: 'rgba(20, 184, 166, 0.72)', label: 'DB Table', shape: 'cylinder' },
  api:    { color: '#f472b6', glow: 'rgba(244, 114, 182, 0.70)', label: 'API',     shape: 'hexagon' },
  other:  { color: '#94a3b8', glow: 'rgba(148, 163, 184, 0.45)', label: 'Khác',    shape: 'dot' },
  folder: { color: '#34d399', glow: 'rgba(52, 211, 153, 0.65)', label: 'Folder',   shape: 'folder' },
};

// Nhãn rút gọn hiển thị trên bảng Inspector cho từng loại quan hệ phụ thuộc mã nguồn
export const EDGE_TYPE_LABELS = {
  'api-call': 'API',
  'html-form': 'Form',
  'php-include': 'include',
  'php-use': 'use',
  'php-class': 'class',
  'php-redirect': 'redirect',
  'js-import': 'import',
  'js-call': 'call',
  'js-fetch': 'fetch',
  'html-link': 'link',
  'css-import': '@import',
  'css-asset': 'asset',
  'db-fk': 'FK',
  'db-view': 'VIEW',
  'sql-ddl': 'SQL DDL',
  'sql-query': 'SQL',
};

// Màu đường mũi tên khi 1 nút đang được chọn: xanh dương = gọi đi (outgoing), vàng = được gọi (incoming)
export const DIR_OUT_COLOR = '#38bdf8';
export const DIR_IN_COLOR = '#facc15';
