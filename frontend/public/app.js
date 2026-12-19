let checkNumber = 0;
// Frontend chỉ lo giao diện: gọi API backend rồi hiển thị.
// Dùng textContent nên đầu ra luôn được escape.
const info = document.getElementById('info');
const error = document.getElementById('error');
const initButton = document.getElementById('init');
const initBox = document.getElementById('init-box');
const initAdd = document.getElementById('init-add');
const initResult = document.getElementById('init-result');
const cwdInput = document.getElementById('cwd');
const roots = document.getElementById('roots');

function showError(message) {
    if (document.getElementById("repo-state").textContent === "Đang kiểm tra…") document.getElementById("repo-state").textContent = "Không thể kiểm tra thư mục";
    error.textContent = message;
    error.hidden = false;
}

async function loadCheck() {
    const check = ++checkNumber;
    if (document.getElementById("explorer-panel").hidden) document.querySelector("#activity button").click();
    repoCwd = null;
    editor.reset();
    document.querySelector('.main-content').classList.add('files-mode');
    error.hidden = true;
    info.hidden = true;
    initBox.hidden = true;
    commitBox.hidden = true;
    logBox.hidden = true;
    logPanel.hidden = true;
    diffBox.hidden = true;
    blameBox.hidden = true;
    logToggle.textContent = 'Xem lịch sử (git log)';

    const cwd = cwdInput.value.trim();
    const res = await fetch('/api/check' + (cwd ? '?cwd=' + encodeURIComponent(cwd) : ''));
    const data = await res.json();
    if (check !== checkNumber) return;
    if (data.allowedRoots) {
        roots.textContent = 'Thư mục được phép: ' + data.allowedRoots.join(', ');
    }
    if (!data.ok) throw new Error(data.error);

    const rows = {
        'Đường dẫn git': data.gitPath,
        'Phiên bản': data.version,
        'Thư mục': data.cwd,
        'Là repo git?': data.isRepository ? 'Có' : 'Không',
    };
    info.replaceChildren();
    for (const [label, value] of Object.entries(rows)) {
        const tr = info.insertRow();
        const th = document.createElement('th');
        th.align = 'left';
        th.textContent = label;
        tr.appendChild(th);
        tr.insertCell().textContent = value;
    }
    info.hidden = false;

    // Chưa phải repo thì cho phép khởi tạo (git init) tại thư mục đang chọn.
    initBox.hidden = data.isRepository;
    initButton.dataset.cwd = data.cwd;

    // Đã là repo thì hiện phần commit.
    const changedRepo = repoCwd !== (data.isRepository ? data.cwd : null);
    repoCwd = data.isRepository ? data.cwd : null;
    editor.open(repoCwd, data.cwd);
    if (changedRepo) resetDiffAndBlame();
    if (repoCwd !== null) {
        diffBox.hidden = false;
        blameBox.hidden = false;
        commitBox.hidden = false;
        logBox.hidden = false;
        await loadCommitState();
    }
}

document.getElementById('pick').addEventListener('submit', (e) => {
    e.preventDefault();
    initResult.hidden = true;
    loadCheck().catch((err) => showError(err.message));
});

initButton.addEventListener('click', async () => {
    error.hidden = true;
    initResult.hidden = true;
    initButton.disabled = true;
    try {
        const res = await fetch('/api/init', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ cwd: initButton.dataset.cwd, addAll: initAdd.checked }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.stderr ? `${data.error}\n${data.stderr}` : data.error);
        await loadCheck();

        // Kết quả: đã tạo repo, và (nếu chọn) đã add bao nhiêu file.
        let message = `Đã tạo repo tại ${data.init.path}.`;
        if (data.add?.error) {
            message += ` Nhưng git add lỗi: ${data.add.error}${data.add.stderr ? '\n' + data.add.stderr : ''}`;
        } else if (data.add) {
            const files = data.add.staged;
            message += files.length === 0
                ? ' Thư mục chưa có file nào để add.'
                : ` Đã add ${files.length} file: ${files.slice(0, 10).join(', ')}${files.length > 10 ? ', …' : ''}`;
        }
        initResult.textContent = message;
        initResult.style.color = data.add?.error ? '#b00' : '';
        initResult.hidden = false;
    } catch (e) {
        showError(e.message);
    } finally {
        initButton.disabled = false;
    }
});

