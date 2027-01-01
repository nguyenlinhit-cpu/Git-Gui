/**
 * Làm gì: Cho phép tìm và chọn nhánh GitHub bằng chuột hoặc bàn phím.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';



// Mảng lưu tất cả các bộ chọn nhánh đã khởi tạo để đồng bộ hoặc đóng đồng loạt khi cần.
const ghBranchPickers = [];

/**
 * Làm gì: Thống nhất cách viết một chuỗi văn bản về dạng chữ thường không dấu để tìm kiếm nhánh dễ dàng hơn.
 */
function branchSearchText(text) {
    // Regex [\u0300-\u036f] khớp mọi dấu thanh/dấu mũ tách rời sau bước normalize('NFD').
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase();
}

/**
 * Làm gì: Biến một thẻ <select> chọn nhánh thông thường thành hộp chọn nhánh có ô tìm kiếm.
 * Cách làm:
 * 1. Tạo cấu trúc DOM <details> -> <summary> (hiển thị nhánh đang chọn) + hộp popup chứa tiêu đề, ô <input type="search"> và vùng chứa danh sách nút.
 * 2. Chèn <details> ngay sau thẻ <select> và ẩn thẻ <select> gốc đi.
 * 3. Định nghĩa hai hàm nội bộ (vẽ lại danh sách nhánh theo từ khóa lọc) và (cập nhật nhãn nút, trạng thái vô hiệu hóa từ <select> gốc).
 * 4. Gắn các sự kiện tương tác (mở/đóng menu, gõ tìm kiếm, phím Enter/ArrowDown/Escape, thay đổi giá trị) rồi chạy lần đầu.
 */
