'use strict';

function fileIconCode(path) {
    const base = path.split('/').pop().toLowerCase();
    if (base === 'dockerfile') return 'DK';
    if (base.endsWith('.zig')) return 'ZG';
    if (base.endsWith('.php')) return 'PH';
    if (base.endsWith('.js')) return 'JS';
    if (base.endsWith('.json')) return '{}';
    if (base.endsWith('.md')) return 'MD';
    if (base.endsWith('.sh')) return 'SH';
    return 'TX';
}

function buildFileTree(paths) {
    const root = { dirs: new Map(), files: [] };
    for (const fullPath of paths) {
        const parts = fullPath.split('/');
        let node = root;
        for (let i = 0; i < parts.length - 1; i++) {
            const name = parts[i];
            if (!node.dirs.has(name)) {
                node.dirs.set(name, { dirs: new Map(), files: [], path: parts.slice(0, i + 1).join('/') });
            }
            node = node.dirs.get(name);
        }
        node.files.push({ name: parts[parts.length - 1], path: fullPath });
    }
    return root;
}

function hasDirtyInNode(node) {
    for (const f of node.files) if (dirtyMap.has(f.path)) return true;
    for (const sub of node.dirs.values()) if (hasDirtyInNode(sub)) return true;
    return false;
}

function createTreeItem(depth, iconText, nameText, opts = {}) {
    const li = document.createElement('li');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tree-btn' + (opts.selected ? ' selected' : '');
    btn.style.paddingLeft = `${depth}px`;
    if (opts.arrow !== undefined) {
        const arr = document.createElement('span');
        arr.className = 'tree-arrow';
        arr.textContent = opts.arrow;
        btn.appendChild(arr);
    }
    const ico = document.createElement('span');
    ico.className = 'tree-ico';
    ico.textContent = iconText;
    const nm = document.createElement('span');
    nm.className = 'tree-name';
    nm.textContent = nameText;
    btn.append(ico, nm);
    if (opts.dirDot) {
        const dot = document.createElement('span');
        dot.className = 'dir-dot';
        btn.appendChild(dot);
    }
    if (opts.badge) {
        const tag = document.createElement('span');
        tag.className = 'st-tag ' + opts.badge[1];
        tag.textContent = opts.badge[0];
        btn.appendChild(tag);
    }
    li.appendChild(btn);
    return { li, btn };
}

function renderTreeNode(container, node, depth) {
    for (const [name, sub] of [...node.dirs.entries()].sort((a, b) => a[0].localeCompare(b[0], 'vi'))) {
        const isOpen = expandedDirs.has(sub.path);
        const { li, btn } = createTreeItem(6 + depth * 12, 'DIR', name, {
            arrow: isOpen ? '▾' : '▸',
            dirDot: hasDirtyInNode(sub),
        });
        btn.addEventListener('click', () => {
            if (expandedDirs.has(sub.path)) expandedDirs.delete(sub.path);
            else expandedDirs.add(sub.path);
            renderExplorer();
        });
        container.appendChild(li);
        if (isOpen) renderTreeNode(container, sub, depth + 1);
    }

    for (const file of [...node.files].sort((a, b) => a.name.localeCompare(b.name, 'vi'))) {
        const { li, btn } = createTreeItem(18 + depth * 12, fileIconCode(file.path), file.name, {
            selected: selectedFile === file.path,
            badge: dirtyMap.get(file.path) ?? null,
        });
        btn.addEventListener('click', () => {
            selectedFile = file.path;
            renderExplorer();
            openCodeView(file.path, 'code');
        });
        container.appendChild(li);
    }
}

function renderExplorer() {
    const q = $('explorer-filter').value.trim().toLowerCase();
    const ul = $('explorer-tree');
    ul.replaceChildren();
    const list = q ? explorerFiles.filter((p) => p.toLowerCase().includes(q)) : explorerFiles;
    $('explorer-count').textContent = `${list.length} tệp`;
    $('explorer-empty').hidden = list.length !== 0;
    if (q) {
        for (const path of list.slice(0, 300)) {
            const { li, btn } = createTreeItem(8, fileIconCode(path), path, {
                selected: selectedFile === path,
                badge: dirtyMap.get(path) ?? null,
            });
            btn.addEventListener('click', () => { selectedFile = path; openCodeView(path, 'code'); });
            ul.appendChild(li);
        }
        return;
    }
    renderTreeNode(ul, buildFileTree(explorerFiles), 0);
}

async function loadExplorerList() {
    if (!repoCwd) return;
    const seq = ++explorerSeq;
    hideMsg($('explorer-error'));
    const { files } = await api('/api/explorer?cwd=' + encodeURIComponent(repoCwd));
    if (seq !== explorerSeq) return;
    explorerLoadedOnce = true;
    explorerFiles = Array.isArray(files) ? files : [];
    renderExplorer();
}

$('explorer-filter').addEventListener('input', renderExplorer);
$('explorer-refresh').addEventListener('click', () => loadExplorerList().catch((e) => showMsg($('explorer-error'), e.message, true)));
