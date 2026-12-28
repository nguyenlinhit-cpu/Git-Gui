// Renders the cosmic constellation canvas: nested hulls, directional edges, nodes, and labels.

import { LANG_STYLE, DIR_OUT_COLOR, DIR_IN_COLOR } from './node_styles.js';
import { drawFolderDiamond, drawLeafNode } from './draw_nodes_service.js';

const hullPaths = new WeakMap();

function hullPath(points) {
  let path = hullPaths.get(points);
  if (path) return path;
  path = new Path2D();
  const n = points.length;
  path.moveTo((points[n - 1].x + points[0].x) * 0.5, (points[n - 1].y + points[0].y) * 0.5);
  for (let i = 0; i < n; i++) {
    const curr = points[i], next = points[(i + 1) % n];
    path.quadraticCurveTo(curr.x, curr.y, (curr.x + next.x) * 0.5, (curr.y + next.y) * 0.5);
  }
  path.closePath();
  hullPaths.set(points, path);
  return path;
}

function drawCosmicBackdrop(ctx, w, h) {
  ctx.fillStyle = '#050914';
  ctx.fillRect(0, 0, w, h);

  const g1 = ctx.createRadialGradient(w * 0.14, h * 0.12, 10, w * 0.14, h * 0.12, w * 0.55);
  g1.addColorStop(0, 'rgba(13, 86, 106, 0.30)');
  g1.addColorStop(0.55, 'rgba(9, 42, 62, 0.10)');
  g1.addColorStop(1, 'rgba(5, 9, 20, 0)');
  ctx.fillStyle = g1;
  ctx.fillRect(0, 0, w, h);

  const g2 = ctx.createRadialGradient(w * 0.88, h * 0.85, 10, w * 0.88, h * 0.85, w * 0.48);
  g2.addColorStop(0, 'rgba(84, 30, 82, 0.24)');
  g2.addColorStop(0.55, 'rgba(34, 18, 54, 0.08)');
  g2.addColorStop(1, 'rgba(5, 9, 20, 0)');
  ctx.fillStyle = g2;
  ctx.fillRect(0, 0, w, h);
}

function createLabelGrid(cellSize = 64) {
  const cells = new Map();
  const keysFor = (box) => {
    const keys = [];
    for (let x = Math.floor(box.x1 / cellSize); x <= Math.floor(box.x2 / cellSize); x++) {
      for (let y = Math.floor(box.y1 / cellSize); y <= Math.floor(box.y2 / cellSize); y++) keys.push(`${x},${y}`);
    }
    return keys;
  };
  return {
    overlaps(box) {
      const candidates = new Set();
      for (const key of keysFor(box)) for (const placed of cells.get(key) || []) candidates.add(placed);
      for (const placed of candidates) {
        if (box.x1 < placed.x2 && box.x2 > placed.x1 && box.y1 < placed.y2 && box.y2 > placed.y1) return true;
      }
      return false;
    },
    add(box) {
      for (const key of keysFor(box)) {
        if (!cells.has(key)) cells.set(key, []);
        cells.get(key).push(box);
      }
    },
  };
}

