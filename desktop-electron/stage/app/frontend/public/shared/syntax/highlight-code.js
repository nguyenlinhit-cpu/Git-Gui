'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/shared/syntax/highlight-code.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Cung cấp bộ tô màu cú pháp mã nguồn (syntax highlighting) theo từng dòng
 *   cho bảng xem mã nguồn và bảng so sánh Diff. Thay vì hiển thị chữ trắng
 *   trơn khó đọc, file này nhận diện ngôn ngữ lập trình qua đuôi tệp (`.js`,
 *   `.php`, `.py`, `.rs`...) rồi dùng thư viện Highlight.js để tô màu từ khóa,
 *   chuỗi ký tự, chú thích... sao cho an toàn khi tách vào từng ô `<td>`.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được nạp ngay sau `highlight.min.js` trong `frontend/public/index.php`.
 *   - Gọi thư viện toàn cục `hljs.highlight()` (từ `highlight.min.js`).
 *   - Được gọi bởi `read-file.js` (`highlightCodeLines`), `render-diff.js`
 *     (`highlightDiffCells`) và các module xem tệp trên GitHub.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `highlightCodeLines(source, path)` tra ngôn ngữ từ đuôi tệp trong
 *           `SYNTAX_LANGUAGES`; nếu hỗ trợ thì tô màu qua `hljs.highlight`, nếu
 *           không thì thoát ký tự HTML (`&`, `<`, `>`) để chống chèn mã độc.
 *   Bước 2: Vì một thẻ `<span class="...">` (ví dụ chú thích nhiều dòng) có thể
 *           vắt ngang qua nhiều dòng, hàm tách từng dòng và tự động đóng/mở lại
 *           các thẻ `<span>` đang mở ở mỗi dòng để từng ô bảng có HTML hợp lệ.
 *   Bước 3: `highlightDiffCells(table, path)` gom cột mã Trước (cột 2) và cột
 *           mã Sau (cột 4) của bảng Diff để tô màu liền mạch cả cột rồi điền lại.
 * ============================================================================
 */

/* --- Bảng quy đổi đuôi tệp sang tên ngôn ngữ mà thư viện Highlight.js hiểu --- */
const SYNTAX_LANGUAGES = {
    js: 'javascript', jsx: 'javascript', ts: 'typescript', tsx: 'typescript',
    php: 'php', py: 'python', rs: 'rust', go: 'go', java: 'java',
    c: 'cpp', h: 'cpp', cpp: 'cpp', hpp: 'cpp', cs: 'csharp',
    html: 'xml', htm: 'xml', xml: 'xml', svg: 'xml',
    css: 'css', json: 'json', md: 'markdown', sh: 'bash',
    bash: 'bash', rb: 'ruby', swift: 'swift', kt: 'kotlin',
};

/*
 * Chức năng: Tô màu cú pháp cho toàn bộ nội dung mã nguồn và trả về mảng chuỗi HTML ứng với từng dòng riêng lẻ.
 * Đầu vào / Đầu ra: Nhận `source` (chuỗi mã nguồn đầy đủ) và `path` (đường dẫn tệp để nhận biết ngôn ngữ);
 *                   trả về mảng chuỗi HTML đã được cân bằng thẻ `<span>` trên từng dòng.
 * Gọi đến đâu: Gọi `hljs.highlight()` (từ `highlight.min.js`).
 * Cách hoạt động:
 *   Bước 1: Lấy phần mở rộng sau dấu `.` cuối cùng của `path` và tra trong `SYNTAX_LANGUAGES`.
 *   Bước 2: Nếu nhận diện được ngôn ngữ, chạy `hljs.highlight(..., { ignoreIllegals: true })`; nếu không, thoát các ký tự `<`, `>`, `&`.
 *   Bước 3: Duyệt từng dòng sau khi cắt theo `\n`, theo dõi ngăn xếp `openSpans` các thẻ `<span>` đang mở vắt qua dòng:
 *           mở lại toàn bộ `openSpans` ở đầu dòng và đóng hết chúng ở cuối dòng để mỗi ô bảng đều có HTML hợp lệ độc lập.
 */
function highlightCodeLines(source, path) {
    const language = SYNTAX_LANGUAGES[path.split('.').pop().toLowerCase()];
    // shortcut: large/minified code stays plain text; use a worker if full highlighting is needed.
    const canHighlight = source.length <= 60000 && !source.split('\n').some((line) => line.length > 2000);
    const highlighted = language && canHighlight
        ? hljs.highlight(source, { language, ignoreIllegals: true }).value
        : source.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    // Highlight.js spans can cross line boundaries; reopen them in each table cell.
    let openSpans = [];
    return highlighted.split('\n').map((line) => {
        const prefix = openSpans.join('');
        // Quét mọi thẻ mở <span> và đóng </span> trên dòng hiện tại để cập nhật ngăn xếp
        for (const tag of line.match(/<\/?span\b[^>]*>/g) ?? []) {
            if (tag.startsWith('</')) openSpans.pop();
            else openSpans.push(tag);
        }
        return prefix + line + '</span>'.repeat(openSpans.length);
    });
}

/*
 * Chức năng: Tô màu cú pháp cho cả 2 cột mã nguồn (cột "Trước" và cột "Sau") bên trong một bảng so sánh Diff.
 * Đầu vào / Đầu ra: Nhận `table` (phần tử `<table class="diff-table">`) và `path` (đường dẫn tệp);
 *                   ghi đè `innerHTML` đã tô màu vào các ô cột thứ 2 và cột thứ 4.
 * Gọi đến đâu: Gọi `highlightCodeLines()` và `table.querySelectorAll`.
 * Cách hoạt động:
 *   Bước 1: Lặp qua cột 2 (mã Trước) và cột 4 (mã Sau).
 *   Bước 2: Ghép văn bản tất cả các ô trong cột đó thành 1 khối duy nhất rồi gọi `highlightCodeLines()` để giữ ngữ cảnh nhiều dòng.
 *   Bước 3: Gán ngược từng dòng HTML đã tô màu vào từng ô tương ứng.
 */
function highlightDiffCells(table, path) {
    for (const side of [2, 4]) {
        const cells = Array.from(table.querySelectorAll('tbody tr td:nth-child(' + side + ')'));
        const lines = highlightCodeLines(cells.map((cell) => cell.textContent).join('\n'), path);
        cells.forEach((cell, index) => { cell.innerHTML = lines[index]; });
    }
}
