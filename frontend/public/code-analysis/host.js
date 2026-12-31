/**
 * Làm gì: Mở sơ đồ từ ứng dụng chính và đồng bộ khi người dùng chuyển kho Git.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
let analysisFrameLoaded = false;
let analysisFrameReady = false;
let lastAnalysisDir = null;

/**
 * Làm gì: Đồng bộ kho đang mở sang màn hình phân tích nhúng.
 * Cách làm:
 * 1. Kiểm tra đã có kho đang mở hay chưa.
 * 2. Hiện lời nhắc chọn kho hoặc chuẩn bị khung phân tích tương ứng.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function syncAnalysisState() {
    const emptyEl = $('analysis-empty');
    const frame = $('analysis-frame');
    if (repoCwd === null) {
        if (emptyEl) emptyEl.hidden = false;
        if (frame) frame.hidden = true;
    }
}

/**
 * Làm gì: Mở màn hình phân tích cho kho hiện tại.
 * Cách làm:
 * 1. Nếu chưa có kho thì hiện lời nhắc chọn thư mục.
 * 2. Nạp khung phân tích khi cần và gửi đường dẫn kho sang khung đó.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
function openAnalysisView(forceScan = false) {
    const emptyEl = $('analysis-empty');
    const frame = $('analysis-frame');
    if (repoCwd === null) {
        syncAnalysisState();
        return;
    }
    if (emptyEl) emptyEl.hidden = true;
    if (!frame) return;
    frame.hidden = false;
    if (!analysisFrameLoaded) {
        analysisFrameLoaded = true;
        lastAnalysisDir = repoCwd;
        frame.addEventListener('load', () => {
            analysisFrameReady = true;
            // Phòng trường hợp người dùng đổi sang kho khác trong lúc iframe lần đầu còn đang tải
            if (repoCwd !== null && lastAnalysisDir !== repoCwd) openAnalysisView(true);
        }, { once: true });
        frame.src = `code-analysis/index.html?dir=${encodeURIComponent(repoCwd)}`;
        return;
    }
    if (forceScan || lastAnalysisDir !== repoCwd) {
        lastAnalysisDir = repoCwd;
        if (!analysisFrameReady) {
            frame.src = `code-analysis/index.html?dir=${encodeURIComponent(repoCwd)}`;
            return;
        }
        frame.contentWindow?.postMessage({ type: 'analysis:scan', dir: repoCwd }, window.location.origin);
    }
    if (analysisFrameReady) frame.contentWindow?.postMessage({ type: 'analysis:activate' }, window.location.origin);
}

/*
 * Chức năng: Chặn tổ hợp phím phóng to/thu nhỏ trình duyệt (Ctrl/Cmd + `0`, `+`, `-`) khi đang xem tab Phân tích
 *            và chuyển lệnh đó vào bên trong khung vẽ sơ đồ (Analysis iframe).
 * Đầu vào / Đầu ra: Nhận sự kiện `keydown` toàn cửa sổ; gửi tin nhắn `analysis:zoom` tới `#analysis-frame`.
 * Gọi đến đâu: `document.querySelector`, `$`, `event.preventDefault`, `frame.contentWindow.postMessage`.
 * Cách hoạt động:
 *   Bước 1: Chỉ xử lý khi tab Phân tích đang mở và người dùng đang giữ Ctrl hoặc Cmd (Meta).
 *   Bước 2: Phím `0` -> vừa khít khung (`fit: true`); phím `+`/`=` -> phóng to 1.2 lần; phím `-`/`_` -> thu nhỏ 1/1.2 lần.
 */
window.addEventListener('keydown', (event) => {
    if (!document.querySelector('[data-side-tab="analysis"].active') || (!event.ctrlKey && !event.metaKey)) return;
    const key = event.key.toLowerCase();
    const frame = $('analysis-frame');
    if (key === '0' || event.code === 'Numpad0') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', fit: true }, window.location.origin);
    } else if (key === '+' || key === '=' || event.code === 'NumpadAdd') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', factor: 1.2 }, window.location.origin);
    } else if (key === '-' || key === '_' || event.code === 'NumpadSubtract') {
        event.preventDefault();
        frame.contentWindow?.postMessage({ type: 'analysis:zoom', factor: 1 / 1.2 }, window.location.origin);
    }
}, { capture: true });

/*
 * Chức năng: Chặn thao tác Ctrl/Cmd + lăn chuột khi đang ở tab Phân tích để phóng to/thu nhỏ mượt đúng vị trí con trỏ trong sơ đồ.
 * Đầu vào / Đầu ra: Nhận sự kiện `wheel`; tính tọa độ tương đối trong iframe và gửi tin nhắn `analysis:zoom-at`.
 * Gọi đến đâu: `document.querySelector`, `$`, `frame.getBoundingClientRect`, `frame.contentWindow.postMessage`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra tab Phân tích có đang hoạt động và có giữ Ctrl/Cmd không; nếu có thì chặn cuộn mặc định của trình duyệt.
 *   Bước 2: Tính tọa độ `(x, y)` của chuột so với góc trên-trái của `#analysis-frame` và hệ số zoom mượt `Math.exp(-event.deltaY * 0.0014)`.
 *   Bước 3: Gửi tọa độ và hệ số zoom vào iframe để phóng to/thu nhỏ quanh điểm trỏ chuột.
 */
window.addEventListener('wheel', (event) => {
    if (!document.querySelector('[data-side-tab="analysis"].active') || (!event.ctrlKey && !event.metaKey)) return;
    event.preventDefault();
    const frame = $('analysis-frame');
    const rect = frame.getBoundingClientRect();
    frame.contentWindow?.postMessage({
        type: 'analysis:zoom-at',
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
        factor: Math.exp(-event.deltaY * 0.0014),
    }, window.location.origin);
}, { capture: true, passive: false });
