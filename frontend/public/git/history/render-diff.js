'use strict';

/*
 * ============================================================================
 * FILE: frontend/public/git/history/render-diff.js
 * ============================================================================
 * CHỨC NĂNG CỦA FILE:
 *   Biến đổi văn bản so sánh thô (`git diff` patch) thành bảng so sánh 2 cột
 *   trực quan đặt cạnh nhau ("Trước" bên trái màu đỏ cho dòng bị xóa, "Sau" bên
 *   phải màu xanh cho dòng mới thêm), có số dòng rõ ràng và tô màu cú pháp code.
 *   Tưởng tượng giống như đặt 2 tờ giấy bản cũ và bản mới cạnh nhau, gạch màu
 *   những câu bị sửa để nhìn phát biết ngay chỗ nào thay đổi.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 *   - Được gọi bởi `compare-changes.js` (`renderDiff`) cho kho Git cục bộ và
 *     có thể được các module GitHub tái sử dụng (`renderFileDiff`) khi xem diff
 *     commit trực tuyến.
 *   - Gọi `openCodeView()` (`read-file.js`) khi bấm nút "Xem mã nguồn" trên mỗi
 *     tệp, `highlightDiffCells()` (`files/syntax/highlight-code.js`) để tô màu
 *     cú pháp từng ô code, và `$` (`app.js`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 *   Bước 1: `renderDiff(diff)` tính tổng số tệp, tổng số dòng thêm/xóa để hiện
 *           tóm tắt và tách chuỗi `diff.raw` theo từng khối `diff --git `.
 *   Bước 2: Với mỗi tệp, `renderFileDiff()` dựng một thẻ `<details>` có thể
 *           đóng/mở, tiêu đề tên tệp, nút "Xem mã nguồn" và bảng 4 cột (số dòng
 *           cũ, mã cũ, số dòng mới, mã mới).
 *   Bước 3: Đọc từng dòng patch (`@@`, `-`, `+`, ` `, `\`), gom các dòng xóa (`-`)
 *           và thêm (`+`) liên tiếp rồi ghép cặp song song thành từng hàng bằng
 *           `flushChanges()` và `appendDiffRow()`.
 *   Bước 4: Diff local lớn chỉ dựng khi mở và chia theo 200 hàng; diff nhỏ giữ tô cú pháp.
 * ============================================================================
 */

/*
 * Chức năng: Chèn một hàng gồm 4 ô (số dòng cũ, nội dung cũ, số dòng mới, nội dung mới) vào thân bảng so sánh.
 * Đầu vào / Đầu ra: Nhận `body` (thẻ `<tbody>`), `before` (`{ number, text }` bên trái hoặc undefined),
 *                   `after` (`{ number, text }` bên phải hoặc undefined), `changed` (true nếu là dòng thay đổi để tô nền đỏ/xanh);
 *                   chèn trực tiếp 1 dòng `<tr>` vào `body`.
 * Gọi đến đâu: Thao tác trực tiếp DOM (`insertRow`, `insertCell`).
 * Cách hoạt động:
 *   Bước 1: Tạo 1 hàng mới trong `<tbody>`.
 *   Bước 2: Lặp qua 2 phía (`before` với kiểu `'del'`, `after` với kiểu `'add'`): tạo ô số dòng (gắn `data-line`, `data-side`)
 *           và ô nội dung code; nếu `changed && entry` thì gắn lớp màu nền đỏ (`diff-line-del`) hoặc xanh (`diff-line-add`).
 */
function appendDiffRow(body, before, after, changed = false) {
    const row = body.insertRow();
    for (const [entry, style] of [[before, 'del'], [after, 'add']]) {
        const number = row.insertCell();
        number.className = 'diff-number';
        number.textContent = entry?.number ?? '';
        if (entry) { number.dataset.line = String(entry.number); number.dataset.side = style === 'del' ? 'old' : 'new'; }
        const code = row.insertCell();
        code.className = 'diff-code';
        code.textContent = entry?.text ?? '';
        if (changed && entry) {
            number.classList.add('diff-line-' + style);
            code.classList.add('diff-line-' + style);
        }
    }
}

/*
 * Chức năng: Chèn một dòng ghi chú toàn chiều rộng (4 cột) vào bảng diff (dùng cho tiêu đề đoạn `@@ ... @@` hoặc chú thích `\` của git).
 * Đầu vào / Đầu ra: Nhận `body` (`<tbody>`) và `text` (chuỗi ghi chú); chèn trực tiếp 1 hàng ghi chú vào bảng.
 * Gọi đến đâu: Thao tác trực tiếp DOM (`insertRow`, `insertCell`).
 * Cách hoạt động:
 *   Bước 1: Tạo một ô có `colSpan = 4`, gắn lớp `diff-note` và điền nội dung `text`.
 */
function appendDiffNote(body, text) {
    const cell = body.insertRow().insertCell();
    cell.colSpan = 4;
    cell.className = 'diff-note';
    cell.textContent = text;
}

