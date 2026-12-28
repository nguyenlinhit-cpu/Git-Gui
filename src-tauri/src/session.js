/*
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Đoạn mã JavaScript "tiêm tự động" (initialization script) chạy ngầm bên trong
 *   cửa sổ WebView của ứng dụng Git GUI Desktop ngay khi trang vừa được nạp.
 *   Hãy tưởng tượng file này như "người đóng dấu thẻ nhân viên tự động":
 *   mỗi khi giao diện frontend gọi `window.fetch('/api/...')` tới backend PHP nội bộ,
 *   file này sẽ tự động gắn thêm header bí mật `X-Git-Gui-Desktop` để vượt qua chốt kiểm tra
 *   an ninh ở `desktop/router.php`, giúp mã frontend không cần tự biết hay tự lưu token.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nhúng vào bản biên dịch Rust bởi: `src-tauri/src/main.rs` thông qua `include_str!("session.js")`.
 *   - Trước khi tiêm vào WebView, `main.rs` sẽ thay thế 2 chuỗi giữ chỗ trong file này bằng
 *     origin thật của máy chủ PHP (`http://127.0.0.1:<port>`) và token bí mật của phiên chạy.
 *   - Gọi tới: `window.fetch` gốc của trình duyệt (lưu trong biến `fetchPage`), `new URL`, `new Headers`, `new Request`.
 *   - Header `X-Git-Gui-Desktop` gắn ở đây sẽ được xác minh ở phía máy chủ trong `desktop/router.php`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   - Bước 1: Bọc toàn bộ mã trong hàm tự chạy (IIFE) để giấu kín biến `origin` và mã token,
 *             tránh rò rỉ ra phạm vi toàn cục `window`.
 *   - Bước 2: Kiểm tra `location.origin` hiện tại phải khớp đúng với origin nội bộ của Desktop;
 *             nếu không khớp thì thoát ngay, không can thiệp `window.fetch`.
 *   - Bước 3: Bọc (override) hàm `window.fetch`: chỉ gắn header `X-Git-Gui-Desktop` và tắt chuyển hướng
 *             (`redirect: 'error'`) cho các yêu cầu cùng origin đi vào `/api/...`; các yêu cầu khác
 *             được chuyển thẳng về `fetch` gốc không thay đổi.
 * ============================================================================
 */

/*
 * ----------------------------------------------------------------------------
 * HÀM TỰ CHẠY (IIFE): Thiết lập lớp bọc `window.fetch` bảo mật phiên Desktop
 * - Chức năng: Giữ kín token phiên trong closure riêng và tự động đính kèm header xác thực
 *              cho mọi yêu cầu API nội bộ.
 * - Đầu vào / Đầu ra: Không nhận tham số; thay thế `window.fetch` trên trang Desktop hợp lệ.
 * - Gọi đến đâu: `window.fetch.bind(window)`.
 * - Cách hoạt động:
 *   Bước 1: Đọc chuỗi `origin` đã được `main.rs` điền sẵn; nếu trang hiện tại khác origin -> dừng ngay.
 *   Bước 2: Lưu tham chiếu `fetchPage` tới `window.fetch` gốc rồi gán hàm bọc mới cho `window.fetch`.
 * ----------------------------------------------------------------------------
 */
(() => {
    // Chuỗi giữ chỗ bên dưới được `main.rs` thay bằng origin thật (`http://127.0.0.1:<port>`) lúc khởi động.
    const origin = '__DESKTOP_ORIGIN__';
    if (location.origin !== origin) return;

    const fetchPage = window.fetch.bind(window);

    /*
     * ------------------------------------------------------------------------
     * HÀM BỌC `window.fetch(input, options)`: Tự động gắn thẻ xác thực cho gọi `/api/...`
     * - Chức năng: Chặn các lệnh gọi API tới máy chủ PHP cục bộ để bổ sung header `X-Git-Gui-Desktop`
     *              và chặn tự động chuyển hướng (`redirect: 'error'`) nhằm tránh làm lộ token sang đích lạ.
     * - Đầu vào / Đầu ra:
     *     + `input`: Chuỗi URL, đối tượng `URL` hoặc đối tượng `Request` chuẩn Fetch API.
     *     + `options`: Tùy chọn Fetch (method, headers, body...) nếu có.
     *     + Đầu ra: Trả về `Promise<Response>` từ hàm `fetchPage` gốc.
     * - Gọi đến đâu: `new URL`, `new Headers`, `new Request`, `fetchPage`.
     * - Cách hoạt động:
     *   Bước 1: Chuẩn hóa địa chỉ đích thành đối tượng `URL` đầy đủ (dựa trên `location.href`).
     *   Bước 2: Nếu khác origin nội bộ hoặc đường dẫn không bắt đầu bằng `/api/` -> gọi thẳng `fetchPage` gốc.
     *   Bước 3: Gom toàn bộ header có sẵn (từ `Request` nếu `input` là `Request`, sau đó ghi đè bằng `options.headers`).
     *   Bước 4: Gắn header bí mật `X-Git-Gui-Desktop` (đã được `main.rs` thay chuỗi giữ chỗ bằng token thật).
     *   Bước 5: Gọi `fetchPage` với `redirect: 'error'` để ngăn trình duyệt tự chuyển tiếp header token sang URL khác.
     * ------------------------------------------------------------------------
     */
    window.fetch = (input, options) => {
        const rawUrl = input instanceof Request ? input.url : String(input);
        const url = new URL(rawUrl, location.href);
        // Chỉ gắn token cho đúng các lời gọi API cùng nguồn; tuyệt đối không gửi token ra ngoài.
        if (url.origin !== origin || !url.pathname.startsWith('/api/')) {
            return fetchPage(input, options);
        }

        // Hợp nhất header cũ từ `Request` (nếu có) và từ `options.headers` trước khi thêm header xác thực Desktop.
        const headers = new Headers(input instanceof Request ? input.headers : undefined);
        if (options && options.headers) {
            new Headers(options.headers).forEach((value, key) => headers.set(key, value));
        }
        headers.set('X-Git-Gui-Desktop', '__DESKTOP_TOKEN__');

        // Đặt `redirect: 'error'` để chặn chuyển hướng tự động, tránh nguy cơ rò rỉ token qua HTTP redirect.
        if (input instanceof Request) {
            return fetchPage(new Request(input, { ...options, headers, redirect: 'error' }));
        }
        return fetchPage(input, { ...options, headers, redirect: 'error' });
    };
})();
