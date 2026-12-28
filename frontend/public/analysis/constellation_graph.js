// Interactive constellation graph controller: manages camera, pointer events, and animation loop.

import { initializeHierarchicalLayout, computeNestedHulls } from './compute_layout_service.js';
import { stepClusterPhysics } from './step_physics_service.js';
import { renderConstellationCanvas } from './render_canvas_service.js';
import { renderMinimap } from './render_minimap_service.js';

const MAX_PHYSICS_NODES = 500;
const canvasPixelRatio = () => Math.min(3, Math.max(window.devicePixelRatio || 1, 2));

function hydrateGraph(rawGraph) {
  const folderMap = new Map(rawGraph.folders.map(f => [f.id, f]));
  const nodeMap = new Map(rawGraph.nodes.map(n => [n.id, n]));
  return { ...rawGraph, folderMap, nodeMap };
}

function pointInPolygon(x, y, poly) {
  let inside = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const xi = poly[i].x, yi = poly[i].y;
    const xj = poly[j].x, yj = poly[j].y;
    const intersects = ((yi > y) !== (yj > y)) && (x < ((xj - xi) * (y - yi)) / ((yj - yi) || 1e-9) + xi);
    if (intersects) inside = !inside;
  }
  return inside;
}

export class ConstellationGraph {
  constructor(canvas, minimapCanvas, callbacks = {}) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.minimap = minimapCanvas;
    this.mctx = minimapCanvas.getContext('2d');
    this.callbacks = callbacks;

    this.graph = null;
    this.radii = new Map();
    this.hulls = new Map();
    this.adjOut = new Map();
    this.adjIn = new Map();
    this.camera = { x: 0, y: 0, zoom: 0.9 };
    this.targetCamera = null;

    this.options = {
      showDeps: true,
      showStructure: true,
      showAllLabels: false,
      showRootHull: true,
      enabledLangs: new Set(['php', 'js', 'html', 'css', 'sql', 'db', 'api', 'other']),
      searchQuery: '',
      focusedFolderId: null,
      collapsedFolders: new Set(),
    };

    this.hoveredNode = null;
    this.selectedNode = null;
    this.focusedEdge = null;
    this.draggingNode = null;
    this.isPanning = false;
    this.isMinimapDragging = false;
    this.dragStart = { x: 0, y: 0 };
    this.downPos = { x: 0, y: 0 };
    this.panStart = { x: 0, y: 0 };
    this.pointerMoved = false;
    this.alpha = 0;
    this.dpr = canvasPixelRatio();
    this.dirty = true;
    this.framePending = false;

