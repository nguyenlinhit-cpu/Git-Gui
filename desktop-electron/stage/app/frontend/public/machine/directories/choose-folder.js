'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/machine/directories/choose-folder.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Giúp người dùng chọn một thư mục trên máy tính để mở kho Git (hoặc chọn nơi
 *   lưu khi clone kho từ GitHub). File này giống như "người dẫn đường thư mục":
 *   ưu tiên mở hộp thoại chọn thư mục quen thuộc của hệ điều hành (Windows/Linux/macOS),
 *   và nếu hệ điều hành không hỗ trợ thì tự động chuyển sang hộp thoại duyệt thư
 *   mục ngay trên giao diện web.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nạp bởi `frontend/public/index.php` và làm việc với hộp thoại `#browser`
 *     trong `frontend/views/shared/dialogs.php` cùng nút `#browse-open` ở `repository-bar.php`.
 *   - Gọi các API backend: `/api/browse` (liệt kê thư mục con) và `/api/pick-folder`
 *     (mở hộp thoại chọn thư mục gốc của hệ điều hành).
 *   - Gọi các hàm dùng chung từ `app.js` (`$`, `api`, `showMsg`, `hideMsg`, `setStatus`)
 *     và gọi `loadCheck()` (`open-repository.js`) sau khi người dùng chọn xong thư mục.
 *   - Hàm `pickDirectoryPath()` được các module khác (như clone GitHub) gọi lại.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: Khi bấm "Chọn thư mục…" hoặc gọi `pickDirectoryPath()`, thử gọi
 *           `/api/pick-folder` để bật cửa sổ chọn thư mục của hệ điều hành.
 *   Bước 2: Nếu backend báo không hỗ trợ (ví dụ chạy trên server không có màn hình),
 *           tự động bật hộp thoại web `#browser` bằng `openWebBrowser()`.
 *   Bước 3: Trong hộp thoại web, `browse(path)` gọi `/api/browse` để liệt kê thư
 *           mục con (đánh dấu sẵn thư mục nào đã là repo Git) và cho phép đi lên/vào trong.
 *   Bước 4: Khi bấm "Chọn thư mục này", trả đường dẫn cho hàm gọi hoặc điền vào
 *           ô `#cwd` rồi gọi `loadCheck()` để mở kho ngay.
 * ============================================================================
 */

const browser = $('browser');
let browseCurrent = null;   // Đường dẫn thư mục hiện tại đang xem trong hộp thoại web
let browseParent = null;    // Đường dẫn thư mục cha (dùng cho nút "Lên")
let browseCallback = null;  // Hàm nhận kết quả khi hộp thoại web được mở từ `pickDirectoryPath`

/*
 * Chức năng: Tải và hiển thị danh sách các thư mục con của một đường dẫn trong hộp thoại duyệt thư mục web.
 * Đầu vào / Đầu ra: Nhận `path` (chuỗi đường dẫn cần mở, hoặc `null`/rỗng để xem danh sách thư mục gốc được phép);
 *                   cập nhật trực tiếp danh sách `#browse-list` và trạng thái các nút điều hướng.
 * Gọi đến đâu: Gọi `hideMsg` (`app.js`), `api('/api/browse...')`, `showMsg`, và tự gọi đệ quy `browse(entry.path)` khi bấm vào thư mục con.
 * Cách hoạt động:
 *   Bước 1: Ẩn thông báo lỗi cũ và gọi `/api/browse` để lấy danh sách thư mục con.
 *   Bước 2: Cập nhật biến `browseCurrent`, `browseParent`, dòng đường dẫn hiện tại và bật/tắt nút "Lên" / "Chọn".
 *   Bước 3: Xóa danh sách cũ; nếu không có thư mục con thì hiện dòng thông báo trống.
 *   Bước 4: Với mỗi thư mục con, tạo một nút bấm có biểu tượng 📁 (kèm nhãn `(repo)` nếu là kho Git) để bấm mở sâu hơn.
 *   Bước 5: Nếu danh sách bị cắt ngắn (`listing.truncated`), thêm dòng nhắc chỉ hiển thị 1000 thư mục đầu.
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

/*
 * Chức năng: Mở hộp thoại duyệt thư mục ngay trên web tại một thư mục xuất phát cho trước.
 * Đầu vào / Đầu ra: Nhận `start` (đường dẫn mở đầu) và `onChoose` (hàm callback tùy chọn khi người dùng bấm chọn);
 *                   hiển thị hộp thoại `#browser`.
 * Gọi đến đâu: Gọi `browser.showModal()`, `browse()`, `showMsg`.
 * Cách hoạt động:
 *   Bước 1: Lưu `onChoose` vào `browseCallback` và bật hộp thoại `#browser`.
 *   Bước 2: Thử gọi `browse(start)`; nếu đường dẫn `start` không tồn tại hoặc không được phép truy cập, tự lùi về `browse(null)` (danh sách gốc).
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

/*
 * Chức năng: Cho phép các tính năng khác trong ứng dụng yêu cầu người dùng chọn 1 đường dẫn thư mục bất kỳ
 *            (ưu tiên hộp thoại hệ điều hành, tự dự phòng sang hộp thoại duyệt thư mục web).
 * Đầu vào / Đầu ra: Nhận `start` (thư mục gợi ý ban đầu, mặc định rỗng);
 *                   trả về Promise chứa chuỗi đường dẫn đã chọn, hoặc `null` nếu người dùng hủy bỏ.
 * Gọi đến đâu: Gọi `fetch('/api/pick-folder')`, `openWebBrowser`, và lắng nghe sự kiện `close` của `#browser`.
 * Cách hoạt động:
 *   Bước 1: Gửi POST tới `/api/pick-folder` với đường dẫn gợi ý `start`.
 *   Bước 2: Nếu backend mở được hộp thoại hệ điều hành và trả về `data.ok`, trả ngay `data.folder || null`.
 *   Bước 3: Nếu lỗi thật sự (không phải do không hỗ trợ/404/405), ném lỗi cho nơi gọi xử lý.
 *   Bước 4: Nếu không hỗ trợ hộp thoại hệ điều hành, tạo Promise mở `openWebBrowser`: khi người dùng chọn thì đóng hộp thoại và trả đường dẫn; khi đóng ngang thì trả `null`.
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
        const finish = (value) => {
            if (settled) return;
            settled = true;
            browseCallback = null;
            resolve(value);
        };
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