// --- Hộp thoại chọn thư mục: duyệt thư mục phía server, trong vùng được phép. ---
const browser = document.getElementById('browser');
const browsePath = document.getElementById('browse-path');
const browseList = document.getElementById('browse-list');
const browseError = document.getElementById('browse-error');
const browseUp = document.getElementById('browse-up');
const browseChoose = document.getElementById('browse-choose');
let browseCurrent = null; // null = đang xem danh sách thư mục gốc
let browseParent = null;

async function browse(path) {
    browseError.hidden = true;
    const res = await fetch('/api/browse' + (path ? '?path=' + encodeURIComponent(path) : ''));
    const data = await res.json();
    if (!data.ok) throw new Error(data.error);

    const listing = data.browse;
    browseCurrent = listing.path;
    browseParent = listing.parent;
    browsePath.textContent = listing.path ?? '(các thư mục được phép)';
    browseUp.disabled = listing.path === null;
    browseChoose.disabled = listing.path === null;

    browseList.replaceChildren();
    if (listing.entries.length === 0) {
        const li = document.createElement('li');
        li.textContent = '(không có thư mục con)';
        browseList.appendChild(li);
    }
    for (const entry of listing.entries) {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.style.cssText = 'width:100%;text-align:left;margin:2px 0';
        btn.textContent = '📁 ' + entry.name + (entry.isRepository ? '  (repo)' : '');
        btn.addEventListener('click', () => browse(entry.path).catch(showBrowseError));
        li.appendChild(btn);
        browseList.appendChild(li);
    }
    if (listing.truncated) {
        const li = document.createElement('li');
        li.textContent = '… còn nữa, chỉ hiện 1000 thư mục đầu.';
        browseList.appendChild(li);
    }
}

function showBrowseError(e) {
    browseError.textContent = e.message;
    browseError.hidden = false;
}

const browseOpen = document.getElementById('browse-open');
const pickSubmit = document.querySelector('#pick button[type="submit"]');

async function openWebBrowser(start) {
    browser.showModal();
    try {
        await browse(start);
    } catch {
        // Thư mục đang nhập không hợp lệ thì mở từ danh sách gốc.
        await browse(null).catch(showBrowseError);
    }
}

browseOpen.addEventListener('click', async () => {
    const start = cwdInput.value.trim() || initButton.dataset.cwd || '';
    const originalText = browseOpen.textContent;

    error.hidden = true;
    browseOpen.disabled = true;
    if (pickSubmit) pickSubmit.disabled = true;
    browseOpen.textContent = 'Đang mở hộp thoại…';

    try {
        const res = await fetch('/api/pick-folder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ start }),
        });

        let data;
        try {
            data = await res.json();
        } catch {
            if (res.status === 200 || res.status === 404 || res.status === 405) {
                await openWebBrowser(start);
                return;
            }
            throw new Error(`Phản hồi không hợp lệ từ server (HTTP ${res.status}).`);
        }

        if (data.ok) {
            if (data.folder) {
                cwdInput.value = data.folder;
                initResult.hidden = true;
                await loadCheck();
            }
            return;
        }

        if (data.unsupported || res.status === 404) {
            await openWebBrowser(start);
            return;
        }

        showError(data.error || `Không chọn được thư mục (HTTP ${res.status}).`);
    } catch (e) {
        showError(e.message);
    } finally {
        browseOpen.disabled = false;
        if (pickSubmit) pickSubmit.disabled = false;
        browseOpen.textContent = originalText;
    }
});

browseUp.addEventListener('click', () => browse(browseParent).catch(showBrowseError));
document.getElementById('browse-close').addEventListener('click', () => browser.close());
browseChoose.addEventListener('click', () => {
    if (browseCurrent === null) return;
    cwdInput.value = browseCurrent;
    browser.close();
    initResult.hidden = true;
    loadCheck().catch((e) => showError(e.message));
});

// --- Danh tính git: bắt buộc có user.name + user.email trước khi commit. ---
const identityForm = document.getElementById('identity');
const identityStatus = document.getElementById('identity-status');
const identityError = document.getElementById('identity-error');
const identityName = document.getElementById('identity-name');
const identityEmail = document.getElementById('identity-email');