function drawNestedHulls(ctx, graph, hulls, camera, options, hl) {
  const invZ = 1 / Math.sqrt(camera.zoom);
  const placedHullLabels = [];
  const sorted = graph.folders.slice().sort((a, b) => a.depth - b.depth);

  for (const folder of sorted) {
    if (folder.depth === 0 && !options.showRootHull) continue;
    const hull = hulls.get(folder.id);
    if (!hull || hull.length < 3) continue;

    const isFocused = options.focusedFolderId === folder.id;
    const isLit = !hl || hl.litNodes.has(folder.id);
    const isRoot = folder.depth === 0;

    ctx.save();
    const path = hullPath(hull);
    ctx.globalAlpha = isLit ? (isFocused ? 1.0 : (isRoot ? 0.42 : Math.max(0.55, 0.95 - folder.depth * 0.08))) : 0.22;
    ctx.fillStyle = isRoot ? 'rgba(56, 189, 248, 0.025)' : folder.color.fill;
    ctx.fill(path);

    const dashLen = isRoot ? 9 : Math.max(4, 7 - folder.depth);
    ctx.setLineDash([dashLen * invZ, (isRoot ? 7 : 5) * invZ]);
    ctx.strokeStyle = isRoot ? 'rgba(100, 145, 195, 0.32)' : folder.color.stroke;
    ctx.globalAlpha = isLit ? (isFocused ? 0.95 : (isRoot ? 0.5 : 0.56)) : 0.16;
    ctx.lineWidth = (isFocused ? 2.0 : isRoot ? 1.15 : 1.35) * invZ;
    ctx.stroke(path);
    ctx.restore();

    if (camera.zoom > 0.25 && folder.totalFiles > 0) {
      let topPt = hull[0];
      for (const p of hull) if (p.y < topPt.y) topPt = p;
      const fSize = Math.max(10, 11.5 * invZ);
      const text = `${folder.name}  ·  ${folder.totalFiles}`;
      ctx.save();
      ctx.font = `500 ${fSize}px "JetBrains Mono", ui-monospace, monospace`;
      const tw = ctx.measureText(text).width;
      let ly = topPt.y - 9 * invZ;
      for (let tries = 0; tries < 4; tries++) {
        const box = { x1: topPt.x - tw * 0.5 - 4 * invZ, y1: ly - fSize, x2: topPt.x + tw * 0.5 + 4 * invZ, y2: ly + 2 * invZ };
        if (!placedHullLabels.some(b => box.x1 < b.x2 && box.x2 > b.x1 && box.y1 < b.y2 && box.y2 > b.y1)) {
          placedHullLabels.push(box);
          ctx.textAlign = 'center';
          ctx.textBaseline = 'bottom';
          ctx.globalAlpha = isLit ? (isRoot ? 0.55 : 0.88) : 0.2;
          ctx.fillStyle = isRoot ? '#94a3b8' : folder.color.label;
          ctx.fillText(text, topPt.x, ly);
          break;
        }
        ly -= (fSize + 5 * invZ);
      }
      ctx.restore();
    }
  }
}