function createGitHubBranchPicker(select) {
    const picker = document.createElement('details');
    picker.className = 'gh-branch-picker';
    picker.id = select.id + '-picker';
    const summary = document.createElement('summary');
    summary.setAttribute('aria-label', select.getAttribute('aria-label') || 'Chọn nhánh');
    const popup = document.createElement('div');
    popup.className = 'gh-branch-popup';
    const heading = document.createElement('strong');
    heading.textContent = 'Chọn nhánh';
    const search = document.createElement('input');
    search.type = 'search';
    search.placeholder = 'Tìm nhánh…';
    search.setAttribute('aria-label', 'Tìm nhánh');
    search.autocomplete = 'off';
    const list = document.createElement('div');
    list.className = 'gh-branch-options';
    popup.append(heading, search, list);
    picker.append(summary, popup);
    select.insertAdjacentElement('afterend', picker);
    select.hidden = true;

    /**
     * Làm gì: Vẽ lại danh sách các nút nhánh bên trong popup dựa trên từ khóa đang gõ ở ô tìm kiếm.
     * Cách làm:
     * 1. Xóa danh sách nút cũ và thống nhất cách viết từ khóa đang nhập.
     * 2. Duyệt từng <option> của <select> gốc; bỏ qua những nhánh không khớp từ khóa.
     * 3. Tạo nút cho từng nhánh khớp (có dấu ✓ nếu đang được chọn), gắn sự kiện click để cập nhật <select> gốc, đóng popup và bắn sự kiện change.
     * 4. Nếu không có nhánh nào khớp, hiển thị thông báo rỗng.
     */
    function render() {
        list.replaceChildren();
        const query = branchSearchText(search.value.trim());
        for (const option of select.options) {
            if (!branchSearchText(option.textContent).includes(query)) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'gh-branch-option';
            button.textContent = (option.value === select.value ? '✓ ' : '') + option.textContent;
            button.setAttribute('aria-pressed', String(option.value === select.value));
            button.disabled = select.disabled || option.disabled;
            button.addEventListener('click', () => {
                if (select.disabled || option.disabled) return;
                select.value = option.value;
                picker.open = false;
                sync();
                summary.focus();
                // Phát sự kiện 'change' giả lập để các file lắng nghe thẻ <select> gốc phản ứng như bình thường.
                select.dispatchEvent(new Event('change', {bubbles: true}));
            });
            list.appendChild(button);
        }
        if (!list.children.length) {
            const empty = document.createElement('p');
            empty.className = 'muted';
            empty.textContent = 'Không tìm thấy nhánh phù hợp.';
            list.appendChild(empty);
        }
    }

    /**
     * Làm gì: Đồng bộ nhãn hiển thị, trạng thái khóa/mở và danh sách lựa chọn từ <select> gốc sang bộ chọn tùy chỉnh.
     * Cách làm:
     * 1. Cập nhật chữ trên nút mở menu theo <option> đang được chọn (kèm mũi tên ▾).
     * 2. Đồng bộ trạng thái vô hiệu hóa (aria-disabled và thông tin được giữ inert); nếu đang bị khóa thì đóng popup ngay.
     * 3. Gọi để làm mới danh sách nhánh bên trong.
     */
    function sync() {
        summary.textContent = (select.selectedOptions[0]?.textContent || 'Chọn nhánh') + ' ▾';
        summary.setAttribute('aria-disabled', String(select.disabled));
        picker.inert = select.disabled;
        if (select.disabled) picker.open = false;
        render();
    }

    // Chặn mở popup nếu thẻ <select> gốc đang bị khóa (disabled).
    summary.addEventListener('click', event => {
        if (select.disabled) event.preventDefault();
    });

    // Khi một bộ chọn nhánh mở ra: đóng các bộ chọn nhánh khác, xóa trắng ô tìm kiếm và đặt con trỏ vào ô tìm kiếm.
    picker.addEventListener('toggle', () => {
        if (!picker.open) return;
        for (const other of ghBranchPickers) if (other.picker !== picker) other.picker.open = false;
        search.value = '';
        render();
        search.focus();
    });

    // Lọc lại danh sách nhánh ngay khi người dùng gõ từng ký tự.
    search.addEventListener('input', render);

    // Hỗ trợ bàn phím trong ô tìm kiếm: nhấn Enter để chọn ngay nhánh đầu tiên, ArrowDown để nhảy xuống danh sách.
    search.addEventListener('keydown', event => {
        const first = list.querySelector('button:not(:disabled)');
        if (event.key === 'Enter' || event.key === 'ArrowDown') {
            event.preventDefault();
            if (event.key === 'Enter') first?.click(); else first?.focus();
        }
    });

    // Nhấn phím Escape để đóng popup và trả focus về nút mở menu.
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            picker.open = false;
            summary.focus();
        }
    });

    // Khi giá trị <select> thay đổi từ nơi khác, cập nhật lại giao diện bộ chọn.
    select.addEventListener('change', sync);
    sync();
    return {picker, sync};
}

/**
 * Làm gì: Đồng bộ lại toàn bộ các hộp chọn nhánh GitHub trên trang cùng một lúc.
 */
function syncGitHubBranchPickers() {
    for (const item of ghBranchPickers) item.sync();
}

// Khởi tạo bộ chọn nhánh có tìm kiếm cho tất cả 6 hộp chọn nhánh dùng trong các màn hình GitHub.
for (const id of ['gh-detail-branch', 'gh-history-branch', 'gh-push-branch', 'gh-branch-create-source', 'gh-branch-merge-source', 'gh-branch-merge-target']) {
    ghBranchPickers.push(createGitHubBranchPicker($(id)));
}

/**
 * Chức năng: Đóng tất cả các popup chọn nhánh khi người dùng bấm chuột ra bên ngoài.
 * Đầu vào / Đầu ra: Nhận sự kiện `click` trên toàn tài liệu; đặt `picker.open = false` cho mọi picker không chứa điểm bấm.
 * Gọi đến đâu: Kiểm tra trên danh sách `ghBranchPickers`.
 * Cách hoạt động:
 *   - Bước 1: Duyệt từng bộ chọn nhánh trong `ghBranchPickers`.
 *   - Bước 2: Nếu phần tử được bấm không nằm bên trong `item.picker`, đóng popup đó lại.
 */
document.addEventListener('click', event => {
    for (const item of ghBranchPickers) if (!item.picker.contains(event.target)) item.picker.open = false;
});
