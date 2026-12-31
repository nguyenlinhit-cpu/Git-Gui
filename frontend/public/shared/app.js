/**
 * Làm gì: Cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';



/**
 * Làm gì: Tìm một phần trên giao diện theo tên đã ghi trong trang.
 */
const $ = (id) => document.getElementById(id);

/* --- Các biến lưu trạng thái dùng chung cho toàn bộ ứng dụng --- */
let lastStatusDetail = '';   // Nội dung chi tiết đầy đủ của thông báo trạng thái gần nhất (dùng khi xem lỗi dài)

/**
 * Làm gì: Gửi yêu cầu HTTP (GET hoặc POST JSON (văn bản dữ liệu theo tên và giá trị)) lên máy chủ phần máy chủ và tự kiểm tra lỗi.
 * Cách làm:
 * 1. Nếu không truyền nội dung gửi lên, tạo yêu cầu GET mặc định; nếu có nội dung gửi lên, cấu hình POST kèm header JSON (văn bản dữ liệu theo tên và giá trị).
 * 2. Gọi và thử đọc phản hồi JSON (văn bản dữ liệu theo tên và giá trị); nếu server đưa ra kết quả không phải JSON (văn bản dữ liệu theo tên và giá trị) thì báo lỗi HTTP.
 * 3. Kiểm tra cờ data.ok; nếu thất bại thì ghép data.error và data.stderr (nếu có) rồi ném lỗi.
 * 4. Nếu hợp lệ, đưa ra kết quả toàn bộ đối tượng dữ liệu.
 */
async function api(url, body) {
    const options = body === undefined ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    };
    const res = await fetch(url, options);
    let data;
    try {
        data = await res.json();
    } catch {
        throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
    }
    if (!data.ok) {
        // Ưu tiên ghép thêm stderr từ lệnh git để người dùng biết rõ nguyên nhân gốc
        const detail = data.stderr ? `${data.error}\n${data.stderr.trim()}` : (data.error || `HTTP ${res.status}`);
        throw new Error(detail);
    }
    return data;
}

/**
 * Làm gì: Cập nhật dòng trạng thái và thông tin chi tiết thao tác.
 * Cách làm:
 * 1. Đặt nội dung tóm tắt trên thanh trạng thái.
 * 2. Cập nhật nội dung chi tiết và khả năng mở phần chi tiết.
 */
function setStatus(kind, message, detail = '') {
    const dot = $('status-dot');
    dot.className = 'status-dot' + (kind === 'ok' ? '' : ' ' + kind);
    const text = String(message || '');
    $('status-text').textContent = text.split('\n')[0];
    lastStatusDetail = detail || (text.includes('\n') ? text : '');
    $('status-detail-btn').hidden = !lastStatusDetail;
}

/**
 * Làm gì: Hiển thị thông báo thành công hoặc lỗi trong vùng được chỉ định.
 * Cách làm:
 * 1. Đặt nội dung thông báo bằng văn bản.
 * 2. Chọn kiểu hiển thị theo loại thông báo và mở vùng đó.
 */
function showMsg(el, text, isError = false) {
    el.textContent = text;
    if (isError) el.style.color = '#fca5a5';
    else el.style.color = '';
    el.hidden = false;
}

/**
 * Làm gì: Ẩn và xóa sạch nội dung của một ô thông báo trên giao diện.
 */
function hideMsg(el) { el.hidden = true; el.textContent = ''; }

/**
 * Làm gì: Cho phép đóng hộp thoại <dialog> khi người dùng bấm ra vùng nền tối xung quanh.
 */
function bindBackdropClose(dialog) {
    dialog.addEventListener("click", (event) => { if (event.target === dialog) dialog.close(); });
}

const themeBtn = $('toggle-theme');

/**
 * Làm gì: Cập nhật nhãn hiển thị trên nút chuyển chế độ Sáng/Tối cho khớp với giao diện hiện tại.
 */
function syncThemeButton() {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    themeBtn.textContent = isLight ? '🌙 Dark' : '☀️ Light';
}

/*
 * Chức năng: Xử lý khi người dùng bấm nút chuyển giao diện Sáng / Tối.
 * Đầu vào / Đầu ra: Sự kiện click trên `#toggle-theme`; đổi thuộc tính `data-theme` và lưu vào `localStorage`.
 * Gọi đến đâu: `document.documentElement.removeAttribute` / `setAttribute`, `localStorage.setItem`, `syncThemeButton`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra trạng thái hiện tại là Sáng hay Tối.
 *   Bước 2: Đảo ngược trạng thái trên thẻ `<html>` và lưu lại vào `localStorage` (bọc `try/catch` để tránh lỗi khi bị chặn).
 *   Bước 3: Gọi `syncThemeButton()` để cập nhật biểu tượng và chữ trên nút.
 */
themeBtn.addEventListener('click', () => {
    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
    if (isLight) {
        document.documentElement.removeAttribute('data-theme');
        try { localStorage.setItem('git-gui-theme', 'dark'); } catch {}
    } else {
        document.documentElement.setAttribute('data-theme', 'light');
        try { localStorage.setItem('git-gui-theme', 'light'); } catch {}
    }
    syncThemeButton();
});
syncThemeButton();
