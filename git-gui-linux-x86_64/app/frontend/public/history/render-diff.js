'use strict';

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

function appendDiffNote(body, text) {
    const cell = body.insertRow().insertCell();
    cell.colSpan = 4;
    cell.className = 'diff-note';
    cell.textContent = text;
}

function renderFileDiff(file, patch, openSource = openCodeView) {
    const panel = document.createElement('details');
    panel.className = 'diff-file';
    panel.open = true;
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

    const scroll = document.createElement('div');
    scroll.className = 'diff-scroll';
    const table = document.createElement('table');
    table.className = 'diff-table';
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
    const removed = [];
    const added = [];
    const notes = [];
    let hunkIndex = 0;
    let oldLine;
    let newLine;

    function flushChanges() {
        for (let index = 0; index < Math.max(removed.length, added.length); index++) {
            appendDiffRow(body, removed[index], added[index], true);
        }
        removed.length = 0;
        added.length = 0;
        for (const note of notes) appendDiffNote(body, note);
        notes.length = 0;
    }

    for (const line of patch.split('\n')) {
        if (line.startsWith('@@ ')) {
            flushChanges();
            const hunk = file.hunks[hunkIndex++];
            oldLine = hunk.oldStart;
            newLine = hunk.newStart;
            appendDiffNote(body, line);
        } else if (hunkIndex > 0) {
            const text = line.slice(1);
            switch (line[0]) {
                case '-': removed.push({ number: oldLine++, text }); break;
                case '+': added.push({ number: newLine++, text }); break;
                case ' ':
                    flushChanges();
                    appendDiffRow(body, { number: oldLine++, text }, { number: newLine++, text });
                    break;
                case '\\':
                    notes.push(line);
                    break;
            }
        }
    }
    flushChanges();
    highlightDiffCells(table, file.newPath ?? file.oldPath ?? file.path);
    scroll.appendChild(table);
    panel.appendChild(scroll);
    return panel;
}

function renderDiff(diff) {
    const files = diff.files ?? [];
    const additions = files.reduce((total, file) => total + file.additions, 0);
    const deletions = files.reduce((total, file) => total + file.deletions, 0);
    $('diff-summary').textContent = files.length
        ? files.length + ' tệp thay đổi, +' + additions + ' dòng, −' + deletions + ' dòng'
        : 'Không có thay đổi nào.';
    const patches = (diff.raw ?? '').split(/^diff --git /m).slice(1);
    const output = $('diff-output');
    output.replaceChildren(...files.map((file, index) => renderFileDiff(file, patches[index] ?? '')));
    output.hidden = files.length === 0;
}