function drawEdges(ctx, graph, camera, options, hl, focusedEdge, view) {
  const { edges, nodeMap } = graph;
  const invZ = 1 / Math.sqrt(camera.zoom);

  if (options.showStructure) {
    const batches = new Map();
    for (let i = 0; i < edges.length; i++) {
      const e = edges[i];
      if (e.kind === 'dependency') continue;
      const s = nodeMap.get(e.source), t = nodeMap.get(e.target);
      if (!s || !t || s._hidden || t._hidden) continue;
      if (Math.max(s.x, t.x) < view.left || Math.min(s.x, t.x) > view.right
        || Math.max(s.y, t.y) < view.top || Math.min(s.y, t.y) > view.bottom) continue;
      const hierarchy = e.kind === 'hierarchy';
      const lit = !hl || hl.litEdges.has(i);
      const key = `${hierarchy}:${lit}`;
      if (!batches.has(key)) batches.set(key, {hierarchy, lit, segments: []});
      batches.get(key).segments.push(s, t);
    }
    ctx.save();
    for (const {hierarchy, lit, segments} of batches.values()) {
      ctx.beginPath();
      for (let i = 0; i < segments.length; i += 2) {
        ctx.moveTo(segments[i].x, segments[i].y);
        ctx.lineTo(segments[i + 1].x, segments[i + 1].y);
      }
      ctx.strokeStyle = hierarchy
        ? (lit ? 'rgba(52, 211, 153, 0.22)' : 'rgba(52, 211, 153, 0.04)')
        : (lit ? 'rgba(130, 170, 215, 0.14)' : 'rgba(130, 170, 215, 0.03)');
      ctx.lineWidth = (hierarchy ? 1.1 : 0.85) * invZ;
      ctx.stroke();
    }
    ctx.restore();
  }

  if (!options.showDeps) return;
  const edgeLabels = [];
  const activeId = hl?.active?.id || null;

  for (let i = 0; i < edges.length; i++) {
    const e = edges[i];
    if (e.kind !== 'dependency') continue;
    const s = nodeMap.get(e.source);
    const t = nodeMap.get(e.target);
    if (!s || !t || s._hidden || t._hidden) continue;

    const isFocused = focusedEdge && focusedEdge.source === e.source && focusedEdge.target === e.target;
    const isLit = !hl || hl.litEdges.has(i) || isFocused;
    const isApiEdge = Boolean(e.isApi || t.kind === 'api');
    const isDbEdge = e.edgeType === 'db-fk' || e.edgeType === 'db-view' || e.edgeType === 'sql-query' || e.edgeType === 'sql-ddl';
    const baseStyle = isApiEdge ? LANG_STYLE.api : (isDbEdge ? LANG_STYLE.db : (LANG_STYLE[s.lang] || LANG_STYLE.other));
    const isIncoming = activeId && e.target === activeId;
    const isOutgoing = activeId && e.source === activeId;
    const dirColor = isIncoming ? DIR_IN_COLOR : (isOutgoing ? DIR_OUT_COLOR : baseStyle.color);

    const bend = s.folderId === t.folderId ? 0.06 : 0.11;
    const cx = (s.x + t.x) * 0.5 - (t.y - s.y) * bend;
    const cy = (s.y + t.y) * 0.5 + (t.x - s.x) * bend;
    if (Math.max(s.x, t.x, cx) < view.left || Math.min(s.x, t.x, cx) > view.right
      || Math.max(s.y, t.y, cy) < view.top || Math.min(s.y, t.y, cy) > view.bottom) continue;

    ctx.save();
    ctx.beginPath();
    ctx.moveTo(s.x, s.y);
    ctx.quadraticCurveTo(cx, cy, t.x, t.y);
    if (isApiEdge && !isFocused) ctx.setLineDash([5 * invZ, 3.5 * invZ]);
    if (isFocused) {
      ctx.shadowColor = dirColor;
      ctx.shadowBlur = 14;
      ctx.strokeStyle = dirColor;
      ctx.globalAlpha = 1.0;
      ctx.lineWidth = 2.8 * invZ;
    } else {
      ctx.strokeStyle = isLit ? dirColor : 'rgba(100, 130, 175, 0.25)';
      ctx.globalAlpha = focusedEdge ? 0.10 : (hl ? (isLit ? 0.90 : 0.06) : (isApiEdge ? 0.52 : 0.32));
      ctx.lineWidth = (hl && isLit ? (isApiEdge ? 2.0 : 1.75) : (isApiEdge ? 1.3 : 1.0)) * invZ;
    }
    ctx.stroke();

    if ((hl && isLit) || isFocused || isApiEdge || e.edgeType === 'db-fk') {
      const angle = Math.atan2(t.y - cy, t.x - cx);
      const ax = t.x - Math.cos(angle) * 11 * invZ;
      const ay = t.y - Math.sin(angle) * 11 * invZ;
      const head = (isFocused ? 9.0 : (hl && isLit ? 7.2 : 5)) * invZ;
      ctx.beginPath();
      ctx.moveTo(ax, ay);
      ctx.lineTo(ax - Math.cos(angle - 0.45) * head, ay - Math.sin(angle - 0.45) * head);
      ctx.lineTo(ax - Math.cos(angle + 0.45) * head, ay - Math.sin(angle + 0.45) * head);
      ctx.closePath();
      ctx.fillStyle = dirColor;
      ctx.globalAlpha = isFocused ? 1.0 : (hl && isLit ? 0.96 : 0.65);
      ctx.fill();
    }
    ctx.restore();

    if (isFocused || (hl && isLit && edgeLabels.length < 10)) {
      const firstRef = (e.refs || [])[0];
      const text = firstRef?.method
        ? `${firstRef.method}${isFocused && firstRef.endpoint ? ' · ' + firstRef.endpoint.slice(0, 28) : ''}`
        : (e.edgeType === 'php-include' ? 'include'
          : e.edgeType === 'php-use' ? 'use'
          : e.edgeType === 'php-redirect' ? 'redirect'
          : e.edgeType === 'html-form' ? 'FORM'
          : e.edgeType === 'js-import' ? 'import'
          : e.edgeType === 'js-call' ? (firstRef?.endpoint || 'call')
          : e.edgeType === 'css-import' ? '@import' : null);
      if (text) {
        edgeLabels.push({
          x: 0.25 * s.x + 0.5 * cx + 0.25 * t.x,
          y: 0.25 * s.y + 0.5 * cy + 0.25 * t.y,
          text, color: dirColor, border: dirColor,
          priority: isFocused ? 2 : (isApiEdge ? 1 : 0),
        });
      }
    }
  }

  edgeLabels.sort((a, b) => b.priority - a.priority);
  for (const lbl of edgeLabels) {
    ctx.save();
    const fs = 9.5 * invZ;
    ctx.font = `600 ${fs}px "JetBrains Mono", ui-monospace, monospace`;
    const tw = ctx.measureText(lbl.text).width;
    const bw = tw + 10 * invZ;
    const bh = fs + 4 * invZ;
    ctx.fillStyle = 'rgba(6, 10, 22, 0.90)';
    ctx.beginPath();
    ctx.roundRect(lbl.x - bw * 0.5, lbl.y - bh * 0.5, bw, bh, 4 * invZ);
    ctx.fill();
    ctx.strokeStyle = lbl.border;
    ctx.lineWidth = 0.85 * invZ;
    ctx.stroke();
    ctx.fillStyle = lbl.color;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(lbl.text, lbl.x, lbl.y);
    ctx.restore();
  }
}

