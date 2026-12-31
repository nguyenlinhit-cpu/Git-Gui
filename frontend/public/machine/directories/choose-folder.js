/**
 * Làm gì: Mở hộp chọn thư mục của hệ thống hoặc trình duyệt thư mục dự phòng trong ứng dụng.
 * Dùng đến:
 * - frontend/public/git/repository/open-repository.js: mở kho Git trên máy và đồng bộ thông tin, danh tính cùng các vùng làm việc.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Machine/DirectoriesController.php: nhận yêu cầu duyệt hoặc chọn thư mục được phép trên máy.
 */
'use strict';



const browser = $('browser');
let browseCurrent = null;   // Đường dẫn thư mục hiện tại đang xem trong hộp thoại web
let browseParent = null;    // Đường dẫn thư mục cha (dùng cho nút "Lên")
let browseCallback = null;  // Hàm nhận kết quả khi hộp thoại web được mở từ `pickDirectoryPath`

/**
 * Làm gì: Hiển thị các thư mục con tại đường dẫn được chọn.
 * Cách làm:
 * 1. Nhờ máy chủ đọc danh sách thư mục được phép truy cập.
 * 2. Cập nhật đường dẫn, nút lên cấp cha và danh sách thư mục con.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/Machine/DirectoriesController.php: nhận yêu cầu duyệt hoặc chọn thư mục được phép trên máy.
 */
async function browse(path) {
    hideMsg($('browse-error'));
    const data = await api('/api/browse' + (path ? '?path=' + encodeURIComponent(path) : ''));
    const listing = data.browse;
    browseCurrent = listing.path;
    browseParent = listing.parent;
    $('browse-path').textContent = listing.path ?? '(các thư mục được phép)';
    // Khi đang ở danh sách gốc (path === null) thì không thể lên cấp cha hay chọn trực tiếp
    $('browse-up').disabled = listing.path === null;
    $('browse-choose').disabled = listing.path === null;
    const list = $('browse-list');
    list.replaceChildren();
    if (listing.entries.length === 0) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = '(không có thư mục con)';
        list.appendChild(li);
    }
    for (const entry of listing.entries) {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = '📁 ' + entry.name + (entry.isRepository ? '  (repo)' : '');
        btn.addEventListener('click', () => browse(entry.path).catch((e) => showMsg($('browse-error'), e.message, true)));
        li.appendChild(btn);
        list.appendChild(li);
    }
    if (listing.truncated) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = '… còn nữa, chỉ hiện 1000 thư mục đầu.';
        list.appendChild(li);
    }
}

/**
 * Làm gì: Mở hộp chọn thư mục trong giao diện web.
 * Cách làm:
 * 1. Ghi nhớ việc cần làm khi chọn và mở hộp thoại.
 * 2. Tải thư mục ban đầu; nếu không đọc được thì thử danh sách gốc và báo lỗi nếu vẫn thất bại.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
async function openWebBrowser(start, onChoose = null) {
    browseCallback = onChoose;
    browser.showModal();
    try {
        await browse(start);
    } catch {
        await browse(null).catch((e) => showMsg($('browse-error'), e.message, true));
    }
}

/**
 * Làm gì: Cho người dùng chọn thư mục bằng hộp thoại của máy hoặc giao diện web.
 * Cách làm:
 * 1. Thử mở hộp chọn thư mục của hệ điều hành.
 * 2. Nếu không hỗ trợ, dùng hộp duyệt thư mục trên web.
 * 3. Hoàn tất một lần khi người dùng chọn hoặc hủy; báo các lỗi cần xử lý.
 * Dùng đến:
 * - backend/src/Http/Machine/DirectoriesController.php: nhận yêu cầu duyệt hoặc chọn thư mục được phép trên máy.
 */
async function pickDirectoryPath(start = '') {
    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start }),
        });
        let data;
        try {
            data = await res.json();
        } catch {
            data = { ok: false, unsupported: true };
        }
        if (data.ok) {
            return data.folder || null;
        }
        if (!data.unsupported && res.status !== 404 && res.status !== 405) {
            throw new Error(data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
        }
    } catch (e) {
        if (e instanceof Error && e.message && !e.message.includes('Failed to fetch')) {
            throw e;
        }
    }

    // Dự phòng bằng hộp thoại duyệt thư mục web và đảm bảo Promise chỉ resolve đúng 1 lần
    return new Promise((resolve) => {
        let settled = false;
        /**
         * Làm gì: Kết thúc lần chọn thư mục đúng một lần.
         * Cách làm:
         * 1. Bỏ qua nếu lần chọn đã được kết thúc trước đó.
         * 2. Dọn phần chờ và gửi thư mục được chọn hoặc kết quả hủy cho nơi.
         */
        const finish = (value) => {
            if (settled) return;
            settled = true;
            browseCallback = null;
            resolve(value);
        };
        /**
         * Làm gì: Kết thúc với lựa chọn hủy khi hộp duyệt thư mục đóng.
         */
        const onClose = () => {
            browser.removeEventListener('close', onClose);
            finish(null);
        };
        browser.addEventListener('close', onClose);
        openWebBrowser(start, (chosen) => {
            browser.removeEventListener('close', onClose);
            browser.close();
            finish(chosen);
        });
    });
}