/*
 * Chức năng: Dựng khung so sánh 2 cột (Trước / Sau) hoàn chỉnh cho một tệp duy nhất từ dữ liệu `file` và đoạn `patch`.
 * Đầu vào / Đầu ra: Nhận `file` (metadata: `oldPath`, `newPath`, `path`, `additions`, `deletions`, `hunks`),
 *                   `patch` (chuỗi diff thô của riêng tệp đó), và `openSource` (hàm mở xem mã nguồn, mặc định `openCodeView`);
 *                   `deferred` dùng cho diff local lớn: mở mới dựng và thêm tối đa 200 hàng mỗi lượt;
 *                   trả về phần tử `<details class="diff-file">` sẵn sàng gắn lên trang.
 * Gọi đến đâu: Gọi `appendDiffRow`, `appendDiffNote`, `openSource` (`openCodeView`), và `highlightDiffCells` (`highlight-code.js`).
 * Cách hoạt động:
 *   Bước 1: Tạo thẻ `<details>` kèm tiêu đề hiển thị tên tệp (hoặc `tên cũ → tên mới` nếu đổi tên), số dòng `+`/`−` và nút "Xem mã nguồn".
 *   Bước 2: Nếu tệp không có `hunks` (ví dụ tệp nhị phân hoặc chỉ đổi tên không sửa nội dung), hiện ghi chú văn bản thô rồi trả về luôn.
 *   Bước 3: Dựng bảng `<table class="diff-table">` gồm 2 nhóm cột "Trước" và "Sau".
 *   Bước 4: Duyệt từng dòng của `patch`:
 *           - Dòng `@@ `: xả nhóm thay đổi trước đó (`flushChanges`), lấy số dòng bắt đầu của hunk mới và ghi dòng tiêu đề hunk.
 *           - Dòng `-`: gom vào hàng đợi `removed`; dòng `+`: gom vào hàng đợi `added`.
 *           - Dòng ` ` (ngữ cảnh không đổi): xả các dòng xóa/thêm đã gom thành các hàng ghép đôi rồi vẽ dòng không đổi ở cả 2 cột.
 *           - Dòng `\` (ví dụ `\ No newline at end of file`): gom vào `notes` để in ngay sau khối thay đổi.
 *   Bước 5: Dựng từng trang khi deferred; diff nhỏ/GitHub giữ đầy đủ bảng và tô cú pháp.
 */