export function renderConstellationCanvas({ ctx, width, height, dpr, graph, hulls, camera, options, hl, focusedEdge }) {
  ctx.save();
  ctx.scale(dpr, dpr);
  drawCosmicBackdrop(ctx, width, height);
  if (!graph) { ctx.restore(); return; }

  const q = options.searchQuery.trim().toLowerCase();
  ctx.translate(camera.x, camera.y);
  ctx.scale(camera.zoom, camera.zoom);

  drawNestedHulls(ctx, graph, hulls, camera, options, hl);
  const view = {
    left: (-camera.x - 80) / camera.zoom, right: (width - camera.x + 80) / camera.zoom,
    top: (-camera.y - 80) / camera.zoom, bottom: (height - camera.y + 80) / camera.zoom,
  };
  drawEdges(ctx, graph, camera, options, hl, focusedEdge, view);

  const labelCandidates = [];
  for (const n of graph.nodes) {
    if (n._hidden) continue;
    const labelMargin = n.name.length * 8 / Math.sqrt(camera.zoom);
    if (n.x + labelMargin < view.left || n.x - labelMargin > view.right
      || n.y < view.top || n.y > view.bottom) continue;
    if (n.kind === 'folder' && n.depth === 0 && !options.showRootHull) continue;
    const isActive = hl && hl.active.id === n.id;
    const isLit = !hl || hl.litNodes.has(n.id);
    const isSearchHit = q && n._matched;

    ctx.save();
    ctx.globalAlpha = ((hl && !isLit) || (q && !isSearchHit && !isActive)) ? 0.18 : 1.0;
    if (n.kind === 'folder') {
      drawFolderDiamond(ctx, n, camera.zoom, isActive);
      if (camera.zoom > 0.28 || isActive || isSearchHit) {
        labelCandidates.push({ node: n, priority: isActive ? 100 : (90 - n.depth * 5), isFolder: true });
      }
    } else {
      drawLeafNode(ctx, n, camera.zoom, isActive || isSearchHit);
      const importance = (n.inDegree + n.outDegree) * 2 + (isActive ? 100 : 0) + (isSearchHit ? 80 : 0) + (hl && isLit ? 55 : 0);
      if (options.showAllLabels || isActive || isSearchHit || (hl && isLit) || camera.zoom > 0.62 || importance >= 6) {
        labelCandidates.push({ node: n, priority: importance, isFolder: false });
      }
    }
    ctx.restore();
  }

  labelCandidates.sort((a, b) => b.priority - a.priority);
  const placedLabels = createLabelGrid();
  const invZ = 1 / Math.sqrt(camera.zoom);
  for (const item of labelCandidates) {
    const n = item.node;
    const isActive = hl && hl.active.id === n.id;
    const isLit = !hl || hl.litNodes.has(n.id);
    const isSearchHit = q && n._matched;
    const forceShow = item.isFolder || isActive || isSearchHit || (hl && isLit) || options.showAllLabels;

    const fontSize = (item.isFolder ? 11.5 : 10.5) * invZ;
    ctx.font = `${item.isFolder ? 600 : 400} ${fontSize}px "JetBrains Mono", ui-monospace, monospace`;
    const boxW = ctx.measureText(n.name).width + 10 * invZ;
    const boxH = fontSize + 5 * invZ;
    const ly = n.y + (item.isFolder ? 14 : 11) * invZ;
    const box = { x1: n.x - boxW * 0.5, y1: ly, x2: n.x + boxW * 0.5, y2: ly + boxH };

    if (!forceShow && placedLabels.overlaps(box)) continue;
    placedLabels.add(box);

    ctx.save();
    ctx.globalAlpha = (hl && !isLit) ? 0.16 : 0.96;
    ctx.fillStyle = item.isFolder ? 'rgba(4, 14, 18, 0.84)' : 'rgba(6, 10, 20, 0.78)';
    ctx.beginPath();
    ctx.roundRect(box.x1, box.y1, boxW, boxH, 3.5 * invZ);
    ctx.fill();
    if (isActive || isSearchHit) {
      ctx.strokeStyle = item.isFolder ? '#34d399' : (LANG_STYLE[n.lang]?.color || '#38bdf8');
      ctx.lineWidth = 0.9 * invZ;
      ctx.stroke();
    }
    ctx.fillStyle = item.isFolder ? '#4ade80' : (isActive || isSearchHit ? '#f8fafc' : '#cbd5e1');
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillText(n.name, n.x, ly + 2.1 * invZ);
    ctx.restore();
  }

  ctx.restore();
}
