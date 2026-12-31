/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Bộ mô phỏng vật lý lực lò xo & lực đẩy (Force-Directed Physics) giúp các cụm
 *   thư mục và các nút file tự động dàn đều, tách khỏi nhau gọn gàng mà không bị
 *   đè chồng lên nhau.
 * - Có thể hình dung mỗi đường nối là một sợi lò xo giữ khoảng cách vừa phải, còn
 *   các cụm thư mục không phải cha-con và các nút gần nhau giống như nam châm cùng
 *   cực tự đẩy nhẹ ra xa cho thoáng mắt.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi lặp lại từ `./constellation_graph.js` (lúc mới nạp đồ thị chạy trước
 *   140 nhịp, và chạy nhẹ trong vòng lặp `_loop` khi người dùng kéo nút).
 * - Không gọi ra ngoài file nào khác (thuần tính toán vector 2D).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * - Mỗi lần gọi `stepClusterPhysics(graph, radii, alpha)` thực hiện đúng 4 lực:
 *   1. Lực lò xo theo cạnh: kéo file quanh thư mục chứa nó, giữ khoảng cách cha-con,
 *      và kéo nhẹ các file có gọi lẫn nhau lại gần hơn.
 *   2. Lực đẩy giữa 2 cụm thư mục không phải tổ tiên của nhau để các cụm tách bạch.
 *   3. Lực đẩy chống va chạm giữa từng cặp nút đang hiện để không có 2 nút đè nhau.
 *   4. Kéo nhẹ nút gốc về tâm `(0, 0)`, hãm vận tốc (ma sát 0.80), giới hạn tốc độ
 *      tối đa (22px/nhịp) rồi cộng vận tốc vào tọa độ `(x, y)`.
 * ==============================================================================
 */
// Runs one tick of hierarchical force-directed cluster physics.

/**
 * Chức năng: Kiểm tra thư mục `ancId` có phải là thư mục tổ tiên (cha, ông...) của `descId` hay không.
 * Đầu vào / Đầu ra: nhận `folderMap`, `ancId`, `descId` -> trả về `true` nếu là cha-con/tổ tiên, ngược lại `false`.
 * Gọi đến đâu: chỉ tra cứu `folderMap`.
 * Cách hoạt động: lần ngược chuỗi `parentId` từ `descId` lên gốc; nếu gặp `ancId` thì trả `true`.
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
 * Chức năng: Chạy 1 nhịp mô phỏng vật lý để cập nhật vận tốc `(vx, vy)` và vị trí `(x, y)` của các nút
 *   không bị ghim (`_pinned`), theo mức năng lượng hiện tại `alpha`.
 * Đầu vào / Đầu ra:
 * - Nhận: `graph` (đồ thị), `radii` (`Map<folderId, number>` bán kính từng cụm), `alpha` (hệ số giảm dần từ 1 -> 0).
 * - Trả về: không trả về giá trị; cập nhật trực tiếp `x, y, vx, vy` trên các nút đang hiện trong `graph.nodes`.
 * Gọi đến đâu: gọi `isAncestor` và các phép toán `Math.hypot`, `Math.sqrt`.
 * Cách hoạt động:
 * - Bước 1 (Lò xo): Duyệt mọi cạnh `contain` (thư mục-file), `hierarchy` (thư mục cha-con), `dependency` (file gọi nhau)
 *   và áp lực kéo/đẩy hướng tới khoảng cách mục tiêu `targetDist`.
 * - Bước 2 (Đẩy cụm): Với mọi cặp thư mục không phải gốc và không phải tổ tiên của nhau, nếu gần hơn `minGap` thì đẩy ra.
 * - Bước 3 (Chống đè nút): Với mọi cặp nút đang hiện quá sát nhau, tạo lực đẩy tỉ lệ nghịch khoảng cách.
 * - Bước 4 (Hội tụ & Tích phân): Hút nhẹ tâm gốc về `(0, 0)`, giảm vận tốc 20% mỗi nhịp (damping),
 *   kẹp vận tốc tối đa 22 để chống rung lắc, rồi cộng `vx, vy` vào `x, y`.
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