function showIdentity(identity) {
    identityName.value = identity.name ?? '';
    identityEmail.value = identity.email ?? '';
    if (identity.configured) {
        identityStatus.textContent = `Đã cấu hình: ${identity.name} <${identity.email}>`;
        identityStatus.style.color = '';
    } else {
        identityStatus.textContent = 'Chưa cấu hình tên/email. Phải nhập trước khi commit.';
        identityStatus.style.color = '#b00';
    }
}

async function loadIdentity() {
    identityError.hidden = true;
    const res = await fetch('/api/identity');
    const data = await res.json();
    if (!data.ok) throw new Error(data.error);
    showIdentity(data.identity);
}

identityForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    identityError.hidden = true;
    try {
        const res = await fetch('/api/identity', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: identityName.value, email: identityEmail.value }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error);
        showIdentity(data.identity);
        if (repoCwd !== null) await loadCommitState();
    } catch (err) {
        identityError.textContent = err.message;
        identityError.hidden = false;
    }
});

// --- Commit: hiện file đã add, nhập message, commit. ---
const commitBox = document.getElementById('commit-box');
const commitSummary = document.getElementById('commit-summary');
const commitStaged = document.getElementById('commit-staged');
const commitMessage = document.getElementById('commit-message');
const commitButton = document.getElementById('commit');
const commitHint = document.getElementById('commit-hint');
const commitResult = document.getElementById('commit-result');
const addAllButton = document.getElementById('add-all');
let repoCwd = null; // thư mục repo đang chọn (null = chưa phải repo)
let stagedCount = 0;
let identityReady = false;

async function api(url, body) {
    const options = body === undefined ? {cache: "no-store"} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    };
    const res = await fetch(url, options);
    const data = await res.json();
    if (!data.ok) throw new Error(data.stderr ? `${data.error}\n${data.stderr.trim()}` : data.error);
    return data;
}

let statusRequest = 0;
let pendingStatus = 0;
let writingGit = false;
let lastStatus = '';
let lastCheck = -1;

async function loadCommitState(background = false) {
    const check = checkNumber;
    const request = ++statusRequest;
    const q = '?cwd=' + encodeURIComponent(repoCwd);
    pendingStatus++;
    try {
        const [{status}, identityResult] = await Promise.all([
            api('/api/status' + q),
            background && lastCheck === check ? null : api('/api/identity' + q),
        ]);
        if (check !== checkNumber || request !== statusRequest) return;
        if (identityResult) identityReady = identityResult.identity.configured;
        document.getElementById('sync-error').hidden = true;
        const signature = JSON.stringify(status);
        const changed = lastCheck !== check || signature !== lastStatus;
        if (background && !changed) return;
        const refreshTree = changed && lastCheck === check;
        lastCheck = check;
        lastStatus = signature;
        displayStatus(status);
        if (refreshTree) editor.refreshTree();
    } finally {
        pendingStatus--;
    }
}

async function watchGit() {
    if (!repoCwd || document.hidden || writingGit || pendingStatus) return;
    const check = checkNumber;
    try {
        await loadCommitState(true);
    } catch (err) {
        if (check !== checkNumber || writingGit) return;
        const warning = document.getElementById('sync-error');
        warning.textContent = 'Chưa cập nhật được Git, đang thử lại…';
        warning.title = err.message;
        warning.hidden = false;
    }
}

setInterval(watchGit, 1500);
window.addEventListener('focus', watchGit);
document.addEventListener('visibilitychange', watchGit);
document.querySelector('[aria-controls="git-tools"]').addEventListener('click', watchGit);

function displayStatus(status) {
    editor.updateStatus(status);
    stagedCount = status.staged.length;
    const pending = [...new Set([...status.unstaged, ...status.untracked])];
    const others = pending.length;
    const list = document.getElementById('pending-list');
    list.parentElement.hidden = !others;
    list.replaceChildren();
    for (const path of pending.slice(0, 50)) {
        const row = document.createElement('li');
        row.textContent = path;
        list.append(row);
    }
    if (others > 50) list.append('… và ' + (others - 50) + ' tệp khác');
    commitSummary.textContent = `Nhánh: ${status.branch ?? '(detached HEAD)'} · ${stagedCount} file đã add`
        + (others > 0 ? ` · ${others} file thay đổi chưa add` : '');

    commitStaged.replaceChildren();
    for (const path of status.staged.slice(0, 50)) {
        const li = document.createElement('li');
        li.textContent = path;
        commitStaged.appendChild(li);
    }
    if (stagedCount > 50) {
        const li = document.createElement('li');
        li.textContent = `… và ${stagedCount - 50} file khác`;
        commitStaged.appendChild(li);
    }
    addAllButton.disabled = others === 0;
    updateCommitButton();
}

