/**
 * Làm gì: Xếp các tệp và thư mục thành cụm trên sơ đồ để dễ quan sát.
 */

// Computes hierarchical radial layout coordinates and bottom-up nested convex hulls.

/**
 * Làm gì: Tìm bao lồi (Convex Hull) của một tập điểm 2D — hãy tưởng tượng đóng đinh tại các điểm đó rồi kéo một sợi dây chun căng vòng bên ngoài cùng.
 * Cách làm:
 * 1. Nếu có <= 2 điểm thì đưa ra kết quả bản sao nguyên vẹn.
 * 2. Sắp xếp điểm từ trái sang phải (nếu cùng x thì từ dưới lên trên).
 * 3. Dựng chuỗi biên dưới (lower) và chuỗi biên trên (upper); dùng tích có hướng <= 0 để loại bỏ các điểm bị lõm vào trong.
 * 4. Nối 2 chuỗi (bỏ 2 đầu mút trùng lặp) để tạo đa giác khép kín.
 */
export function convexHull(points) {
  if (points.length <= 2) return points.slice();
  const pts = points.slice().sort((a, b) => (a.x === b.x ? a.y - b.y : a.x - b.x));
  /**
   * Làm gì: Tính hướng rẽ của ba điểm để tìm đường bao ngoài.
   */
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

/**
 * Làm gì: Tạo đường bao có khoảng trống quanh nhóm điểm.
 * Cách làm:
 * 1. Bổ sung các điểm quanh mỗi vị trí theo khoảng đệm.
 * 2. Tính đường bao ngoài của tập điểm vừa bổ sung.
 */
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

/**
 * Làm gì: Tính đường viền bao bọc lồng nhau cho mọi thư mục trong dự án, bảo đảm viền của thư mục cha luôn ôm trọn cả tệp trực tiếp lẫn viền của mọi thư mục con.
 * Cách làm:
 * 1. Duyệt đi tiếp lần lượt vào các phần con từ dưới lên (visit) bắt đầu từ thư mục gốc.
 * 2. Nếu thư mục đang bị ẩn, gán viền rỗng [].
 * 3. Gom tọa độ của nút tâm thư mục, mọi tệp trực tiếp đang hiện và toàn bộ đỉnh viền của các thư mục con.
 * 4. Nới đệm (34 cho gốc/thư mục lá, 26 cho thư mục trung gian) rồi lưu vào bảng hulls.
 */
export function computeNestedHulls(graph) {
  const hulls = new Map();
  const { folderMap, nodeMap } = graph;

  /**
   * Làm gì: Gom vị trí trong từng thư mục để tính vùng bao trên sơ đồ.
   * Cách làm:
   * 1. Lấy vị trí các tệp trực tiếp và xử lý các thư mục con.
   * 2. Gom các điểm đó thành đường bao của thư mục hiện tại.
   */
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

/**
 * Làm gì: Tính bán kính ước lượng cho từng cụm thư mục và gán tọa độ (x, y) ban đầu cho toàn bộ nút trong đồ thị theo bố cục tỏa tròn phân cấp.
 * Cách làm:
 * 1. Chia góc tròn 2π tỉ lệ thuận với bán kính của từng thư mục con rồi đặt tâm mỗi thư mục con trên quỹ đạo tương ứng.
 */
export function initializeHierarchicalLayout(graph) {
  const { folderMap, nodeMap, rootFolderId } = graph;
  const radii = new Map();

  /**
   * Làm gì: Ước lượng khoảng trống cần dành cho một thư mục trên sơ đồ.
   * Cách làm:
   * 1. Tính kích thước của các thư mục con trước.
   * 2. Dựa vào tệp, kích thước phần con và khoảng đệm để chọn vùng đủ rộng.
   */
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

  /**
   * Làm gì: Xếp thư mục và các phần con quanh vị trí được chọn.
   * Cách làm:
   * 1. Đặt tâm thư mục tại vị trí đã tính.
   * 2. Phân bố các phần con theo khoảng trống cần dùng rồi tiếp tục xếp từng cấp.
   */
  const placeFolder = (folderId, cx, cy, startAngle) => {
    const f = folderMap.get(folderId);
    const hub = nodeMap.get(folderId);
    hub.x = cx;
    hub.y = cy;
    hub.vx = 0;
    hub.vy = 0;
    hub._radius = radii.get(folderId);

    // Xếp các file trực tiếp thành các vòng tròn đồng tâm (tối đa 12 file mỗi vòng)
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

    // Chia cung góc quỹ đạo theo tỉ trọng bán kính để thư mục lớn có khoảng không gian rộng hơn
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
