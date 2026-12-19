const editor = (() => {
    const el = id => document.getElementById(id);
    const tree = el('tree'), viewer = el('viewer'), notice = el('notice');
    const a = el('rev-a'), b = el('rev-b');
    let cwd, file, comparing, generation = 0, view = 0;
    const get = (route, params = {}) => api('/api/' + route + '?' + new URLSearchParams({cwd, ...params}));
    function node(tag, text, cls = '') {
        const item = document.createElement(tag);
        item.className = cls;
        item.textContent = text;
        return item;
    }

    function reset() {
        changes.clear();
        generation++;
        view++;
        cwd = file = null;
        el("compare").disabled = true;
        comparing = false;
        for (const item of [tree, viewer, a, b]) item.replaceChildren();
        for (const item of [el('left-sidebar'), el('editor-bar'), el('revisions')]) item.hidden = true;
        el('repo-title').textContent = el('filename').textContent = notice.textContent = '';
        el('repo-state').textContent = 'Đang kiểm tra…';
    }

    function open(root, directory) {
        reset();
        cwd = root;
        el('repo-title').textContent = directory.split('/').pop();
        el('repo-title').title = directory;
        el('cwd').value = directory;
        el('repo-state').textContent = root ? '✓ Repo Git' : 'Thư mục này chưa phải repo Git';
        if (!root) {
            viewer.append(node('div', 'Chọn thư mục chứa repo Git hoặc khởi tạo repo ở phía trên.', 'empty'));
            return;
        }
        el('left-sidebar').hidden = el('editor-bar').hidden = false;
        tree.textContent = 'Đang tải…';
        refreshTree();
        historyPage();
        render();
    }

    let treeRequest = 0;
    function refreshTree() {
        const id = generation, request = ++treeRequest;
        get('explorer').then(({files}) => {
            if (generation === id && request === treeRequest) buildTree(files);
        }).catch(err => { if (generation === id && request === treeRequest) tree.textContent = err.message; });
    }

    const icons = {
        php:['php','#a5aaf3'], js:['JS','#e6c752'], ts:['TS','#489cdf'],
        css:['#','#56a8ed'], html:['<>','#ee8454'], json:['{}','#e8c568'],
        md:['↓','#55b5ce'], sh:['$','#92c75d'], nix:['❄','#7daae5'],
        xml:['<>','#b6cc69'], yaml:['≡','#cf8fe1'], yml:['≡','#cf8fe1'],
        lock:['≡','#aaa'], dockerfile:['▦','#50acdf'], license:['⚿','#ddc461'],
        gitignore:['◆','#eb7856'], dockerignore:['▦','#50acdf'], py:['Py','#64b2ff'],
        svg:['◈','#e6ad53'], png:['▧','#bd8ddd'], jpg:['▧','#bd8ddd']
    };
    const order = new Intl.Collator('vi', {numeric:true, sensitivity:'base'});
    let changes = new Map();
    function decorate() {
        for (const row of tree.querySelectorAll('[data-path]')) {
            const state = changes.get(row.dataset.path) || '';
            row.dataset.state = state;
            row.lastElementChild.textContent = state && row.tagName === 'SUMMARY' ? '●' : state;
        }
    }

    function updateStatus(status) {
        changes.clear();
        for (const item of status.files) {
            const state = item.conflicted ? '!' : item.untracked ? 'U' : item.worktree.trim() || item.index.trim();
            changes.set(item.path, state);
            const parts = item.path.split('/');
            parts.pop();
            while (parts.length) {
                changes.set(parts.join('/'), state);
                parts.pop();
            }
        }
        decorate();
    }

    function buildTree(files) {
        const expanded = new Set([...tree.querySelectorAll('details[open] > summary')].map(row => row.dataset.path));
        const scroll = tree.scrollTop;
        tree.replaceChildren();
        const root = new Map();
        for (const path of files) {
            const parts = path.split('/');
            const name = parts.pop();
            let dir = root;
            for (const part of parts) {
                if (!dir.has(part)) dir.set(part, new Map());
                dir = dir.get(part);
            }
            dir.set(name, null);
        }
        function populate(parent, items, prefix, depth) {
            const sorted = [...items].sort(([a,x],[b,y]) => Number(!x) - Number(!y) || order.compare(a,b));
            for (const [name, children] of sorted) {
                const path = prefix + name;
                const row = node(children ? 'summary' : 'button', '');
                row.dataset.path = path;
                row.style.setProperty('--depth', depth);
                row.title = path;
                if (children) {
                    const folder = document.createElement('details');
                    folder.open = expanded.has(path);
                    folder.append(row);
                    parent.append(folder);
                    populate(folder, children, path + '/', depth + 1);
                } else {
                    const ext = name.toLowerCase().split('.').pop();
                    const [symbol, color] = Object.hasOwn(icons, ext) ? icons[ext] : ['≡','var(--text-secondary)'];
                    const icon = node('span', symbol, 'file-icon');
                    icon.style.color = color;
                    icon.setAttribute('aria-hidden', 'true');
                    row.append(icon);
                    if (file === path) row.classList.add("selected");
                    row.onclick = () => {
                        tree.querySelector('.selected')?.classList.remove('selected');
                        row.classList.add('selected');
                        document.querySelector('.main-content').classList.add('files-mode');
                        file = path;
                        comparing = false;
                        render();
                    };
                    parent.append(row);
                }
                row.append(node('span', name, 'tree-name'), node('span', '', 'git-mark'));
            }
        }
        populate(tree, root, '', 0);
        tree.scrollTop = scroll;
        decorate();
        if (!files.length) tree.textContent = 'Repo chưa có tệp.';
    }

    function sourceLine(text) {
        const code = node('span', '', 'code');
        const tokens = /(\/\/.*|#[^!].*$)|("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')|\b(function|class|const|let|var|def|import|export|from|public|private|return|if|else|for|while|new|async|await|try|catch|throw|use|namespace|true|false|null)\b|(\$[\w]+)|\b(\d+)\b/g;
        let start = 0;
        for (const match of text.matchAll(tokens)) {
            code.append(text.slice(start, match.index));
            const kind = match[1] ? 'comment' : match[2] ? 'string' : match[3] ? 'keyword' : match[4] ? 'variable' : 'number';
            code.append(node('span', match[0], kind));
            start = match.index + match[0].length;
        }
        code.append(text.slice(start));
        return code;
    }
    async function historyPage() {
        const id = generation, skip = a.length;
        el('older').disabled = true;
        try {
            const {commits} = await fetchHistory(cwd, 100, skip);
            if (generation !== id) return;
            for (const c of commits) {
                for (const select of [a, b]) select.add(new Option(c.shortHash + ' · ' + c.subject, c.hash));
            }
            if (!skip && a.length > 1) a.selectedIndex = 1;
            el('older').hidden = commits.length < 100;
            el('revisions').hidden = !a.length;
            el('compare').disabled = a.length < 2;
            el('compare').title = a.length < 2 ? 'Cần ít nhất hai commit' : '';
        } catch (err) {
            if (generation === id) notice.textContent = err.message;
        } finally {
            if (generation === id) el('older').disabled = false;
        }
    }

    const relative = new Intl.RelativeTimeFormat('vi', {numeric: 'auto'});
    function age(seconds) {
        const delta = seconds - Date.now() / 1000;
        for (const [unit, size] of [['year',31536000], ['month',2592000], ['day',86400], ['hour',3600], ['minute',60]]) {
            if (Math.abs(delta) >= size) return relative.format(Math.trunc(delta / size), unit);
        }
        return 'vừa xong';
    }

    function showSource(code, blame) {
        const lines = code.split(/\r?\n/);
        if (!lines.at(-1)) lines.pop();
        if (!lines.length) {
            viewer.append(node('div', 'Tệp trống', 'empty'));
            return;
        }
        const table = node('div', '', 'code-lines');
        const hint = node('span', '', 'inline-blame');
        const card = node('div', '', 'blame-card');
        card.setAttribute('role', 'tooltip');
        card.hidden = true;
        let active;
        function details() {
            if (!card.childElementCount || !hint.isConnected) return;
            const box = hint.getBoundingClientRect();
            card.hidden = false;
            card.style.left = Math.max(8, Math.min(box.left, innerWidth - card.offsetWidth - 8)) + 'px';
            card.style.top = (box.bottom + card.offsetHeight + 10 < innerHeight
                ? box.bottom + 4 : Math.max(8, box.top - card.offsetHeight - 4)) + 'px';
        }
        function hide() { card.hidden = true; }
        hint.onmouseenter = details;
        hint.onmouseleave = hide;
        viewer.onscroll = hide;
        function select(row) {
            if (row === active) return;
            hide();
            active?.classList.remove('current');
            if (active) active.tabIndex = -1;
            active = row;
            row.classList.add('current');
            row.tabIndex = 0;
            hint.remove();
            card.replaceChildren();
            const entry = blame[Number(row.dataset.index)];
            if (!entry) return;
            if (/^0+$/.test(entry.hash)) {
                hint.textContent = 'Bạn • Thay đổi chưa commit';
            } else {
                hint.textContent = entry.author + ', ' + age(entry.authorTime) + ' • ' + entry.summary;
                card.append(node('strong', entry.author + ' · ' + entry.email),
                    node('div', new Date(entry.authorDate).toLocaleString('vi-VN')),
                    node('p', entry.summary), node('code', entry.hash));
            }
            row.append(hint);
        }
        lines.forEach((line, i) => {
            const row = node('div', '', 'source-row');
            row.tabIndex = -1;
            row.dataset.index = i;
            row.append(node('span', i + 1, 'num'), sourceLine(line));
            table.append(row);
        });
        table.onfocusin = event => select(event.target.closest('.source-row'));
        table.onclick = event => {
            const row = event.target.closest('.source-row');
            if (row) select(row);
            if (event.target === hint) details();
        };
        table.onkeydown = event => {
            if (event.key === 'Escape') hide();
            if (event.key === 'Enter') details();
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
            event.preventDefault();
            const next = event.key === 'ArrowUp' ? active.previousElementSibling : active.nextElementSibling;
            next?.focus();
        };
        viewer.append(table, card);
        select(table.firstElementChild);
    }

    async function render() {
        const id = ++view;
        viewer.replaceChildren();
        notice.textContent = '';
        el('filename').textContent = comparing ? 'Tất cả tệp thay đổi' : file || '';
        el('target').hidden = !comparing;
        el('restore-file').hidden = comparing || !file;
        el('source').setAttribute('aria-pressed', String(!comparing));
        el('compare').setAttribute('aria-pressed', String(comparing));
        if (!comparing && !file) {
            viewer.append(node('div', 'Chọn tệp để xem code và tác giả từng dòng.', 'empty'));
            return;
        }
        notice.textContent = 'Đang tải…';
        try {
            if (comparing) {
                const {diff} = await get('diff', {mode: 'commits', from: a.value, to: b.value});
                if (view !== id) return;
                notice.textContent = diff.files.length ? a.value.slice(0,8) + ' → ' + b.value.slice(0,8) + ' · ' + diff.files.length + ' tệp' : 'Không có thay đổi.';
                splitDiff(diff.raw);
                return;
            }
            const {code} = await get('explorer', {file});
            if (view !== id) return;
            let blame = [];
            notice.textContent = '';
            try {
                blame = (await get('blame', {file})).lines;
            } catch (err) {
                if (view === id) notice.textContent = 'Chưa có blame · ' + err.message;
            }
            if (view !== id) return;
            showSource(code, blame);
        } catch (err) {
            if (view === id) notice.textContent = err.message;
        }
    }

    function splitDiff(raw) {
        let left, right, old, next, removed = [], added = [], active = false;
        function cell(column, number, content, cls = '') {
            const row = node('div', '', 'line ' + cls);
            row.append(node('span', number, 'num'), sourceLine(content));
            column.append(row);
        }
        function flush() {
            for (let i = 0; i < Math.max(removed.length, added.length); i++) {
                cell(left, i < removed.length ? old++ : '', removed[i] ?? '', i < removed.length ? 'minus' : 'gap');
                cell(right, i < added.length ? next++ : '', added[i] ?? '', i < added.length ? 'plus' : 'gap');
            }
            removed = []; added = [];
        }
        for (const line of raw.split('\n')) {
            const match = line.match(/^@@ -(\d+)(?:,\d+)? \+(\d+)/);
            if (line.startsWith('diff --git ')) {
                flush();
                active = false;
                const pair = node('div', '', 'pair');
                left = node('div', ''); right = node('div', '');
                pair.append(left, right);
                viewer.append(node('div', line.slice(11), 'diff-title'), pair);
            } else if (match) {
                flush();
                active = true;
                old = Number(match[1]); next = Number(match[2]);
                cell(left, 'A', line, 'hunk'); cell(right, 'B', line, 'hunk');
            } else if (!active) {
                if (left && /^(Binary|rename |new file|deleted file|old mode|new mode)/.test(line)) {
                    cell(left, '', line); cell(right, '', line);
                }
            } else if (line.startsWith('-')) removed.push(line.slice(1));
            else if (line.startsWith('+')) added.push(line.slice(1));
            else if (line.startsWith(' ')) {
                flush();
                cell(left, old++, line.slice(1)); cell(right, next++, line.slice(1));
            }
        }
        flush();
    }

    async function restore(scope) {
        const id = generation, hash = a.value;
        const label = scope === 'file' ? file : 'toàn bộ tệp Git theo dõi';
        if (!confirm('Khôi phục ' + label + ' trong ' + cwd + ' về ' + a.selectedOptions[0].text + '?\nThay đổi sẽ được stage. Lịch sử commit vẫn giữ nguyên.')) return;
        try {
            await api('/api/restore', {cwd, hash, scope, file});
            if (generation !== id) return;
            cwdInput.value = cwd;
            await loadCheck();
            notice.textContent = 'Đã khôi phục về ' + hash.slice(0,8) + '. Xem Commit & History để kiểm tra và commit.';
        } catch (err) {
            if (generation === id) notice.textContent = err.message;
        }
    }
    el('restore-file').onclick = () => restore('file');
    el('restore-repo').onclick = () => restore('repo');
    el('older').onclick = historyPage;
    el('compare').onclick = () => { comparing = true; render(); };
    el('source').onclick = () => { comparing = false; render(); };
    a.onchange = b.onchange = () => { if (comparing) render(); };
    return {open, reset, updateStatus, refreshTree};
})();
