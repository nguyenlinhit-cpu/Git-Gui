/**
 * Làm gì: Điều chỉnh vị trí các điểm để các cụm trên sơ đồ ít chồng lên nhau.
 */

// Runs one tick of hierarchical force-directed cluster physics.

/**
 * Làm gì: Kiểm tra một thư mục có nằm phía trên thư mục khác trong cây hay không.
 * Cách làm:
 * 1. Đi lần lượt từ thư mục con lên các thư mục cha.
 * 2. Dừng khi gặp thư mục cần tìm hoặc đã đến gốc.
 */
function isAncestor(folderMap, ancId, descId) {
  let cur = folderMap.get(descId)?.parentId;
  while (cur) {
    if (cur === ancId) return true;
    cur = folderMap.get(cur)?.parentId;
  }
  return false;
}

/**
 * Làm gì: Chạy 1 nhịp mô phỏng vật lý để cập nhật vận tốc (vx, vy) và vị trí (x, y) của các nút không bị ghim (_pinned), theo mức năng lượng hiện tại alpha.
 * Cách làm:
 * 1. Đọc dữ liệu cùng các lựa chọn hiện tại.
 * 2. Chạy 1 nhịp mô phỏng vật lý để cập nhật vận tốc (vx, vy) và vị trí (x, y) của các nút không bị ghim (_pinned), theo mức năng lượng hiện tại alpha.
 * 3. Cập nhật kết quả để nơi gọi hoặc phần hiển thị dùng tiếp.
 */
export function stepClusterPhysics(graph, radii, alpha) {
  const { nodes, edges, folderMap, nodeMap, rootFolderId } = graph;

  // 1. Structural & dependency springs
  for (const e of edges) {
    const s = nodeMap.get(e.source);
    const t = nodeMap.get(e.target);
    if (!s || !t || s._hidden || t._hidden) continue;

    let dx = t.x - s.x;
    let dy = t.y - s.y;
    const dist = Math.hypot(dx, dy) || 0.01;
    dx /= dist;
    dy /= dist;

    if (e.kind === 'contain') {
      // Lò xo giữ file ở khoảng cách đẹp quanh tâm thư mục trực tiếp chứa nó
      const count = folderMap.get(e.source)?.directFileIds.length || 4;
      const targetDist = Math.max(46, Math.min(125, 34 + Math.sqrt(count) * 26));
      const force = (dist - targetDist) * 0.085 * alpha;
      if (!t._pinned) { t.vx -= dx * force; t.vy -= dy * force; }
      if (!s._pinned) { s.vx += dx * force * 0.12; s.vy += dy * force * 0.12; }
    } else if (e.kind === 'hierarchy') {
      // Lò xo giữ khoảng cách giữa thư mục cha và thư mục con dựa theo bán kính cụm
      const cr = radii.get(e.target) || 70;
      const pr = radii.get(e.source) || 120;
      const targetDist = Math.max(cr + 52, pr * 0.52);
      const force = (dist - targetDist) * 0.06 * alpha;
      if (!t._pinned) { t.vx -= dx * force; t.vy -= dy * force; }
      if (!s._pinned) { s.vx += dx * force * 0.18; s.vy += dy * force * 0.18; }
    } else if (e.kind === 'dependency') {
      // Lò xo nhẹ kéo các file gọi lẫn nhau hướng về phía nhau (yếu hơn để không phá vỡ cụm thư mục)
      const sameFolder = s.folderId === t.folderId;
      const targetDist = sameFolder ? 52 : 175;
      const k = sameFolder ? 0.024 : 0.0085;
      const force = (dist - targetDist) * k * alpha;
      if (!s._pinned) { s.vx += dx * force; s.vy += dy * force; }
      if (!t._pinned) { t.vx -= dx * force; t.vy -= dy * force; }
    }
  }

  // 2. Non-ancestor folder repulsion
  const folders = graph.folders;
  for (let i = 0; i < folders.length; i++) {
    const fA = folders[i];
    if (fA.id === rootFolderId) continue;
    const nA = nodeMap.get(fA.id);
    const rA = radii.get(fA.id) || 65;

    for (let j = i + 1; j < folders.length; j++) {
      const fB = folders[j];
      if (fB.id === rootFolderId) continue;
      // Thư mục con được phép nằm gọn trong vùng thư mục cha nên không đẩy nhau
      if (isAncestor(folderMap, fA.id, fB.id) || isAncestor(folderMap, fB.id, fA.id)) continue;

      const nB = nodeMap.get(fB.id);
      const rB = radii.get(fB.id) || 65;
      const dx = nB.x - nA.x;
      const dy = nB.y - nA.y;
      const dist = Math.hypot(dx, dy) || 0.1;
      const minGap = (fA.parentId === fB.parentId ? 76 : 56) + (rA + rB) * 0.88;
      if (dist < minGap) {
        const push = ((minGap - dist) / minGap) * 5.2 * alpha;
        const ux = dx / dist;
        const uy = dy / dist;
        if (!nA._pinned) { nA.vx -= ux * push; nA.vy -= uy * push; }
        if (!nB._pinned) { nB.vx += ux * push; nB.vy += uy * push; }
      }
    }
  }

  // 3. Node collision repulsion
  const activeNodes = nodes.filter(n => !n._hidden);
  for (let i = 0; i < activeNodes.length; i++) {
    const A = activeNodes[i];
    for (let j = i + 1; j < activeNodes.length; j++) {
      const B = activeNodes[j];
      const dx = B.x - A.x;
      const dy = B.y - A.y;
      const d2 = dx * dx + dy * dy;
      const minD = (A.kind === 'file' && B.kind === 'file' && A.folderId === B.folderId) ? 54 : 42;
      if (d2 < minD * minD * 2.2) {
        const dist = Math.sqrt(d2) || 0.1;
        const push = ((minD * 1.45 - dist) / (minD * 1.45)) * 2.4 * alpha;
        if (push > 0) {
          const ux = dx / dist;
          const uy = dy / dist;
          if (!A._pinned) { A.vx -= ux * push; A.vy -= uy * push; }
          if (!B._pinned) { B.vx += ux * push; B.vy += uy * push; }
        }
      }
    }
  }

  // 4. Center root & integrate velocities
  const rootHub = nodeMap.get(rootFolderId);
  if (rootHub && !rootHub._pinned) {
    rootHub.vx -= rootHub.x * 0.02 * alpha;
    rootHub.vy -= rootHub.y * 0.02 * alpha;
  }

  for (const n of activeNodes) {
    if (n._pinned) continue;
    // Giảm vận tốc (ma sát 20%) và kẹp trần 22px/nhịp để chuyển động êm, không bị văng quá xa
    n.vx *= 0.80;
    n.vy *= 0.80;
    const speed = Math.hypot(n.vx, n.vy);
    if (speed > 22) {
      n.vx = (n.vx / speed) * 22;
      n.vy = (n.vy / speed) * 22;
    }
    n.x += n.vx;
    n.y += n.vy;
  }
}