function updateCommitButton() {
    let hint = '';
    if (!identityReady) hint = 'Cần nhập tên và email git (mục Danh tính git bên dưới).';
    else if (stagedCount === 0) hint = 'Chưa có file nào được add.';
    else if (commitMessage.value.trim() === '') hint = 'Nhập nội dung commit.';
    commitButton.disabled = hint !== '';
    commitHint.textContent = hint;
}

commitMessage.addEventListener('input', updateCommitButton);

addAllButton.addEventListener('click', async () => {
    if (writingGit) return;
    writingGit = true;
    ++statusRequest;
    commitResult.hidden = true;
    addAllButton.disabled = true;
    try {
        await api('/api/add', { cwd: repoCwd, all: true });
        await loadCommitState();
    } catch (e) {
        showCommitResult(e.message, true);
        addAllButton.disabled = false;
    } finally {
        writingGit = false;
    }
});

commitButton.addEventListener('click', async () => {
    if (writingGit) return;
    writingGit = true;
    ++statusRequest;
    commitResult.hidden = true;
    commitButton.disabled = true;
    try {
        const { commit } = await api('/api/commit', { cwd: repoCwd, message: commitMessage.value });
        commitMessage.value = '';
        showCommitResult(`Đã commit ${commit.shortHash}\n${commit.output}`, false);
        editor.open(repoCwd, repoCwd);
        await loadCommitState();
        if (!logPanel.hidden) await loadLog(true); // đang mở lịch sử thì cập nhật luôn
    } catch (e) {
        showCommitResult(e.message, true);
        updateCommitButton();
    } finally {
        writingGit = false;
    }
});

function showCommitResult(text, isError) {
    commitResult.textContent = text;
    commitResult.style.color = isError ? '#b00' : '';
    commitResult.hidden = false;
}

// --- Lịch sử commit (git log), tải từng trang 20 commit. ---
const LOG_PAGE = 20;
const logBox = document.getElementById('log-box');
const logPanel = document.getElementById('log-panel');
const logToggle = document.getElementById('log-toggle');
const logBody = document.querySelector('#log-table tbody');
const logTable = document.getElementById('log-table');
const logEmpty = document.getElementById('log-empty');
const logMore = document.getElementById('log-more');
const logError = document.getElementById('log-error');
const logRetry = document.getElementById('log-retry');
let logLoaded = 0;
let logRequest = 0;

async function fetchHistory(cwd, limit, skip) {
    const url = '/api/log?' + new URLSearchParams({cwd, limit, skip});
    try {
        return await api(url);
    } catch (err) {
        if (!(err instanceof TypeError)) throw err;
    }
    await new Promise(resolve => setTimeout(resolve, 600));
    try {
        return await api(url);
    } catch (err) {
        if (!(err instanceof TypeError)) throw err;
        throw new Error('Không kết nối được tới ' + location.host + '. Kiểm tra server PHP rồi bấm Thử lại trong History.');
    }
}

async function loadLog(reset) {
    const request = ++logRequest;
    const check = checkNumber;
    logError.hidden = logRetry.hidden = logMore.hidden = true;
    if (reset) {
        logTable.hidden = logEmpty.hidden = true;
        logLoaded = 0;
        logBody.replaceChildren();
    }
    let result;
    try {
        result = await fetchHistory(repoCwd, LOG_PAGE, logLoaded);
    } catch (err) {
        if (request === logRequest && check === checkNumber) throw err;
        return;
    }
    if (request !== logRequest || check !== checkNumber) return;
    const {commits} = result;

    for (const c of commits) {
        const tr = logBody.insertRow();
        const hash = tr.insertCell();
        hash.textContent = c.shortHash;
        hash.title = c.hash;
        hash.style.fontFamily = 'monospace';
        const subject = tr.insertCell();
        subject.textContent = c.subject;
        if (c.body) subject.title = c.body; // rê chuột để xem phần thân commit
        tr.insertCell().textContent = `${c.author} <${c.email}>`;
        tr.insertCell().textContent = new Date(c.date).toLocaleString('vi-VN');
        // Bấm vào commit để xem diff của nó.
        tr.style.cursor = 'pointer';
        tr.title = 'Bấm để xem thay đổi của commit này';
        tr.addEventListener('click', () => showCommitDiff(c.hash));
    }
    logLoaded += commits.length;

    logTable.hidden = logLoaded === 0;
    logEmpty.hidden = logLoaded !== 0;
    logMore.hidden = commits.length < LOG_PAGE; // trang chưa đầy = đã hết
}

