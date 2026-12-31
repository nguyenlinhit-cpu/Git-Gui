// Computes hierarchical radial layout coordinates and bottom-up nested convex hulls.

export function convexHull(points) {
  if (points.length <= 2) return points.slice();
  const pts = points.slice().sort((a, b) => (a.x === b.x ? a.y - b.y : a.x - b.x));
  const cross = (o, a, b) => (a.x - o.x) * (b.y - o.y) - (a.y - o.y) * (b.x - o.x);

  const lower = [];
  for (const p of pts) {
    while (lower.length >= 2 && cross(lower[lower.length - 2], lower[lower.length - 1], p) <= 0) lower.pop();
    lower.push(p);
  }
  const upper = [];
  for (let i = pts.length - 1; i >= 0; i--) {
    const p = pts[i];
    while (upper.length >= 2 && cross(upper[upper.length - 2], upper[upper.length - 1], p) <= 0) upper.pop();
    upper.push(p);
  }
  upper.pop();
  lower.pop();
  return lower.concat(upper);
}

export function buildPaddedHull(points, padding = 34) {
  if (!points || points.length === 0) return [];
  const expanded = [];
  const steps = points.length <= 2 ? 12 : 8;
  for (const p of points) {
    for (let i = 0; i < steps; i++) {
      const a = (i / steps) * Math.PI * 2;
      expanded.push({ x: p.x + Math.cos(a) * padding, y: p.y + Math.sin(a) * padding });
    }
  }
  return convexHull(expanded);
}

export function computeNestedHulls(graph) {
  const hulls = new Map();
  const { folderMap, nodeMap } = graph;

  const visit = (folderId) => {
    const folder = folderMap.get(folderId);
    if (!folder) return [];
    if (nodeMap.get(folderId)?._hidden) { hulls.set(folderId, []); return []; }

    const pts = [];
    const hub = nodeMap.get(folder.id);
    if (hub && Number.isFinite(hub.x) && Number.isFinite(hub.y)) pts.push({ x: hub.x, y: hub.y });

    for (const fileId of folder.directFileIds) {
      const n = nodeMap.get(fileId);
      if (n && !n._hidden && Number.isFinite(n.x) && Number.isFinite(n.y)) pts.push({ x: n.x, y: n.y });
    }
    for (const childId of folder.childFolderIds) {
      for (const p of visit(childId)) pts.push(p);
    }

    if (pts.length === 0) {
      hulls.set(folderId, []);
      return [];
    }
    const isLeaf = folder.childFolderIds.length === 0;
    const pad = folder.depth === 0 ? 34 : (isLeaf ? 34 : 26);
    const hull = buildPaddedHull(pts, pad);
    hulls.set(folderId, hull);
    return hull;
  };

  visit(graph.rootFolderId);
  return hulls;
}

export function initializeHierarchicalLayout(graph) {
  const { folderMap, nodeMap, rootFolderId } = graph;
  const radii = new Map();

  const calcRadius = (folderId) => {
    const f = folderMap.get(folderId);
    let childArea = 0;
    let maxChildR = 0;
    for (const cid of f.childFolderIds) {
      const cr = calcRadius(cid);
      childArea += cr * cr * 1.45;
      if (cr > maxChildR) maxChildR = cr;
    }
    const directCount = f.directFileIds.length;
    const directR = directCount > 0 ? Math.max(55, 32 + Math.sqrt(directCount) * 34) : 36;
    const packedR = Math.max(directR, Math.sqrt(childArea + directR * directR) * 1.18, maxChildR + 58);
    radii.set(folderId, packedR);
    return packedR;
  };
  calcRadius(rootFolderId);

  const placeFolder = (folderId, cx, cy, startAngle) => {
    const f = folderMap.get(folderId);
    const hub = nodeMap.get(folderId);
    hub.x = cx;
    hub.y = cy;
    hub.vx = 0;
    hub.vy = 0;
    hub._radius = radii.get(folderId);

    const df = f.directFileIds;
    const fileRingR = df.length <= 1 ? 42 : Math.max(52, Math.min(115, 30 + df.length * 10));
    df.forEach((fid, idx) => {
      const n = nodeMap.get(fid);
      const ring = Math.floor(idx / 12);
      const countInRing = Math.min(12, df.length - ring * 12);
      const angle = startAngle + ((idx % 12) / Math.max(1, countInRing)) * Math.PI * 2 + ring * 0.4;
      const r = fileRingR + ring * 44;
      n.x = cx + Math.cos(angle) * r;
      n.y = cy + Math.sin(angle) * r;
      n.vx = 0;
      n.vy = 0;
    });

    const children = f.childFolderIds;
    if (children.length === 0) return;

    const totalWeight = children.reduce((acc, cid) => acc + radii.get(cid), 0);
    const parentR = radii.get(folderId);
    let cursor = startAngle;

    children.forEach((cid, i) => {
      const cr = radii.get(cid);
      const span = (cr / totalWeight) * Math.PI * 2;
      const midAngle = cursor + span * 0.5;
      cursor += span;

      const orbitDist = children.length === 1
        ? Math.max(70, cr * 0.45)
        : Math.max(cr + 65, parentR * 0.56);
      placeFolder(cid, cx + Math.cos(midAngle) * orbitDist, cy + Math.sin(midAngle) * orbitDist, midAngle - 0.5 + i * 0.25);
    });
  };

  placeFolder(rootFolderId, 0, 0, -Math.PI * 0.35);
  return radii;
}