    this._bindEvents();
    this.resize();
    this._scheduleFrame();
  }

  setGraph(rawGraph) {
    this.graph = hydrateGraph(rawGraph);
    this.hullHitFolders = this.graph.folders.filter(folder => folder.depth > 0).sort((a, b) => b.depth - a.depth);
    this.pendingHover = null;
    this.hullsDirty = false;
    this.selectedNode = null;
    this.hoveredNode = null;
    this.focusedEdge = null;
    this.options.focusedFolderId = null;

    this.adjOut = new Map();
    this.adjIn = new Map();
    for (const n of this.graph.nodes) {
      this.adjOut.set(n.id, new Set());
      this.adjIn.set(n.id, new Set());
    }
    for (const e of this.graph.edges) {
      if (e.kind === 'dependency') {
        this.adjOut.get(e.source)?.add(e.target);
        this.adjIn.get(e.target)?.add(e.source);
      }
    }

    this.radii = initializeHierarchicalLayout(this.graph);
    this._applyFilters(false);

    // shortcut: larger graphs keep the radial layout, raise the limit when collision physics is spatially indexed.
    if (this.graph.nodes.length <= MAX_PHYSICS_NODES) {
      this.alpha = 1.0;
      for (let i = 0; i < 140; i++) {
        stepClusterPhysics(this.graph, this.radii, this.alpha);
        this.alpha *= 0.972;
      }
    }
    this.hulls = computeNestedHulls(this.graph);
    this.fitToView(false);
    this.alpha = this.graph.nodes.length <= MAX_PHYSICS_NODES ? 0.25 : 0;
    this._invalidate();
    return this.graph;
  }

  _applyFilters(updateHulls = true) {
    if (!this.graph) return;
    const q = this.options.searchQuery.trim().toLowerCase();
    for (const n of this.graph.nodes) {
      let folderId = n.kind === 'folder' ? this.graph.folderMap.get(n.id)?.parentId : n.folderId;
      let hiddenByCollapse = false;
      while (folderId) {
        if (this.options.collapsedFolders.has(folderId)) { hiddenByCollapse = true; break; }
        folderId = this.graph.folderMap.get(folderId)?.parentId;
      }
      if (n.kind === 'file' || n.kind === 'api' || n.kind === 'db') {
        n._hidden = hiddenByCollapse || !this.options.enabledLangs.has(n.lang);
        n._matched = q ? (n.name.toLowerCase().includes(q) || n.path.toLowerCase().includes(q)) : false;
      } else {
        n._hidden = hiddenByCollapse;
        n._matched = q ? n.name.toLowerCase().includes(q) : false;
      }
    }
    if (updateHulls) { this.hulls = computeNestedHulls(this.graph); this.hullsDirty = false; }
    this._invalidate();
  }

  setOptions(partial) {
    Object.assign(this.options, partial);
    this._applyFilters('enabledLangs' in partial || 'collapsedFolders' in partial);
  }
  setFolderCollapsed(folderId, collapsed) {
    if (collapsed) this.options.collapsedFolders.add(folderId);
    else this.options.collapsedFolders.delete(folderId);
    this._applyFilters();
  }
  setFocusedEdge(sourceId, targetId) {
    this.focusedEdge = (sourceId && targetId) ? { source: sourceId, target: targetId } : null;
    this._invalidate();
  }

  toggleLanguage(lang) {
    if (this.options.enabledLangs.has(lang)) this.options.enabledLangs.delete(lang);
    else this.options.enabledLangs.add(lang);
    this._applyFilters();
  }

  focusFolder(folderId) {
    if (!this.graph) return;
    this.options.focusedFolderId = folderId;
    if (!folderId) { this.fitToView(true); return; }
    const hull = this.hulls.get(folderId);
    if (!hull || hull.length === 0) {
      const hub = this.graph.nodeMap.get(folderId);
      if (hub) this._animateCameraToBounds(hub.x - 120, hub.y - 120, hub.x + 120, hub.y + 120, true);
      return;
    }
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    for (const p of hull) {
      if (p.x < minX) minX = p.x; if (p.y < minY) minY = p.y;
      if (p.x > maxX) maxX = p.x; if (p.y > maxY) maxY = p.y;
    }
    this._animateCameraToBounds(minX, minY, maxX, maxY, true);
  }

  selectNodeById(nodeId, opts = {}) {
    if (!this.graph) return;
    const node = this.graph.nodeMap.get(nodeId);
    if (!node) return;
    this.selectedNode = node;
    this.focusedEdge = null;
    this.callbacks.onSelect?.(node, opts);
    this._animateCameraToBounds(node.x - 220, node.y - 180, node.x + 220, node.y + 180, true);
    this._invalidate();
  }

  fitToView(animate = true) {
    if (!this.graph || this.graph.nodes.length === 0) return;
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    for (const hull of this.hulls.values()) {
      for (const p of hull) {
        if (p.x < minX) minX = p.x; if (p.y < minY) minY = p.y;
        if (p.x > maxX) maxX = p.x; if (p.y > maxY) maxY = p.y;
      }
    }
    if (!Number.isFinite(minX)) {
      for (const n of this.graph.nodes) {
        if (n.x < minX) minX = n.x; if (n.y < minY) minY = n.y;
        if (n.x > maxX) maxX = n.x; if (n.y > maxY) maxY = n.y;
      }
    }
    this._animateCameraToBounds(minX - 60, minY - 60, maxX + 60, maxY + 60, animate);
  }

  _zoomAt(sx, sy, factor) {
    this.targetCamera = null;
    const nextZoom = Math.min(3.5, Math.max(0.14, this.camera.zoom * factor));
    const ratio = nextZoom / this.camera.zoom;
    this.camera.x = sx - (sx - this.camera.x) * ratio;
    this.camera.y = sy - (sy - this.camera.y) * ratio;
    this.camera.zoom = nextZoom;
    this._invalidate();
  }

  exportPNG() {
    const a = document.createElement('a');
    a.href = this.canvas.toDataURL('image/png');
    a.download = `${this.graph?.projectName || 'codebase'}-constellation.png`;
    a.click();
  }

  resize() {
    this.dpr = canvasPixelRatio();
    this.width = this.canvas.clientWidth || window.innerWidth;
    this.height = this.canvas.clientHeight || window.innerHeight;
    this.canvas.width = Math.round(this.width * this.dpr);
    this.canvas.height = Math.round(this.height * this.dpr);
    this.mWidth = this.minimap.clientWidth || 180;
    this.mHeight = this.minimap.clientHeight || 124;
    this.minimap.width = Math.round(this.mWidth * this.dpr);
    this.minimap.height = Math.round(this.mHeight * this.dpr);
    this._invalidate();
  }

  _animateCameraToBounds(minX, minY, maxX, maxY, animate) {
    const bw = Math.max(120, maxX - minX);
    const bh = Math.max(120, maxY - minY);
    const padX = this.width > 720 ? 150 : 50;
    const zoom = Math.min(2.2, (this.width - padX * 2) / bw, (this.height - 180) / bh);
    const hasFileDrawer = this.selectedNode && this.selectedNode.kind === 'file';
    const bias = this.width > 1050 ? (hasFileDrawer ? -110 : 75) : 0;
    const target = {
      zoom,
      x: this.width * 0.5 + bias - ((minX + maxX) * 0.5) * zoom,
      y: this.height * 0.5 - ((minY + maxY) * 0.5) * zoom,
    };
    if (animate && (!this.graph || this.graph.nodes.length <= MAX_PHYSICS_NODES)) {
      this.targetCamera = target;
      this._scheduleFrame();
    } else { this.camera = target; this.targetCamera = null; this._invalidate(); }
  }

  _syncCanvasSize() {
    const cw = this.canvas.clientWidth || window.innerWidth;
    const ch = this.canvas.clientHeight || window.innerHeight;
    const dpr = canvasPixelRatio();
    if (cw > 0 && ch > 0 && (cw !== this.width || ch !== this.height || dpr !== this.dpr)) {
      this.resize();
    }
  }

  _hitTest(sx, sy) {
    if (!this.graph) return null;
    this._syncCanvasSize();
    let best = null;
    let bestScore = Infinity;
    for (const n of this.graph.nodes) {
      if (n._hidden) continue;
      if (n.kind === 'folder' && n.depth === 0 && !this.options.showRootHull) continue;
      const nsx = n.x * this.camera.zoom + this.camera.x;
      const nsy = n.y * this.camera.zoom + this.camera.y;
      const hitPx = n.kind === 'folder' ? 22 : 16;
      const dx = sx - nsx;
      const dy = sy - nsy;
      const d2 = dx * dx + dy * dy;
      if (d2 <= hitPx * hitPx) {
        const score = d2 / (hitPx * hitPx);
        if (score < bestScore) { bestScore = score; best = n; }
      }
    }
    return best;
  }

  _hitTestFolderHull(sx, sy) {
    if (!this.graph) return null;
    const wx = (sx - this.camera.x) / this.camera.zoom;
    const wy = (sy - this.camera.y) / this.camera.zoom;
    // Prefer deepest (innermost) non-root folder whose convex hull contains the point.
    for (const folder of this.hullHitFolders) {
      if (this.graph.nodeMap.get(folder.id)?._hidden) continue;
      const hull = this.hulls.get(folder.id);
      if (!hull || hull.length < 3) continue;
      if (pointInPolygon(wx, wy, hull)) {
        return this.graph.nodeMap.get(folder.id) || null;
      }
    }
    return null;
  }

  _moveSubtree(folderId, dx, dy) {
    const folder = this.graph.folderMap.get(folderId);
    if (!folder) return;
    for (const fid of folder.directFileIds) {
      const n = this.graph.nodeMap.get(fid);
      if (n) { n.x += dx; n.y += dy; }
    }
    for (const cid of folder.childFolderIds) {
      const ch = this.graph.nodeMap.get(cid);
      if (ch) { ch.x += dx; ch.y += dy; }
      this._moveSubtree(cid, dx, dy);
    }
  }

  _getHighlightState() {
    const active = this.hoveredNode || this.selectedNode;
    if (!active) return null;
    const litNodes = new Set([active.id]);
    const litEdges = new Set();

    if (active.kind === 'folder') {
      const addSub = (fid) => {
        litNodes.add(fid);
        const f = this.graph.folderMap.get(fid);
        if (!f) return;
        for (const id of f.directFileIds) litNodes.add(id);
        for (const cid of f.childFolderIds) addSub(cid);
      };
      addSub(active.id);
      this.graph.edges.forEach((e, i) => { if (litNodes.has(e.source) && litNodes.has(e.target)) litEdges.add(i); });
    } else {
      for (const t of this.adjOut.get(active.id) || []) litNodes.add(t);
      for (const s of this.adjIn.get(active.id) || []) litNodes.add(s);
      let curr = active.folderId;
      while (curr) { litNodes.add(curr); curr = this.graph.folderMap.get(curr)?.parentId; }
      this.graph.edges.forEach((e, i) => {
        if ((e.kind === 'dependency' && (e.source === active.id || e.target === active.id)) || (e.kind !== 'dependency' && e.target === active.id)) {
          litEdges.add(i);
        }
      });
    }
    return { active, litNodes, litEdges };
  }

  _paintNow() {
    this._syncCanvasSize();
    if (this.hullsDirty) {
      this.hulls = computeNestedHulls(this.graph);
      this.hullsDirty = false;
    }
    renderConstellationCanvas({
      ctx: this.ctx, width: this.width, height: this.height, dpr: this.dpr,
      graph: this.graph, hulls: this.hulls, camera: this.camera,
      options: this.options, hl: this._getHighlightState(), focusedEdge: this.focusedEdge,
    });
    this._minimapBounds = renderMinimap({
      ctx: this.mctx, width: this.mWidth, height: this.mHeight, dpr: this.dpr,
      graph: this.graph, hulls: this.hulls, camera: this.camera,
      mainWidth: this.width, mainHeight: this.height,
    });
  }

  _scheduleFrame() {
    if (this.framePending) return;
    this.framePending = true;
    requestAnimationFrame(() => this._loop());
  }

  _invalidate() {
    this.dirty = true;
    this._scheduleFrame();
  }

  _loop() {
    this.framePending = false;
    let moving = false;
    if (this.pendingHover) {
      const { x, y } = this.pendingHover;
      this.pendingHover = null;
      const hovered = this._hitTest(x, y);
      if (hovered !== this.hoveredNode) { this.hoveredNode = hovered; this.dirty = true; }
      this.canvas.style.cursor = (hovered || this._hitTestFolderHull(x, y)) ? 'pointer' : 'grab';
    }
    if (this.targetCamera) {
      this.camera.x += (this.targetCamera.x - this.camera.x) * 0.14;
      this.camera.y += (this.targetCamera.y - this.camera.y) * 0.14;
      this.camera.zoom += (this.targetCamera.zoom - this.camera.zoom) * 0.14;
      moving = true;
      if (Math.abs(this.camera.x - this.targetCamera.x) < 0.4 && Math.abs(this.camera.y - this.targetCamera.y) < 0.4) {
        this.camera = { ...this.targetCamera };
        this.targetCamera = null;
      }
    }
    if (this.graph && this.alpha >= 0.003) {
      stepClusterPhysics(this.graph, this.radii, this.alpha);
      this.alpha *= 0.972;
      this.hullsDirty = true;
      moving = true;
    }
    if (this.dirty || moving) this._paintNow();
    this.dirty = false;
    if (this.targetCamera || this.alpha >= 0.003) this._scheduleFrame();
  }

  _bindEvents() {
    window.addEventListener('resize', () => this.resize());
    if (typeof ResizeObserver === 'function') {
      new ResizeObserver(() => this.resize()).observe(this.canvas);
    }
    const cancelDrag = () => {
      if (this.draggingNode) { this.draggingNode._pinned = false; this.draggingNode = null; }
      this.isPanning = false;
    };
    this.canvas.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      try { this.canvas.setPointerCapture(e.pointerId); } catch {}
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      this.targetCamera = null;
      this.pendingHover = null;
      this.pointerMoved = false;
      this.downPos = { x: sx, y: sy };
      this.dragStart = { x: sx, y: sy };
      const hit = this._hitTest(sx, sy);
      if (hit) { this.draggingNode = hit; hit._pinned = true; }
      else { this.isPanning = true; this.panStart = { x: this.camera.x, y: this.camera.y }; }
    });
    this.canvas.addEventListener('pointermove', (e) => {
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      if (this.draggingNode) {
        if (!this.pointerMoved && Math.hypot(sx - this.downPos.x, sy - this.downPos.y) <= 6) return;
        this.pointerMoved = true;
        const dx = (sx - this.dragStart.x) / this.camera.zoom;
        const dy = (sy - this.dragStart.y) / this.camera.zoom;
        this.dragStart = { x: sx, y: sy };
        this.draggingNode.x += dx; this.draggingNode.y += dy;
        this.draggingNode.vx = 0; this.draggingNode.vy = 0;
        if (this.draggingNode.kind === 'folder') this._moveSubtree(this.draggingNode.id, dx, dy);
        this.hullsDirty = true;
        this.alpha = this.graph.nodes.length <= MAX_PHYSICS_NODES ? Math.max(this.alpha, 0.08) : 0;
        this._invalidate();
        return;
      }
      if (this.isPanning) {
        const dx = sx - this.downPos.x, dy = sy - this.downPos.y;
        if (!this.pointerMoved && Math.hypot(dx, dy) <= 6) return;
        this.pointerMoved = true;
        this.camera.x = this.panStart.x + dx; this.camera.y = this.panStart.y + dy;
        this._invalidate();
        return;
      }
      this.pendingHover = { x: sx, y: sy };
      this._scheduleFrame();
    });
    this.canvas.addEventListener('pointerup', (e) => {
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      if (this.draggingNode) {
        const clicked = !this.pointerMoved ? this.draggingNode : null;
        this.draggingNode._pinned = false; this.draggingNode = null;
        if (clicked) { this.selectedNode = this.selectedNode === clicked ? null : clicked; this.callbacks.onSelect?.(this.selectedNode); }
      } else if (this.isPanning) {
        this.isPanning = false;
        if (!this.pointerMoved) {
          const hullFolder = this._hitTestFolderHull(sx, sy);
          this.selectedNode = hullFolder && this.selectedNode !== hullFolder ? hullFolder : null;
          this.callbacks.onSelect?.(this.selectedNode);
        }
      }
      this._invalidate();
    });
    this.canvas.addEventListener('pointercancel', cancelDrag);
    this.canvas.addEventListener('dblclick', (e) => {
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      const hit = this._hitTest(sx, sy) || this._hitTestFolderHull(sx, sy);
      if (hit?.kind === 'folder') this.focusFolder(hit.id);
      else if (!hit) this.fitToView(true);
    });
    this.canvas.addEventListener('wheel', (e) => {
      e.preventDefault(); this.targetCamera = null;
      const r = this.canvas.getBoundingClientRect();
      const sx = e.clientX - r.left, sy = e.clientY - r.top;
      this._zoomAt(sx, sy, Math.exp(-e.deltaY * 0.0014));
    }, { passive: false });
    window.addEventListener('gesturestart', (e) => {
      e.preventDefault();
      this.gestureScale = e.scale || 1;
    }, { passive: false, capture: true });
    window.addEventListener('gesturechange', (e) => {
      e.preventDefault();
      const scale = e.scale || 1;
      const rect = this.canvas.getBoundingClientRect();
      const x = Number.isFinite(e.clientX) && e.clientX !== 0 ? e.clientX : rect.left + rect.width / 2;
      const y = Number.isFinite(e.clientY) && e.clientY !== 0 ? e.clientY : rect.top + rect.height / 2;
      this._zoomAt(x - rect.left, y - rect.top, scale / (this.gestureScale || scale));
      this.gestureScale = scale;
    }, { passive: false, capture: true });
    window.addEventListener('gestureend', () => { this.gestureScale = 1; }, true);

    window.addEventListener('wheel', (e) => {
      if ((!e.ctrlKey && !e.metaKey) || this.canvas.contains(e.target)) return;
      e.preventDefault();
      const r = this.canvas.getBoundingClientRect();
      this._zoomAt(e.clientX - r.left, e.clientY - r.top, Math.exp(-e.deltaY * 0.0014));
    }, { passive: false, capture: true });
    window.addEventListener('keydown', (e) => {
      if (!e.ctrlKey && !e.metaKey) return;
      const key = e.key.toLowerCase();
      if (key === '0' || e.code === 'Numpad0') {
        e.preventDefault();
        this.fitToView(true);
      } else if (key === '+' || key === '=' || e.code === 'NumpadAdd') {
        e.preventDefault();
        this._zoomAt(this.width * 0.5, this.height * 0.5, 1.2);
      } else if (key === '-' || key === '_' || e.code === 'NumpadSubtract') {
        e.preventDefault();
        this._zoomAt(this.width * 0.5, this.height * 0.5, 1 / 1.2);
      }
    }, { capture: true });

    const panMini = (e) => {
      const b = this._minimapBounds;
      if (!b) return;
      const r = this.minimap.getBoundingClientRect();
      const wx = b.minX + (e.clientX - r.left - b.padX) / b.scale;
      const wy = b.minY + (e.clientY - r.top - b.padY) / b.scale;
      this.targetCamera = null;
      this.camera.x = this.width * 0.5 - wx * this.camera.zoom;
      this.camera.y = this.height * 0.5 - wy * this.camera.zoom;
      this._invalidate();
    };
    this.minimap.addEventListener('pointerdown', (e) => { this.isMinimapDragging = true; this.minimap.setPointerCapture(e.pointerId); panMini(e); });
    this.minimap.addEventListener('pointermove', (e) => { if (this.isMinimapDragging) panMini(e); });
    this.minimap.addEventListener('pointerup', () => { this.isMinimapDragging = false; });
  }
}
