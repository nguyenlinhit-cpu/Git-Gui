'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (branch-picker.js)
 * ============================================================================
 * - Nâng cấp các hộp chọn nhánh (<select>) mặc định của trình duyệt trong khu
 *   vực GitHub thành một hộp thả xuống đẹp mắt có tích hợp ô tìm kiếm nhánh
 *   nhanh (hỗ trợ gõ tiếng Việt có dấu hoặc không dấu đều tìm ra).
 * - Hình dung đơn giản: Thay vì phải cuộn mỏi tay trong danh sách hàng chục
 *   nhánh Git, file này "bọc" mỗi ô chọn nhánh bằng một menu tìm kiếm thông
 *   minh, đồng thời vẫn đồng bộ ngầm với thẻ <select> gốc để code khác đọc
 *   giá trị bình thường.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được tải trong giao diện GitHub và được gọi hàm `syncGitHubBranchPickers()`
 *   từ `manage-github.js`, `manage-branches.js`, `push-commits.js`,
 *   `history/read-history.js` mỗi khi danh sách nhánh thay đổi hoặc khóa/mở khóa.
 * - Hàm tiện ích `branchSearchText()` cũng được dùng lại bởi `manage-branches.js`.
 * - Gọi tới hàm toàn cục `$()` (lấy phần tử HTML theo id) và thao tác DOM chuẩn.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Khi trang tải xong, file duyệt qua 6 thẻ `<select>` chọn nhánh GitHub cố định.
 * 2. Với mỗi thẻ `<select>`, ẩn thẻ gốc đi và chèn ngay sau nó một khối `<details>`
 *    chứa nút hiển thị nhánh đang chọn, ô nhập từ khóa tìm kiếm và danh sách nút nhánh.
 * 3. Khi người dùng chọn một nhánh trong menu mới, giá trị được chép ngược vào
 *    `<select>` gốc và phát ra sự kiện `change` để các module khác tự động tải lại dữ liệu.
 * ============================================================================
 */

// Mảng lưu tất cả các bộ chọn nhánh đã khởi tạo để đồng bộ hoặc đóng đồng loạt khi cần.
const ghBranchPickers = [];

/**
 * Chức năng: Chuẩn hóa một chuỗi văn bản về dạng chữ thường không dấu để tìm kiếm nhánh dễ dàng hơn.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `text` (chuỗi tên nhánh hoặc từ khóa người dùng gõ).
 *   - Đầu ra: Chuỗi đã bỏ dấu tiếng Việt, đổi 'đ'/'Đ' thành 'd' và chuyển thành chữ thường.
 * Gọi đến đâu: Chỉ dùng các hàm xử lý chuỗi chuẩn của JavaScript (`normalize`, `replace`, `toLowerCase`).
 * Cách hoạt động:
 *   - Bước 1: Tách ký tự có dấu thành ký tự gốc + dấu tổ hợp bằng chuẩn Unicode NFD.
 *   - Bước 2: Xóa toàn bộ dấu tổ hợp trong dải `\u0300-\u036f`.
 *   - Bước 3: Chuyển riêng chữ `đ`/`Đ` thành `d`, rồi đưa toàn bộ chuỗi về chữ thường.
 */
function branchSearchText(text) {
    // Regex [\u0300-\u036f] khớp mọi dấu thanh/dấu mũ tách rời sau bước normalize('NFD').
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase();
}

/**
 * Chức năng: Biến một thẻ `<select>` chọn nhánh thông thường thành hộp chọn nhánh có ô tìm kiếm.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `select` (phần tử HTML `<select>` gốc cần nâng cấp).
 *   - Đầu ra: Trả về đối tượng `{ picker, sync }` gồm phần tử `<details>` vừa tạo và hàm đồng bộ lại giao diện.
 * Gọi đến đâu: Gọi `branchSearchText()`, `document.createElement()`, `select.dispatchEvent(new Event('change'))`, và đọc mảng toàn cục `ghBranchPickers`.
 * Cách hoạt động:
 *   - Bước 1: Tạo cấu trúc DOM `<details>` -> `<summary>` (hiển thị nhánh đang chọn) + hộp popup chứa tiêu đề, ô `<input type="search">` và vùng chứa danh sách nút.
 *   - Bước 2: Chèn `<details>` ngay sau thẻ `<select>` và ẩn thẻ `<select>` gốc đi.
 *   - Bước 3: Định nghĩa hai hàm nội bộ `render()` (vẽ lại danh sách nhánh theo từ khóa lọc) và `sync()` (cập nhật nhãn nút, trạng thái vô hiệu hóa từ `<select>` gốc).
 *   - Bước 4: Gắn các sự kiện tương tác (mở/đóng menu, gõ tìm kiếm, phím Enter/ArrowDown/Escape, thay đổi giá trị) rồi chạy `sync()` lần đầu.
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
     * Chức năng: Vẽ lại danh sách các nút nhánh bên trong popup dựa trên từ khóa đang gõ ở ô tìm kiếm.
     * Đầu vào / Đầu ra: Không nhận tham số; cập nhật trực tiếp phần tử `list` trên giao diện.
     * Gọi đến đâu: Gọi `branchSearchText()`, `sync()`, `select.dispatchEvent()`.
     * Cách hoạt động:
     *   - Bước 1: Xóa danh sách nút cũ và chuẩn hóa từ khóa đang nhập.
     *   - Bước 2: Duyệt từng `<option>` của `<select>` gốc; bỏ qua những nhánh không khớp từ khóa.
     *   - Bước 3: Tạo nút cho từng nhánh khớp (có dấu ✓ nếu đang được chọn), gắn sự kiện click để cập nhật `<select>` gốc, đóng popup và bắn sự kiện `change`.
     *   - Bước 4: Nếu không có nhánh nào khớp, hiển thị thông báo rỗng.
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
     * Chức năng: Đồng bộ nhãn hiển thị, trạng thái khóa/mở và danh sách lựa chọn từ `<select>` gốc sang bộ chọn tùy chỉnh.
     * Đầu vào / Đầu ra: Không nhận tham số; cập nhật trực tiếp DOM của `summary`, `picker` và `list`.
     * Gọi đến đâu: Gọi `render()`.
     * Cách hoạt động:
     *   - Bước 1: Cập nhật chữ trên nút mở menu theo `<option>` đang được chọn (kèm mũi tên `▾`).
     *   - Bước 2: Đồng bộ trạng thái vô hiệu hóa (`aria-disabled` và thuộc tính `inert`); nếu đang bị khóa thì đóng popup ngay.
     *   - Bước 3: Gọi `render()` để làm mới danh sách nhánh bên trong.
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
 * Chức năng: Đồng bộ lại toàn bộ các hộp chọn nhánh GitHub trên trang cùng một lúc.
 * Đầu vào / Đầu ra: Không có đầu vào / đầu ra; cập nhật giao diện của tất cả picker trong `ghBranchPickers`.
 * Gọi đến đâu: Gọi phương thức `item.sync()` của từng phần tử trong mảng `ghBranchPickers`.
 * Cách hoạt động:
 *   - Bước 1: Duyệt qua từng bộ chọn nhánh đã đăng ký trong `ghBranchPickers`.
 *   - Bước 2: Gọi `item.sync()` để cập nhật danh sách nhánh, nhánh đang chọn và trạng thái khóa/mở.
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