/*
 * Chức năng: Xử lý khi người dùng bấm nút "Chọn thư mục…" trên thanh công cụ phía trên để mở kho Git.
 * Đầu vào / Đầu ra: Sự kiện click trên `#browse-open`; điền thư mục đã chọn vào ô `#cwd` và tự kiểm tra kho Git.
 * Gọi đến đâu: Gọi `fetch('/api/pick-folder')`, `openWebBrowser`, `hideMsg`, `loadCheck` (`open-repository.js`), `setStatus`.
 * Cách hoạt động:
 *   Bước 1: Lấy đường dẫn đang có trong `#cwd` làm điểm khởi đầu, tạm khóa nút bấm và đổi chữ sang "Đang mở hộp thoại…".
 *   Bước 2: Gọi `/api/pick-folder`; nếu nhận được thư mục từ hộp thoại hệ điều hành thì điền vào `#cwd` và gọi `loadCheck()`.
 *   Bước 3: Nếu server trả về `unsupported` hoặc HTTP 404/405 (hoặc JSON không đọc được ở mã đó), chuyển sang mở hộp thoại web `openWebBrowser(start)`.
 *   Bước 4: Dù thành công hay lỗi, luôn khôi phục lại trạng thái bật và nhãn gốc của nút trong khối `finally`.
 */
$('browse-open').addEventListener('click', async () => {
    const start = $('cwd').value.trim() || $('init').dataset.cwd || '';
    const originalText = $('browse-open').textContent;
    $('browse-open').disabled = true;
    $('check-submit').disabled = true;
    $('browse-open').textContent = 'Đang mở hộp thoại…';

    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start }),
        });
        let data;
        try {
            data = await res.json();
        } catch {
            if (res.status === 200 || res.status === 404 || res.status === 405) {
                await openWebBrowser(start);
                return;
            }
            throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
        }
        if (data.ok) {
            if (data.folder) {
                $('cwd').value = data.folder;
                hideMsg($('init-result'));
                await loadCheck();
            }
            return;
        }
        if (data.unsupported || res.status === 404) {
            await openWebBrowser(start);
            return;
        }
        setStatus('error', data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
    } catch (e) {
        setStatus('error', e.message);
    } finally {
        $('browse-open').disabled = false;
        $('check-submit').disabled = false;
        $('browse-open').textContent = originalText;
    }
});

/*
 * Chức năng: Gắn sự kiện cho 3 nút điều khiển trong hộp thoại duyệt thư mục web: "Lên", "Đóng" và "Chọn thư mục này".
 * Đầu vào / Đầu ra: Sự kiện click trên `#browse-up`, `#browse-close`, `#browse-choose`; chuyển thư mục cha, đóng hộp thoại, hoặc xác nhận đường dẫn đã chọn.
 * Gọi đến đâu: Gọi `browse`, `browser.close`, `browseCallback` (nếu có), `hideMsg`, `loadCheck`, `setStatus`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Nút `#browse-up` gọi `browse(browseParent)` để quay lên thư mục cha.
 *   Bước 2: Nút `#browse-close` đóng hộp thoại.
 *   Bước 3: Nút `#browse-choose`: nếu đang có `browseCallback` (gọi từ `pickDirectoryPath`) thì chuyển đường dẫn cho callback;
 *           ngược lại điền vào `#cwd`, đóng hộp thoại và gọi `loadCheck()` để mở kho Git.
 */
$('browse-up').addEventListener('click', () => browse(browseParent).catch((e) => showMsg($('browse-error'), e.message, true)));
$('browse-close').addEventListener('click', () => browser.close());
$('browse-choose').addEventListener('click', () => {
    if (browseCurrent === null) return;
    if (typeof browseCallback === 'function') {
        const cb = browseCallback;
        browseCallback = null;
        cb(browseCurrent);
        return;
    }
    $('cwd').value = browseCurrent;
    browser.close();
    hideMsg($('init-result'));
    loadCheck().catch((e) => {
        setStatus('error', e.message);
        if ($('check-error')) showMsg($('check-error'), e.message, true);
    });
});