function renderFileDiff(file, patch, openSource = openCodeView, deferred = false) {
    const panel = document.createElement('details');
    panel.className = 'diff-file';
    panel.open = !deferred;
    if (deferred) panel.title = 'Mở tệp để xem diff; dùng Xem tiếp để đọc phần còn lại.';
    const title = document.createElement('summary');
    const name = document.createElement('strong');
    name.textContent = file.oldPath && file.newPath && file.oldPath !== file.newPath
        ? file.oldPath + ' → ' + file.newPath : file.path;
    const counts = document.createElement('span');
    counts.className = 'muted';
    counts.textContent = '+' + file.additions + ' / −' + file.deletions;
    title.append(name, counts);
    panel.appendChild(title);
    if (file.newPath && openSource) {
        const source = document.createElement('button');
        source.type = 'button';
        source.className = 'row-act diff-source';
        source.textContent = 'Xem mã nguồn';
        source.addEventListener('click', () => openSource(file.newPath));
        panel.appendChild(source);
    }

    if (!file.hunks.length) {
        const note = document.createElement('pre');
        note.className = 'diff-note';
        note.textContent = patch.trim() || 'Không có dòng mã thay đổi.';
        panel.appendChild(note);
        return panel;
    }

    let rendered = false;
    function renderContent() {
        if (rendered || !panel.open) return;
        rendered = true;
        const scroll = document.createElement('div');
        scroll.className = 'diff-scroll';
        const table = document.createElement('table');
        table.className = 'diff-table';
        if (deferred) table.classList.add('diff-large');
        for (let side = 0; side < 2; side++) {
            const columns = document.createElement('colgroup');
            const gutter = document.createElement('col');
            gutter.className = 'diff-gutter';
            columns.append(gutter, document.createElement('col'));
            table.appendChild(columns);
        }
        const heading = table.createTHead().insertRow();
        for (const label of ['Trước', 'Sau']) {
            const column = document.createElement('th');
            column.colSpan = 2;
            column.scope = 'colgroup';
            column.textContent = label;
            heading.appendChild(column);
        }
        const body = table.createTBody();
        const rows = [];
        const removed = [];
        const added = [];
        const notes = [];
        let hunkIndex = 0;
        let oldLine;
        let newLine;

        /*
         * Chức năng: Ghép cặp song song các dòng bị xóa (`removed`) và dòng được thêm (`added`) đã tích lũy,
         *            lưu các cặp hàng và ghi chú để dựng DOM theo trang; dọn sạch 3 mảng tạm.
         * Đầu vào / Đầu ra: Đọc và làm rỗng `removed`, `added`, `notes`; chèn các hàng vào `body`.
         * Gọi đến đâu: Gọi `appendDiffRow` và `appendDiffNote`.
         * Cách hoạt động:
         *   Bước 1: Lặp từ 0 đến số lượng lớn hơn giữa `removed.length` và `added.length`, ghép từng cặp vào `appendDiffRow(..., true)`.
         *   Bước 2: Xóa rỗng `removed`, `added`, in toàn bộ `notes` qua `appendDiffNote()` rồi xóa rỗng `notes`.
         */
        function flushChanges() {
            for (let index = 0; index < Math.max(removed.length, added.length); index++) {
                rows.push([removed[index], added[index], true]);
            }
            removed.length = 0;
            added.length = 0;
            for (const note of notes) rows.push([note]);
            notes.length = 0;
        }

        for (const line of patch.split('\n')) {
            if (line.startsWith('@@ ')) {
                flushChanges();
                const hunk = file.hunks[hunkIndex++];
                oldLine = hunk.oldStart;
                newLine = hunk.newStart;
                rows.push([line]);
            } else if (hunkIndex > 0) {
                // Bỏ ký tự tiền tố đầu dòng ('-', '+', ' ') để lấy đúng nội dung mã nguồn
                const text = line.slice(1);
                switch (line[0]) {
                    case '-': removed.push({ number: oldLine++, text }); break;
                    case '+': added.push({ number: newLine++, text }); break;
                    case ' ':
                        flushChanges();
                        rows.push([{ number: oldLine++, text }, { number: newLine++, text }]);
                        break;
                    case '\\':
                        notes.push(line);
                        break;
                }
            }
        }
        flushChanges();
        let nextRow = 0;
        const more = document.createElement('button');
        more.type = 'button';
        more.className = 'row-act';
        function appendRows() {
            const end = deferred ? Math.min(nextRow + 200, rows.length) : rows.length;
            for (; nextRow < end; nextRow++) {
                const row = rows[nextRow];
                if (row.length === 1) appendDiffNote(body, row[0]);
                else appendDiffRow(body, ...row);
            }
            more.hidden = nextRow === rows.length;
            more.textContent = 'Xem tiếp (' + (rows.length - nextRow) + ' dòng còn lại)';
        }
        appendRows();
        more.addEventListener('click', appendRows);
        if (!deferred) highlightDiffCells(table, file.newPath ?? file.oldPath ?? file.path);
        scroll.appendChild(table);
        panel.appendChild(scroll);
        panel.appendChild(more);
    }
    panel.addEventListener('toggle', renderContent);
    renderContent();
    return panel;
}

/*
 * Chức năng: Hiển thị toàn bộ kết quả so sánh của nhiều tệp lên tab So sánh (`#diff-summary` và `#diff-output`).
 * Đầu vào / Đầu ra: Nhận đối tượng `diff` (`{ files, raw }`) từ `/api/diff`; cập nhật dòng tóm tắt và chèn toàn bộ bảng diff từng tệp.
 * Gọi đến đâu: Gọi `renderFileDiff` và `$` (`app.js`).
 * Cách hoạt động:
 *   Bước 1: Cộng dồn tổng số dòng thêm (`additions`) và dòng xóa (`deletions`) trên tất cả các tệp để điền vào `#diff-summary`.
 *   Bước 2: Tách chuỗi `diff.raw` theo ranh giới đầu dòng `^diff --git ` để lấy đúng phần patch tương ứng với từng tệp.
 *   Bước 3: Giới hạn tổng patch mở ban đầu; các tệp còn lại chỉ dựng khi người dùng mở.
 */
function renderDiff(diff) {
    clearDiffView();
    const files = diff.files ?? [];
    const additions = files.reduce((total, file) => total + file.additions, 0);
    const deletions = files.reduce((total, file) => total + file.deletions, 0);
    $('diff-summary').textContent = files.length
        ? files.length + ' tệp thay đổi, +' + additions + ' dòng, −' + deletions + ' dòng'
        : 'Không có thay đổi nào.';
    // Cắt văn bản diff thô thành từng phần tương ứng từng tệp (bỏ phần rỗng trước cụm đầu tiên)
    const patches = (diff.raw ?? '').split(/^diff --git /m).slice(1);
    const output = $('diff-output');
    let visibleLines = 0;
    let visibleBytes = 0;
    output.replaceChildren(...files.map((file, index) => {
        const patch = patches[index] ?? '';
        const lines = (patch.match(/\n/g) ?? []).length;
        const deferred = index >= 20 || visibleLines + lines > 400 || visibleBytes + patch.length > 60000;
        if (!deferred) { visibleLines += lines; visibleBytes += patch.length; }
        return renderFileDiff(file, patch, undefined, deferred);
    }));
    output.hidden = files.length === 0;
}
