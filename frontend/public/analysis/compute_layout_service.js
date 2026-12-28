/**
 * ==============================================================================
 * CHỨC NĂNG CỦA FILE:
 * - Dịch vụ tính toán hình học cho sơ đồ Chòm sao:
 *   1. Xếp vị trí ban đầu cho mọi thư mục và file theo dạng "hệ mặt trời phân cấp"
 *      (thư mục cha ở giữa, file trực tiếp xếp thành vòng tròn quanh nó, thư mục con
 *      xếp ở quỹ đạo rộng hơn).
 *   2. Tính "dây chun bao bọc" (bao lồi - Convex Hull) lồng nhau cho từng cụm thư mục
 *      từ trong ra ngoài để vẽ viền ranh giới trực quan trên Canvas.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi bởi `./constellation_graph.js` khi nạp đồ thị mới, lọc ngôn ngữ/thu gọn
 *   thư mục, hoặc sau khi người dùng kéo nút/vật lý di chuyển nút.
 * - Không gọi ra ngoài file nào khác (thuần toán học 2D).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `initializeHierarchicalLayout` đo bán kính ước lượng của từng thư mục từ lá lên gốc,
 *    sau đó đi ngược từ gốc xuống lá để đặt tọa độ `(x, y)` cho từng nút.
 * 2. `computeNestedHulls` đi từ thư mục con lên thư mục cha, gom tất cả điểm của file
 *    và viền thư mục con, nới thêm khoảng đệm (`buildPaddedHull`) rồi bọc bằng `convexHull`.
 * ==============================================================================
 */
// Computes hierarchical radial layout coordinates and bottom-up nested convex hulls.

/**
 * Chức năng: Tìm bao lồi (Convex Hull) của một tập điểm 2D — hãy tưởng tượng đóng đinh
 *   tại các điểm đó rồi kéo một sợi dây chun căng vòng bên ngoài cùng.
 * Đầu vào / Đầu ra:
 * - Nhận: `points` (mảng các điểm `{ x, y }`).
 * - Trả về: mảng các đỉnh của đa giác bao lồi theo thứ tự vòng ngược chiều kim đồng hồ.
 * Gọi đến đâu: không gọi module ngoài; dùng thuật toán Andrew's Monotone Chain.
 * Cách hoạt động:
 * - Bước 1: Nếu có <= 2 điểm thì trả về bản sao nguyên vẹn.
 * - Bước 2: Sắp xếp điểm từ trái sang phải (nếu cùng x thì từ dưới lên trên).
 * - Bước 3: Dựng chuỗi biên dưới (`lower`) và chuỗi biên trên (`upper`); dùng tích có hướng
 *   `cross(o, a, b) <= 0` để loại bỏ các điểm bị lõm vào trong.
 * - Bước 4: Nối 2 chuỗi (bỏ 2 đầu mút trùng lặp) để tạo đa giác khép kín.
 */
export function convexHull(points) {
  if (points.length <= 2) return points.slice();
  const pts = points.slice().sort((a, b) => (a.x === b.x ? a.y - b.y : a.x - b.x));
  // Tích có hướng 2D: > 0 nghĩa là rẽ trái (lồi), <= 0 nghĩa là thẳng hàng hoặc rẽ phải (lõm)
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
 * Chức năng: Tạo đường viền bao lồi được "phồng rộng" thêm một khoảng đệm `padding` quanh các điểm
 *   để đường viền thư mục không dính sát vào biểu tượng file.
 * Đầu vào / Đầu ra:
 * - Nhận: `points` (mảng điểm `{ x, y }`), `padding` (độ rộng lề mở rộng, mặc định 34).
 * - Trả về: mảng đỉnh đa giác bao lồi đã nới đệm.
 * Gọi đến đâu: gọi `convexHull`.
 * Cách hoạt động:
 * - Bước 1: Quanh mỗi điểm gốc, sinh 8 điểm (hoặc 12 điểm nếu cụm chỉ có 1–2 nút để tạo hình tròn mượt)
 *   nằm trên đường tròn bán kính `padding`.
 * - Bước 2: Chạy `convexHull` lên toàn bộ các điểm đã phồng ra để thu được viền mượt bên ngoài.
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
 * Chức năng: Tính đường viền bao bọc lồng nhau cho mọi thư mục trong dự án, bảo đảm
 *   viền của thư mục cha luôn ôm trọn cả file trực tiếp lẫn viền của mọi thư mục con.
 * Đầu vào / Đầu ra:
 * - Nhận: `graph` (đồ thị đã có `folderMap`, `nodeMap`, `rootFolderId`).
 * - Trả về: `Map<folderId, Array<{x, y}>>` ánh xạ mỗi ID thư mục sang đa giác viền của nó.
 * Gọi đến đâu: gọi `buildPaddedHull` (và đệ quy nội bộ `visit`).
 * Cách hoạt động:
 * - Bước 1: Duyệt đệ quy từ dưới lên (`visit`) bắt đầu từ thư mục gốc.
 * - Bước 2: Nếu thư mục đang bị ẩn, gán viền rỗng `[]`.
 * - Bước 3: Gom tọa độ của nút tâm thư mục, mọi file trực tiếp đang hiện và toàn bộ đỉnh viền của các thư mục con.
 * - Bước 4: Nới đệm (34 cho gốc/thư mục lá, 26 cho thư mục trung gian) rồi lưu vào bảng `hulls`.
 */
export function computeNestedHulls(graph) {
  const hulls = new Map();
  const { folderMap, nodeMap } = graph;

  // Hàm đệ quy tính viền từ thư mục con lên thư mục cha (bottom-up)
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
 * Chức năng: Tính bán kính ước lượng cho từng cụm thư mục và gán tọa độ `(x, y)` ban đầu
 *   cho toàn bộ nút trong đồ thị theo bố cục tỏa tròn phân cấp.
 * Đầu vào / Đầu ra:
 * - Nhận: `graph` (đồ thị có `folderMap`, `nodeMap`, `rootFolderId`).
 * - Trả về: `radii` (`Map<folderId, number>`) lưu bán kính của từng thư mục (dùng cho vật lý chống đè sau đó);
 *   đồng thời ghi trực tiếp `x`, `y`, `vx`, `vy` lên từng nút trong `graph.nodeMap`.
 * Gọi đến đâu: không gọi module ngoài; gồm 2 hàm đệ quy nội bộ `calcRadius` và `placeFolder`.
 * Cách hoạt động:
 * - Bước 1 (`calcRadius`): Đi từ lá lên gốc để ước lượng diện tích cần thiết chứa file trực tiếp và thư mục con.
 * - Bước 2 (`placeFolder`): Đặt thư mục gốc tại `(0, 0)`, xếp file trực tiếp thành từng vòng đồng tâm (mỗi vòng tối đa 12 file).
 * - Bước 3: Chia góc tròn `2π` tỉ lệ thuận với bán kính của từng thư mục con rồi đặt tâm mỗi thư mục con trên quỹ đạo tương ứng.
 */
export function initializeHierarchicalLayout(graph) {
  const { folderMap, nodeMap, rootFolderId } = graph;
  const radii = new Map();

  // Giai đoạn 1: Tính bán kính chiếm chỗ của từng thư mục từ trong ra ngoài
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

  // Giai đoạn 2: Đặt tọa độ từng thư mục và các file/thư mục con xoay quanh tâm (cx, cy)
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
