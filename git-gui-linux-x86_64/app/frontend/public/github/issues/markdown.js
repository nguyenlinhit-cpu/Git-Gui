/**
 * Làm gì: Dựng nội dung bài viết và nhãn để xem an toàn trong giao diện công việc.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/DiscussionController.php: nhận yêu cầu xem trao đổi, đăng bình luận và xem trước bài viết trên GitHub.
 */
'use strict';



/**
 * Làm gì: Tạo một nhãn màu để hiển thị trên công việc.
 * Cách làm:
 * 1. Đọc tên và màu của nhãn.
 * 2. Dựng phần hiển thị với nội dung và màu chữ phù hợp.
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
 * Làm gì: Làm sạch (sanitize) HTML đã render từ Markdown và bọc thành một trang HTML hoàn chỉnh có chính sách CSP chặt chẽ để hiển thị an toàn bên trong iframe.srcdoc.
 * Cách làm:
 * 1. Phân tích chuỗi html bằng DOMParser (không chạy script) và xóa sạch mọi thẻ nguy hiểm (script, iframe, object, embed, form, base, meta, link).
 * 2. Xóa toàn bộ thông tin được giữ sự kiện on* (như onclick, onerror) và thông tin được giữ srcdoc trên mọi phần tử.
 * 3. Duyệt mọi thẻ <a>, chỉ giữ liên kết có giao thức an toàn (https:, http:, mailto:), bắt buộc mở tab mới (_blank) kèm noopener noreferrer.
 * 4. Đóng gói kết quả cùng <meta http-equiv="Content-Security-Policy"> chặn mọi script/nguồn lạ và CSS đồng bộ màu nền/chữ với chủ đề sáng/tối của ứng dụng.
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
 * Làm gì: Tạo bản xem trước cho nội dung đang soạn.
 * Cách làm:
 * 1. Gửi nội dung văn bản tới phần xem trước trên máy chủ.
 * 2. Bỏ phản hồi không còn phù hợp rồi hiện nội dung hoặc lỗi.
 * Dùng đến:
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 * - backend/src/Http/GitHub/Issues/DiscussionController.php: nhận yêu cầu xem trao đổi, đăng bình luận và xem trước bài viết trên GitHub.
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
 * Làm gì: Chèn nhanh cú pháp định dạng Markdown (đậm, nghiêng, code, link, tiêu đề, trích dẫn, danh sách, ô công việc) vào vùng văn bản đang chọn trong ô <textarea>.
 * Cách làm:
 * 1. Bỏ qua nếu ô nhập đang bị khóa (input.disabled).
 * 2. Lấy đoạn văn bản đang bôi đen (nếu chưa bôi đen gì thì dùng chữ mẫu 'text').
 * 3. Nếu là kiểu cặp ký tự (bold, italic, code, link) thì bọc hai đầu; nếu là kiểu tiền tố dòng (heading, quote, list, task) thì thêm tiền tố vào đầu mỗi dòng.
 * 4. Chèn vào ô nhập bằng, trả focus và bắn sự kiện input để các nút phụ thuộc nội dung (như nút Gửi bình luận) tự cập nhật.
 */
function formatIssueText(input,format) {
    if(input.disabled)return;
    const start=input.selectionStart;const end=input.selectionEnd;const selected=input.value.slice(start,end)||'text';
    const pairs={bold:['**','**'],italic:['_','_'],code:['`','`'],link:['[','](https://)']};
    const prefix={heading:'### ',quote:'> ',list:'- ',task:'- [ ] '};
    const replacement=pairs[format]?pairs[format][0]+selected+pairs[format][1]:selected.split('\n').map(line=>(prefix[format]||'')+line).join('\n');
    input.setRangeText(replacement,start,end,'select');input.focus();input.dispatchEvent(new Event('input',{bubbles:true}));
}