function showLogError(e) {
    logError.textContent = e.message;
    logError.hidden = logRetry.hidden = false;
}

logRetry.addEventListener('click', () => loadLog(logLoaded === 0).catch(showLogError));

logToggle.addEventListener('click', () => {
    const open = logPanel.hidden;
    logPanel.hidden = !open;
    logToggle.textContent = open ? 'Ẩn lịch sử' : 'Xem lịch sử (git log)';
    if (open) loadLog(true).catch(showLogError);
});

logMore.addEventListener('click', async () => {
    logMore.disabled = true;
    await loadLog(false).catch(showLogError);
    logMore.disabled = false;
});

// --- Diff: xem thay đổi, tô màu dòng thêm/xoá. ---
// Cây rỗng của git: dùng làm "cha" cho commit đầu tiên (không có commit cha).
const EMPTY_TREE = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';
const diffBox = document.getElementById('diff-box');
const diffForm = document.getElementById('diff-form');
const diffMode = document.getElementById('diff-mode');
const diffRange = document.getElementById('diff-range');
const diffFrom = document.getElementById('diff-from');
const diffTo = document.getElementById('diff-to');
const diffPath = document.getElementById('diff-path');
const diffSummary = document.getElementById('diff-summary');
const diffFiles = document.getElementById('diff-files');
const diffOutput = document.getElementById('diff-output');
const diffError = document.getElementById('diff-error');

const DIFF_COLORS = [
    ['+++', 'font-weight:bold'],
    ['---', 'font-weight:bold'],
    ['diff --git', 'font-weight:bold;color:#0550ae'],
    ['@@', 'color:#8250df'],
    ['+', 'background:#dafbe1'],
    ['-', 'background:#ffebe9'],
];

function renderDiff(diff) {
    diffFiles.replaceChildren();
    diffOutput.replaceChildren();

    const adds = diff.files.reduce((n, f) => n + f.additions, 0);
    const dels = diff.files.reduce((n, f) => n + f.deletions, 0);
    diffSummary.textContent = diff.files.length === 0
        ? 'Không có thay đổi nào.'
        : `${diff.files.length} file thay đổi, +${adds} dòng, -${dels} dòng`;

    for (const file of diff.files) {
        const li = document.createElement('li');
        li.append(`${file.path}  (+${file.additions} / -${file.deletions}) `);
        const blameBtn = document.createElement('button');
        blameBtn.type = 'button';
        blameBtn.textContent = 'Blame';
        blameBtn.disabled = file.newPath === null; // file đã xoá thì không blame được
        blameBtn.addEventListener('click', () => openBlame(file.newPath));
        li.appendChild(blameBtn);
        diffFiles.appendChild(li);
    }

    for (const line of diff.raw.split('\n')) {
        const span = document.createElement('span');
        span.style.cssText = DIFF_COLORS.find(([prefix]) => line.startsWith(prefix))?.[1] ?? '';
        span.style.display = 'block';
        span.textContent = line === '' ? ' ' : line;
        diffOutput.appendChild(span);
    }
    diffOutput.hidden = diff.files.length === 0;
}

async function loadDiff() {
    diffError.hidden = true;
    const params = new URLSearchParams({ cwd: repoCwd, mode: diffMode.value });
    if (diffMode.value === 'commits') {
        params.set('from', diffFrom.value.trim());
        params.set('to', diffTo.value.trim());
    }
    if (diffPath.value.trim() !== '') params.set('path', diffPath.value.trim());
    const { diff } = await api('/api/diff?' + params);
    renderDiff(diff);
}

function showDiffError(e) {
    diffError.textContent = e.message;
    diffError.hidden = false;
}

