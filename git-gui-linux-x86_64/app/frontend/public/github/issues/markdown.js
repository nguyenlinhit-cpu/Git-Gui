'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (issues/markdown.js)
 * ============================================================================
 * - Cung cấp bộ 4 hàm tiện ích dùng chung cho toàn bộ tính năng Issues và
 *   Labels của GitHub:
 *   1. Tạo viên nhãn màu (`issueLabelPill`) tự động chọn màu chữ đen hoặc trắng
 *      để luôn dễ đọc theo độ sáng nền (chuẩn WCAG).
 *   2. Lọc sạch HTML Markdown và đóng gói vào tài liệu `iframe` cách ly an toàn
 *      kèm chính sách bảo mật CSP (`issueMarkdownDocument`) để chống mã độc XSS.
 *   3. Gửi văn bản Markdown lên GitHub render xem trước (`loadIssueMarkdown`).
 *   4. Chèn cú pháp định dạng Markdown (in đậm, in nghiêng, code, link, danh
 *      sách, checklist…) vào đúng đoạn văn bản đang bôi đen (`formatIssueText`).
 * - Hình dung đơn giản: Là "hộp đồ nghề Markdown & bảo mật" giúp hiển thị mô tả
 *   issue và bình luận giống hệt GitHub mà vẫn an toàn tuyệt đối.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `issues/issue-view.js`, `issues/issue-detail.js`,
 *   `issues/issue-editor.js` và `labels/manage-labels.js`.
 * - Gọi API backend `POST /api/github/issues/preview` qua `api()`.
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. `loadIssueMarkdown()` gửi Markdown lên `/api/github/issues/preview` để nhận
 *    HTML đã render từ GitHub.
 * 2. `issueMarkdownDocument()` phân tích HTML đó bằng `DOMParser`, gỡ bỏ thẻ
 *    nguy hiểm (`script`, `iframe`, `form`...), thuộc tính `on*`, kiểm tra URL
 *    an toàn cho liên kết rồi nhúng vào `iframe.srcdoc` với CSP nghiêm ngặt.
 * 3. `formatIssueText()` hỗ trợ thanh công cụ định dạng nhanh khi soạn issue/comment.
 * ============================================================================
 */

/**
 * Chức năng: Tạo một thẻ `<span>` dạng viên thuốc (pill) hiển thị tên label GitHub với màu nền theo mã hex và tự chọn màu chữ đen/trắng có độ tương phản tốt nhất.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `label` (đối tượng `{ name, color }`, trong đó `color` là mã hex 6 ký tự không có dấu `#`).
 *   - Đầu ra: Phần tử HTML `<span class="gh-label-pill">`.
 * Gọi đến đâu: Dùng `document.createElement()` và công thức độ sáng tương đối sRGB (WCAG).
 * Cách hoạt động:
 *   - Bước 1: Kiểm tra `label.color` có đúng 6 chữ số hex không; nếu không hợp lệ thì dùng màu xám dự phòng `6e7681`.
 *   - Bước 2: Tách 3 kênh màu R, G, B, tuyến tính hóa gamma sRGB rồi tính độ sáng tương đối (`0.2126*R + 0.7152*G + 0.0722*B`).
 *   - Bước 3: Nếu nền sáng (`> 0.179`) thì dùng chữ đen `#000`, ngược lại dùng chữ trắng `#fff`.
 */
function issueLabelPill(label) {
    const pill = document.createElement('span');
    pill.className = 'gh-label-pill';
    pill.textContent = label.name;
    const color = /^[a-f0-9]{6}$/i.test(label.color || '') ? label.color : '6e7681';
    // Quy đổi sRGB sang độ sáng tuyến tính theo chuẩn WCAG để tự động chọn màu chữ đen/trắng dễ đọc.
    const rgb = [0, 2, 4].map(index => parseInt(color.slice(index, index + 2), 16) / 255).map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4);
    pill.style.backgroundColor = '#' + color;
    pill.style.color = rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722 > .179 ? '#000' : '#fff';
    return pill;
}

