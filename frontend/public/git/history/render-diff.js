/**
 * Làm gì: Dựng bảng nội dung trước và sau khi thay đổi mà không tạo quá nhiều dòng cùng lúc.
 * Dùng đến:
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
 */
'use strict';



/**
 * Làm gì: Chèn một hàng gồm 4 ô (số dòng cũ, nội dung cũ, số dòng mới, nội dung mới) vào thân bảng so sánh.
 * Cách làm:
 * 1. Tạo 1 hàng mới trong <tbody>.
 * 2. Lặp qua 2 phía (before với kiểu 'del', after với kiểu 'add'): tạo ô số dòng (gắn dữ liệu-line, dữ liệu-side) và ô nội dung code; nếu changed && entry thì gắn lớp màu nền đỏ (diff-line-del) hoặc xanh (diff-line-add).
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

/**
 * Làm gì: Thêm ghi chú về kết quả so sánh vào cả hai cột.
 * Cách làm:
 * 1. Tạo một hàng ghi chú cho mỗi bên.
 * 2. Đặt cùng nội dung vào hai cột để các hàng vẫn thẳng nhau.
 */
function appendDiffNote(body, text) {
    const cell = body.insertRow().insertCell();
    cell.colSpan = 4;
    cell.className = 'diff-note';
    cell.textContent = text;
}

/**
 * Làm gì: Dựng khung so sánh 2 cột (Trước / Sau) hoàn chỉnh cho một tệp duy nhất từ dữ liệu tệp và đoạn patch.
 * Cách làm:
 * 1. Tạo thẻ <details> kèm tiêu đề hiển thị tên tệp (hoặc tên cũ → tên mới nếu đổi tên), số dòng +/− và nút "Xem mã nguồn".
 * 2. Nếu tệp không có hunks (ví dụ tệp nhị phân hoặc chỉ đổi tên không sửa nội dung), hiện ghi chú văn bản thô rồi đưa ra kết quả luôn.
 * 3. Dựng bảng <table class="diff-table"> gồm 2 nhóm cột "Trước" và "Sau".
 * 4. Dựng từng trang khi deferred; diff nhỏ/GitHub giữ đầy đủ bảng và tô cú pháp.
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
    /**
     * Làm gì: Dựng nội dung so sánh khi người dùng mở một tệp.
     * Cách làm:
     * 1. Bỏ qua nếu đã dựng hoặc tệp vẫn đang thu gọn.
     * 2. Chuẩn bị bảng trước và sau, rồi đọc các đoạn thêm, xóa hoặc giữ nguyên.
     * 3. Chia nội dung lớn thành các lượt hiển thị và thêm nút xem tiếp.
     */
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

        /**
         * Làm gì: Ghép cặp song song các dòng bị xóa (removed) và dòng được thêm (added) đã tích lũy, lưu các cặp hàng và ghi chú để dựng DOM theo trang; dọn sạch 3 mảng tạm.
         * Cách làm:
         * 1. Lặp từ 0 đến số lượng lớn hơn giữa removed.length và added.length, ghép từng cặp vào.
         * 2. Xóa rỗng removed, added, in toàn bộ notes qua rồi xóa rỗng notes.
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
        /**
         * Làm gì: Hiển thị phần dòng tiếp theo của bảng so sánh.
         * Cách làm:
         * 1. Chọn số dòng được dựng trong lượt này, tối đa 200 dòng với nội dung lớn.
         * 2. Thêm dòng và ghi chú tương ứng vào bảng.
         * 3. Cập nhật số dòng còn lại hoặc ẩn nút xem tiếp khi đã hết.
         */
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

/**
 * Làm gì: Hiển thị toàn bộ kết quả so sánh của nhiều tệp lên tab So sánh (#diff-summary và #diff-output).
 * Cách làm:
 * 1. Cộng dồn tổng số dòng thêm (additions) và dòng xóa (deletions) trên tất cả các tệp để điền vào #diff-summary.
 * 2. Tách chuỗi diff.raw theo ranh giới đầu dòng ^diff --git để lấy đúng phần patch tương ứng với từng tệp.
 * 3. Giới hạn tổng patch mở ban đầu; các tệp còn lại chỉ dựng khi người dùng mở.
 * Dùng đến:
 * - frontend/public/git/history/compare-changes.js: chọn những phiên bản cần so sánh và tải bảng thay đổi của Git.
 * - frontend/public/shared/app.js: cung cấp cách gửi yêu cầu, hiện thông báo và đổi giao diện sáng tối cho các màn hình.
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