diffMode.addEventListener('change', () => {
    diffRange.hidden = diffMode.value !== 'commits';
});

diffForm.addEventListener('submit', (e) => {
    e.preventDefault();
    loadDiff().catch(showDiffError);
});

// Diff của một commit = so với commit cha; commit đầu tiên thì so với cây rỗng.
async function showCommitDiff(hash) {
    document.querySelector('.main-content').classList.remove('files-mode');
    diffMode.value = 'commits';
    diffRange.hidden = false;
    diffTo.value = hash.slice(0, 7);
    diffPath.value = '';
    diffFrom.value = hash.slice(0, 7) + '^';
    try {
        await loadDiff();
    } catch {
        diffFrom.value = EMPTY_TREE;
        await loadDiff().catch(showDiffError);
    }
    diffBox.scrollIntoView({ behavior: 'smooth' });
}

// --- Blame: mỗi dòng của file do commit nào, ai viết. ---
const blameBox = document.getElementById('blame-box');
const blameForm = document.getElementById('blame-form');
const blameFile = document.getElementById('blame-file');
const blameStart = document.getElementById('blame-start');
const blameEnd = document.getElementById('blame-end');
const blameTable = document.getElementById('blame-table');
const blameBody = blameTable.querySelector('tbody');
const blameError = document.getElementById('blame-error');
const NOT_COMMITTED = /^0+$/;

async function loadBlame() {
    blameError.hidden = true;
    blameTable.hidden = true;
    const params = new URLSearchParams({ cwd: repoCwd, file: blameFile.value.trim() });
    if (blameStart.value) params.set('lineStart', blameStart.value);
    if (blameEnd.value) params.set('lineEnd', blameEnd.value);
    const { lines } = await api('/api/blame?' + params);

    blameBody.replaceChildren();
    let previous = null;
    for (const line of lines) {
        const tr = blameBody.insertRow();
        const sameAsAbove = line.hash === previous;
        previous = line.hash;
        const uncommitted = NOT_COMMITTED.test(line.hash);

        tr.insertCell().textContent = line.finalLine;
        const hash = tr.insertCell();
        hash.style.fontFamily = 'monospace';
        // Chỉ ghi commit/tác giả ở dòng đầu của mỗi khối liền nhau cùng commit, cho dễ đọc.
        if (!sameAsAbove) {
            hash.textContent = uncommitted ? '(chưa commit)' : line.shortHash;
            hash.title = uncommitted ? '' : `${line.hash}\n${line.summary}`;
            tr.insertCell().textContent = uncommitted ? '' : line.author;
            tr.insertCell().textContent = uncommitted ? '' : new Date(line.authorDate).toLocaleString('vi-VN');
        } else {
            tr.insertCell();
            tr.insertCell();
        }
        const content = tr.insertCell();
        content.style.cssText = 'font-family:monospace;white-space:pre';
        content.textContent = line.content ?? '';
        if (uncommitted) tr.style.background = '#fff8c5';
    }
    blameTable.hidden = lines.length === 0;
    if (lines.length === 0) {
        blameError.textContent = 'File rỗng.';
        blameError.hidden = false;
    }
}

function showBlameError(e) {
    blameError.textContent = e.message;
    blameError.hidden = false;
}

blameForm.addEventListener('submit', (e) => {
    e.preventDefault();
    loadBlame().catch(showBlameError);
});

function openBlame(path) {
    blameFile.value = path;
    blameStart.value = '';
    blameEnd.value = '';
    loadBlame().catch(showBlameError);
    blameBox.scrollIntoView({ behavior: 'smooth' });
}

function resetDiffAndBlame() {
    for (const el of [diffSummary, diffFiles, diffOutput, blameBody]) el.replaceChildren();
    diffOutput.hidden = true;
    diffError.hidden = true;
    blameTable.hidden = true;
    blameError.hidden = true;
}

cwdInput.addEventListener("input", () => {
    ++checkNumber;
    repoCwd = null;
    editor.reset();
    document.querySelector('.main-content').classList.add('files-mode');
    initBox.hidden = initResult.hidden = info.hidden = error.hidden = true;
    document.getElementById("repo-state").textContent = "Bấm Kiểm tra để mở thư mục.";
});
loadIdentity().catch((e) => {
    identityError.textContent = e.message;
    identityError.hidden = false;
});