/**
 * Chức năng: Làm sạch (sanitize) HTML đã render từ Markdown và bọc thành một trang HTML hoàn chỉnh có chính sách CSP chặt chẽ để hiển thị an toàn bên trong `iframe.srcdoc`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `html` (chuỗi HTML do API preview Markdown trả về).
 *   - Đầu ra: Chuỗi tài liệu `<!doctype html>...` đã loại bỏ script/sự kiện độc hại, chuẩn hóa link mở tab mới và phối màu theo giao diện sáng/tối hiện tại.
 * Gọi đến đâu: Dùng `DOMParser` và `URL` chuẩn của trình duyệt.
 * Cách hoạt động:
 *   - Bước 1: Phân tích chuỗi `html` bằng `DOMParser` (không chạy script) và xóa sạch mọi thẻ nguy hiểm (`script`, `iframe`, `object`, `embed`, `form`, `base`, `meta`, `link`).
 *   - Bước 2: Xóa toàn bộ thuộc tính sự kiện `on*` (như `onclick`, `onerror`) và thuộc tính `srcdoc` trên mọi phần tử.
 *   - Bước 3: Duyệt mọi thẻ `<a>`, chỉ giữ liên kết có giao thức an toàn (`https:`, `http:`, `mailto:`), bắt buộc mở tab mới (`_blank`) kèm `noopener noreferrer`.
 *   - Bước 4: Đóng gói kết quả cùng `<meta http-equiv="Content-Security-Policy">` chặn mọi script/nguồn lạ và CSS đồng bộ màu nền/chữ với chủ đề sáng/tối của ứng dụng.
 */
function issueMarkdownDocument(html) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    // Xóa các thẻ có khả năng thực thi mã, nhúng tài nguyên lạ hoặc gửi biểu mẫu trái phép.
    parsed.querySelectorAll('script,iframe,object,embed,form,base,meta,link').forEach(node => node.remove());
    for (const node of parsed.querySelectorAll('*')) for (const attribute of [...node.attributes]) {
        if (/^on/i.test(attribute.name) || attribute.name === 'srcdoc') node.removeAttribute(attribute.name);
    }
    for (const anchor of parsed.querySelectorAll('a')) {
        try {
            const url = new URL(anchor.getAttribute('href') || '', 'https://github.com/');
            // Chặn các giao thức nguy hiểm như javascript: hoặc data: trong thẻ liên kết.
            if (!['https:', 'http:', 'mailto:'].includes(url.protocol)) anchor.removeAttribute('href');
            else anchor.href = url.href;
        } catch { anchor.removeAttribute('href'); }
        anchor.target = '_blank';
        anchor.rel = 'noopener noreferrer';
    }
    const light = document.documentElement.dataset.theme === 'light';
    return '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https://github.com https://*.githubusercontent.com data:; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><style>'
        + 'body{font:14px/1.6 system-ui;margin:16px;overflow-wrap:anywhere;color:' + (light ? '#1f2328' : '#e6edf3') + ';background:' + (light ? '#fff' : '#0d1117') + '}a{color:#58a6ff}pre,code{font-family:monospace;background:' + (light ? '#f0f2f4' : '#161b22') + ';border-radius:5px}pre{padding:12px;overflow:auto}blockquote{border-left:3px solid #6e7681;margin-left:0;padding-left:12px;color:#8b949e}img{max-width:100%}table{border-collapse:collapse}td,th{border:1px solid #6e7681;padding:6px 12px}hr{border:0;border-top:1px solid #6e7681}</style>' + parsed.body.innerHTML;
}

