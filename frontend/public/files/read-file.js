'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/files/read-file.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Hiển thị nội dung mã nguồn của một tệp được chọn ở tab "Xem mã nguồn"
 *   (có đánh số dòng, tô màu cú pháp theo ngôn ngữ lập trình) và cho phép xem
 *   ai là người viết/sửa từng dòng (`git blame`) ngay khi di chuột hoặc bấm
 *   vào dòng đó.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi từ `browse-files.js`, `manage-changes.js`, `render-diff.js` thông
 *     qua `openCodeView(path)` và từ form `#code-form` trong `workspace.php`.
 *   - Gọi các API backend: `/api/explorer?cwd=...&file=...` (đọc nội dung tệp)
 *     và `/api/blame?cwd=...&file=...` (lấy thông tin tác giả từng dòng, chỉ tải
 *     khi người dùng thực sự rê chuột/chọn dòng để tiết kiệm tài nguyên).
 *   - Gọi `highlightCodeLines()` (`syntax/highlight-code.js`), `stageFile()`
 *     (`manage-changes.js`), và các hàm dùng chung trong `app.js` (`$`, `api`,
 *     `switchMainTab`, `showMsg`, `hideMsg`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `openCodeView(path)` lưu tệp đang chọn, chuyển sang tab `'code'`,
 *           điền đường dẫn vào `#code-file` rồi gọi `loadCode()`.
 *   Bước 2: `loadCode()` gọi `/api/explorer` đọc nội dung tệp, gọi
 *           `highlightCodeLines()` để tô màu cú pháp từng dòng và dựng bảng HTML.
 *   Bước 3: Trên mỗi dòng, gắn sự kiện `pointerenter` / `focus` một lần (`once: true`)
 *           để chỉ tải `/api/blame` đúng 1 lần duy nhất cho cả tệp (dùng chung
 *           Promise `blameRequest`) và hiển thị tác giả + mã commit ngắn.
 *   Bước 4: Gắn nút "Stage tệp này" (`#code-stage-btn`) để stage nhanh tệp đang đọc.
 * ============================================================================
 */

// Biểu thức kiểm tra mã hash toàn số 0 (quy ước của Git cho dòng mới chưa từng commit)
const NOT_COMMITTED_RE = /^0+$/;

/*
 * Chức năng: Tải nội dung mã nguồn của tệp trong ô `#code-file`, tô màu cú pháp từng dòng và gắn tính năng xem tác giả (`git blame`).
 * Đầu vào / Đầu ra: Đọc `repoCwd` và giá trị `#code-file`; dựng toàn bộ các hàng `<tr>` trong `#code-body` và đồng bộ `#restore-file`.
 * Gọi đến đâu: Gọi `hideMsg`, `api('/api/explorer?...')`, `api('/api/blame?...')`, `highlightCodeLines`, `$`.
 * Cách hoạt động:
 *   Bước 1: Kiểm tra đã mở kho và có tên tệp; tăng `codeSeq` để bỏ qua phản hồi cũ nếu người dùng bấm chuyển tệp nhanh.
 *   Bước 2: Gọi `/api/explorer` lấy nội dung văn bản `code`, tách dòng và tô màu bằng `highlightCodeLines()`.
 *   Bước 3: Với từng dòng, tạo ô số dòng (nút bấm xem blame) và ô nội dung mã nguồn kèm thẻ `.code-blame-detail`.
 *   Bước 4: Gắn hàm `showLineBlame()` dùng chung 1 biến Promise `blameRequest` (lazy-load: chỉ gọi `/api/blame` khi thực sự cần xem)
 *           để tra cứu và hiển thị tên tác giả, mã hash ngắn, tiêu đề commit (hoặc "Chưa commit" nếu hash toàn số 0).
 *   Bước 5: Hiện bảng `#code-output` và điền sẵn tên tệp vào ô `#restore-file` phòng khi người dùng muốn khôi phục tệp này.
 */
async function loadCode() {
    if (!repoCwd) return;
    const seq = ++codeSeq;
    hideMsg($('code-error'));
    const file = $('code-file').value.trim();
    if (!file) return;
    $('code-output').hidden = true;
    const { code } = await api(`/api/explorer?cwd=${encodeURIComponent(repoCwd)}&file=${encodeURIComponent(file)}`);
    if (seq !== codeSeq) return;
    const tbody = $('code-body');
    tbody.replaceChildren();
    const params = new URLSearchParams({ cwd: repoCwd, file });
    let blameRequest;
    const highlightedLines = highlightCodeLines(String(code ?? ''), file);
    // Tách nội dung thành từng dòng (giữ cả dòng cuối dù không có ký tự xuống dòng)
    const lines = String(code ?? '').match(/[^\n]*\n|[^\n]+$/g) ?? [];
    lines.forEach((line, index) => {
        const lineNumber = index + 1;
        const row = tbody.insertRow();
        const numberCell = row.insertCell();
        numberCell.className = 'ln';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'code-blame-button';
        button.textContent = String(lineNumber);
        button.setAttribute('aria-label', 'Xem tác giả dòng ' + lineNumber);
        numberCell.appendChild(button);

        const sourceCell = row.insertCell();
        sourceCell.innerHTML = highlightedLines[index];
        const detail = document.createElement('span');
        detail.className = 'code-blame-detail';
        detail.setAttribute('role', 'status');
        sourceCell.appendChild(detail);

        /*
         * Chức năng: Tải (nếu chưa tải) và hiển thị thông tin tác giả (`git blame`) cho đúng dòng `lineNumber`.
         * Đầu vào / Đầu ra: Dùng biến bao đóng `lineNumber`, `detail`, `blameRequest`; cập nhật chữ và tooltip của `detail`.
         * Gọi đến đâu: Gọi `api('/api/blame?...')` (tối đa 1 lần cho cả tệp nhờ toán tử `??=`).
         * Cách hoạt động:
         *   Bước 1: Hiện chữ tạm "Đang tải blame…", sau đó dùng `blameRequest ??= ...` để gọi API 1 lần và lập bản đồ theo `finalLine`.
         *   Bước 2: Tra dòng hiện tại; nếu không có thì báo chưa có, nếu hash toàn số 0 thì báo "Chưa commit", ngược lại ghép `tác giả · hash ngắn · tiêu đề`.
         */
        async function showLineBlame() {
            detail.textContent = 'Đang tải blame…';
            try {
                blameRequest ??= api('/api/blame?' + params).then(({ lines }) =>
                    new Map(lines.map((entry) => [entry.finalLine, entry]))
                );
                const entry = (await blameRequest).get(lineNumber);
                if (!entry) detail.textContent = 'Chưa có thông tin blame';
                else if (NOT_COMMITTED_RE.test(entry.hash)) detail.textContent = 'Chưa commit';
                else {
                    detail.textContent = [entry.author, entry.shortHash, entry.summary].filter(Boolean).join(' · ');
                    detail.title = entry.hash;
                }
            } catch (error) {
                detail.textContent = 'Không có thông tin blame';
                detail.title = error.message;
            }
        }

        row.addEventListener('pointerenter', showLineBlame, { once: true });
        button.addEventListener('focus', showLineBlame, { once: true });
        row.addEventListener('click', () => button.focus());
    });
    $('code-meta').textContent = file;
    $('code-output').hidden = false;
    $('restore-file').value = file;
}

/*
 * Chức năng: Mở tab "Xem mã nguồn" cho một đường dẫn tệp cụ thể.
 * Đầu vào / Đầu ra: Nhận `path` (đường dẫn tệp tương đối trong repo); chọn tệp, chuyển tab sang `'code'` và nạp nội dung.
 * Gọi đến đâu: Gọi `switchMainTab('code')`, `loadCode()`, `showMsg`, `$`.
 * Cách hoạt động:
 *   Bước 1: Lưu `selectedFile = path`, chuyển giao diện chính sang tab `'code'` và gán `path` vào ô `#code-file`.
 *   Bước 2: Gọi `loadCode()` và hiển thị lỗi ra `#code-error` nếu đọc tệp thất bại.
 */
function openCodeView(path) {
    selectedFile = path;
    switchMainTab('code');
    $('code-file').value = path;
    loadCode().catch((e) => showMsg($('code-error'), e.message, true));
}

/*
 * Chức năng: Gắn sự kiện cho form nhập tên tệp cần xem (`#code-form`) và nút "Stage tệp này" (`#code-stage-btn`).
 * Đầu vào / Đầu ra: Sự kiện `submit` và `click`; nạp mã nguồn của tệp nhập tay hoặc stage tệp đang mở.
 * Gọi đến đâu: Gọi `loadCode()`, `showMsg`, `stageFile()` (`manage-changes.js`).
 * Cách hoạt động:
 *   Bước 1: Khi submit `#code-form`, chặn tải lại trang và gọi `loadCode()`.
 *   Bước 2: Khi bấm `#code-stage-btn`, gọi `stageFile()` với đường dẫn đang nằm trong `#code-file`.
 */
$('code-form').addEventListener('submit', (event) => {
    event.preventDefault();
    loadCode().catch((error) => showMsg($('code-error'), error.message, true));
});
$('code-stage-btn').addEventListener('click', () => stageFile($('code-file').value.trim(), $('code-stage-btn')));
