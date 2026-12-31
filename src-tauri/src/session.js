/**
 * Làm gì: Gắn mã phiên khi cửa sổ WebView gọi phần xử lý PHP trong cùng ứng dụng.
 * Dùng đến:
 * - src-tauri/src/main.rs: dùng phần hiển thị hoặc xử lý được tách riêng.
 * - desktop/router.php: dùng phần hiển thị hoặc xử lý được tách riêng.
 */


/**
 * Làm gì: Giữ mã phiên kín và chuẩn bị cách gọi phần xử lý PHP nội bộ.
 * Cách làm:
 * 1. Kiểm tra trang hiện tại thuộc đúng phiên desktop.
 * 2. Giữ cách gửi yêu cầu gốc rồi gắn phần bổ sung mã phiên cho các lần gọi nội bộ.
 * Dùng đến:
 * - src-tauri/src/main.rs: dùng phần hiển thị hoặc xử lý được tách riêng.
 * - desktop/router.php: dùng phần hiển thị hoặc xử lý được tách riêng.
 */
(() => {
    // Chuỗi giữ chỗ bên dưới được `main.rs` thay bằng origin thật (`http://127.0.0.1:<port>`) lúc khởi động.
    const origin = '__DESKTOP_ORIGIN__';
    if (location.origin !== origin) return;

    const fetchPage = window.fetch.bind(window);

    /**
     * Làm gì: Bổ sung mã phiên khi gọi đúng phần xử lý PHP trong ứng dụng.
     * Cách làm:
     * 1. Đọc nơi nhận và giữ nguyên cách gọi nếu không thuộc địa chỉ nội bộ.
     * 2. Gom thông tin đi kèm yêu cầu rồi gắn mã phiên.
     * 3. Chặn tự chuyển sang địa chỉ khác để mã phiên không bị chuyển ra ngoài.
     * Dùng đến:
     * - src-tauri/src/main.rs: dùng phần hiển thị hoặc xử lý được tách riêng.
     * - desktop/router.php: dùng phần hiển thị hoặc xử lý được tách riêng.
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