/**
 * Chức năng: Gửi văn bản Markdown lên server render theo chuẩn GitHub Flavored Markdown và nạp kết quả đã làm sạch vào một khung `<iframe>`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `context` (`ghIssueContext`), `text` (chuỗi Markdown cần hiển thị), `frame` (phần tử `<iframe>` đích), `status` (phần tử hiển thị trạng thái tải/lỗi).
 *   - Đầu ra: Promise hoàn tất sau khi gán `frame.srcdoc` và ẩn dòng trạng thái (hoặc hiện lỗi nếu gọi API thất bại).
 * Gọi đến đâu: Gọi API `POST /api/github/issues/preview` qua `api()` và `issueMarkdownDocument()`.
 * Cách hoạt động:
 *   - Bước 1: Tạo mã phiên `token` duy nhất gắn vào `frame.dataset.request` để tránh kết quả cũ ghi đè lên lần xem mới.
 *   - Bước 2: Xóa nội dung cũ của iframe, đặt `referrerPolicy = 'no-referrer'`, hiện dòng "Đang tải Preview…".
 *   - Bước 3: Gọi `/api/github/issues/preview`; nếu `context` và `frame.dataset.request` vẫn khớp thì gọi `issueMarkdownDocument(html)` gán vào `frame.srcdoc` và ẩn trạng thái.
 *   - Bước 4: Nếu lỗi mạng/API thì hiển thị thông báo lỗi ngay trên phần tử `status`.
 */
async function loadIssueMarkdown(context, text, frame, status) {
    const token = String(++context.markdownSeq);
    frame.dataset.request = token;
    frame.srcdoc = '';
    frame.referrerPolicy = 'no-referrer';
    status.hidden = false;
    status.textContent = 'Đang tải Preview…';
    try {
        const {html} = await api('/api/github/issues/preview', {owner: context.owner, repo: context.repo, text});
        // Chống race condition nếu người dùng đã gõ lại hoặc đóng/chuyển issue trước khi API trả về.
        if (context !== ghIssueContext || frame.dataset.request !== token) return;
        frame.srcdoc = issueMarkdownDocument(html);
        status.textContent = '';
        status.hidden = true;
    } catch (error) {
        if (context === ghIssueContext && frame.dataset.request === token) status.textContent = error.message;
    }
}

/**
 * Chức năng: Chèn nhanh cú pháp định dạng Markdown (đậm, nghiêng, code, link, tiêu đề, trích dẫn, danh sách, ô công việc) vào vùng văn bản đang chọn trong ô `<textarea>`.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `input` (ô `<textarea>` soạn nội dung issue hoặc bình luận), `format` (`'bold' | 'italic' | 'code' | 'link' | 'heading' | 'quote' | 'list' | 'task'`).
 *   - Đầu ra: Thay thế đoạn văn bản đang bôi đen bằng đoạn đã bọc cú pháp Markdown, giữ trạng thái chọn và phát sự kiện `input`.
 * Gọi đến đâu: Dùng `input.setRangeText()`, `input.focus()`, `input.dispatchEvent(new Event('input'))`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu ô nhập đang bị khóa (`input.disabled`).
 *   - Bước 2: Lấy đoạn văn bản đang bôi đen (nếu chưa bôi đen gì thì dùng chữ mẫu `'text'`).
 *   - Bước 3: Nếu là kiểu cặp ký tự (`bold`, `italic`, `code`, `link`) thì bọc hai đầu; nếu là kiểu tiền tố dòng (`heading`, `quote`, `list`, `task`) thì thêm tiền tố vào đầu mỗi dòng.
 *   - Bước 4: Chèn vào ô nhập bằng `setRangeText(..., 'select')`, trả focus và bắn sự kiện `input` để các nút phụ thuộc nội dung (như nút Gửi bình luận) tự cập nhật.
 */
function formatIssueText(input,format) {
    if(input.disabled)return;
    const start=input.selectionStart;const end=input.selectionEnd;const selected=input.value.slice(start,end)||'text';
    const pairs={bold:['**','**'],italic:['_','_'],code:['`','`'],link:['[','](https://)']};
    const prefix={heading:'### ',quote:'> ',list:'- ',task:'- [ ] '};
    const replacement=pairs[format]?pairs[format][0]+selected+pairs[format][1]:selected.split('\n').map(line=>(prefix[format]||'')+line).join('\n');
    input.setRangeText(replacement,start,end,'select');input.focus();input.dispatchEvent(new Event('input',{bubbles:true}));
}
